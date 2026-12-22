<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Command;

use Override;
use PDO;
use PDOStatement;
use Phil\DevTools\Command\UtcConvertCommand;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\RuntimeException;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(UtcConvertCommand::class)]
final class UtcConvertCommandTest extends TestCase
{
    private string $database;

    /**
     * The connections opened: DSN, user and password.
     *
     * @var list<array{string, ?string, ?string}>
     */
    private array $opened = [];

    #[Override]
    protected function setUp(): void
    {
        $this->database = sys_get_temp_dir().'/phil-utc-'.bin2hex(random_bytes(6)).'.sqlite';
        $connection = new PDO('sqlite:'.$this->database);
        $connection->exec('CREATE TABLE events (id INTEGER PRIMARY KEY, starts_at TEXT NULL, ends_at TEXT NULL)');
        $connection->exec("INSERT INTO events (starts_at, ends_at) VALUES ('2026-07-01 12:00:00', '2026-11-01 01:30:00'), ('2026-07-01 12:00:00', '2026-03-08 02:30:00')");
    }

    #[Override]
    protected function tearDown(): void
    {
        @unlink($this->database);
        putenv(UtcConvertCommand::URL_VARIABLE);
    }

    public function testWithoutForceItOnlyCounts(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute(['columns' => ['events.starts_at', 'events.ends_at'], '--from' => 'America/Toronto', '--url' => 'sqlite:///'.$this->database]));
        self::assertSame(<<<'TXT'
            events.starts_at: 1 value(s) in 2 row(s) to convert.
            events.ends_at: 2 value(s) in 2 row(s) to convert; 1 row(s) in an hour the clock repeats, read as its first occurrence; 1 row(s) in an hour the clock skips, moved forward.
            Nothing written: run again with --force to convert.

            TXT, $tester->getDisplay());
        self::assertSame([['2026-07-01 12:00:00', '2026-11-01 01:30:00'], ['2026-07-01 12:00:00', '2026-03-08 02:30:00']], $this->rows());
        self::assertSame([['sqlite:'.$this->database, null, null]], $this->opened);
    }

    public function testWithForceItConvertsFromTheUrlOfTheEnvironment(): void
    {
        putenv(UtcConvertCommand::URL_VARIABLE.'=sqlite:///'.$this->database);
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute(['columns' => ['events.starts_at'], '--from' => 'America/Toronto', '--force' => true]));
        self::assertSame("events.starts_at: 1 value(s) in 2 row(s) converted.\n", $tester->getDisplay());
        self::assertSame([['2026-07-01 16:00:00', '2026-11-01 01:30:00'], ['2026-07-01 16:00:00', '2026-03-08 02:30:00']], $this->rows());
    }

    public function testTheOptionWinsOverTheEnvironment(): void
    {
        putenv(UtcConvertCommand::URL_VARIABLE.'=mysql://elsewhere/none');

        self::assertSame(Command::SUCCESS, $this->tester()->execute(['columns' => ['events.starts_at'], '--from' => 'UTC', '--url' => 'sqlite:///'.$this->database]));
        self::assertSame('sqlite:'.$this->database, $this->opened[0][0]);
    }

    /**
     * @return iterable<string, array{string, string, ?string, ?string}>
     */
    public static function urls(): iterable
    {
        yield 'mysql with everything' => ['mysql://app:p%40ss@db.test:3307/shop?serverVersion=8.4', 'mysql:host=db.test;port=3307;dbname=shop', 'app', 'p@ss'];
        yield 'mariadb by default' => ['mariadb://db.test/shop', 'mysql:host=db.test;port=3306;dbname=shop', null, null];
        yield 'pdo-mysql' => ['pdo-mysql://db.test/shop', 'mysql:host=db.test;port=3306;dbname=shop', null, null];
        yield 'mysql2' => ['mysql2://db.test/shop', 'mysql:host=db.test;port=3306;dbname=shop', null, null];
        yield 'postgresql' => ['postgresql://app@db.test/shop', 'pgsql:host=db.test;port=5432;dbname=shop', 'app', null];
        yield 'postgres' => ['postgres://db.test:6432/my%20shop', 'pgsql:host=db.test;port=6432;dbname=my shop', null, null];
        yield 'pgsql' => ['PGSQL://db.test/shop', 'pgsql:host=db.test;port=5432;dbname=shop', null, null];
        yield 'pdo-pgsql' => ['pdo-pgsql://db.test/shop', 'pgsql:host=db.test;port=5432;dbname=shop', null, null];
        yield 'no host' => ['mysql:///shop', 'mysql:host=localhost;port=3306;dbname=shop', null, null];
        yield 'sqlite in memory' => ['sqlite:///:memory:', 'sqlite::memory:', null, null];
        yield 'sqlite3 without a path' => ['sqlite3:///', 'sqlite::memory:', null, null];
        yield 'pdo-sqlite' => ['pdo-sqlite:///var/app.db', 'sqlite:/var/app.db', null, null];
    }

    #[DataProvider('urls')]
    public function testTheUrlBecomesAConnection(string $url, string $dsn, ?string $user, ?string $password): void
    {
        $tester = $this->tester(memory: true);

        self::assertSame(Command::FAILURE, $tester->execute(['columns' => ['events.at'], '--from' => 'UTC', '--url' => $url]));
        self::assertSame([[$dsn, $user, $password]], $this->opened);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalid(): iterable
    {
        yield 'no timezone' => [['--url' => 'sqlite:///:memory:'], '--from must name a timezone PHP knows, such as America/Toronto.'];
        yield 'unknown timezone' => [['--from' => 'Mars/Olympus', '--url' => 'sqlite:///:memory:'], '--from must name a timezone PHP knows, such as America/Toronto.'];
        yield 'no url' => [['--from' => 'UTC'], 'Give the database with --url or DATABASE_URL.'];
        yield 'empty url' => [['--from' => 'UTC', '--url' => ''], 'Give the database with --url or DATABASE_URL.'];
        yield 'unknown scheme' => [['--from' => 'UTC', '--url' => 'oracle://db.test/shop'], 'The URL names no database of MySQL, MariaDB, PostgreSQL or SQLite.'];
        yield 'no scheme' => [['--from' => 'UTC', '--url' => '/var/app.db'], 'The URL names no database of MySQL, MariaDB, PostgreSQL or SQLite.'];
        yield 'unreadable url' => [['--from' => 'UTC', '--url' => 'mysql://db.test:port/shop'], 'The URL names no database of MySQL, MariaDB, PostgreSQL or SQLite.'];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('invalid')]
    public function testInvalidInputWritesNothing(array $options, string $error): void
    {
        $tester = $this->tester();

        self::assertSame(Command::INVALID, $tester->execute(['columns' => ['events.starts_at'], ...$options]));
        self::assertSame($error."\n", $tester->getDisplay());
        self::assertSame([], $this->opened);
    }

    public function testARefusedColumnStopsTheCommand(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::FAILURE, $tester->execute(['columns' => ['events.ends_at x', 'events.starts_at'], '--from' => 'America/Toronto', '--url' => 'sqlite:///'.$this->database, '--force' => true]));
        self::assertSame("\"ends_at x\" is no plain table or column name.\n", $tester->getDisplay());
        self::assertSame('2026-07-01 12:00:00', $this->rows()[0][0]);
    }

    public function testANameWithTwoDotsKeepsTheSecondInTheColumn(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::FAILURE, $tester->execute(['columns' => ['events.starts_at.extra'], '--from' => 'UTC', '--url' => 'sqlite:///'.$this->database]));
        self::assertSame("\"starts_at.extra\" is no plain table or column name.\n", $tester->getDisplay());
    }

    public function testTheRefusalIsWrittenAsAnError(): void
    {
        $tester = $this->tester();

        $tester->execute(['columns' => ['events.a b'], '--from' => 'UTC', '--url' => 'sqlite:///'.$this->database], ['decorated' => true]);

        self::assertSame("\e[37;41m\"a b\" is no plain table or column name.\e[39;49m\n", $tester->getDisplay());
    }

    public function testANameIsShownAsGiven(): void
    {
        $tester = $this->tester();

        $tester->execute(['columns' => ['events.<info>x'], '--from' => 'UTC', '--url' => 'sqlite:///'.$this->database]);

        self::assertSame("\"<info>x\" is no plain table or column name.\n", $tester->getDisplay());
    }

    public function testAColumnIsRequired(): void
    {
        $this->expectException(RuntimeException::class);

        $this->tester()->execute(['--from' => 'UTC', '--url' => 'sqlite:///'.$this->database]);
    }

    public function testAColumnWithoutItsTableIsRefused(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::FAILURE, $tester->execute(['columns' => ['events'], '--from' => 'UTC', '--url' => 'sqlite:///'.$this->database]));
        self::assertSame("\"\" is no plain table or column name.\n", $tester->getDisplay());
    }

    public function testTheDefaultConnectionOpensTheDatabase(): void
    {
        $tester = new CommandTester(new UtcConvertCommand());

        self::assertSame(Command::SUCCESS, $tester->execute(['columns' => ['events.starts_at'], '--from' => 'America/Toronto', '--url' => 'sqlite:///'.$this->database, '--force' => true]));
        self::assertSame('2026-07-01 16:00:00', $this->rows()[0][0]);
    }

    /**
     * The command, with connections recorded; to an empty database in memory when $memory is true.
     */
    private function tester(bool $memory = false): CommandTester
    {
        return new CommandTester(new UtcConvertCommand(function (string $dsn, ?string $user, ?string $password) use ($memory): PDO {
            $this->opened[] = [$dsn, $user, $password];

            return new PDO($memory ? 'sqlite::memory:' : $dsn);
        }));
    }

    /**
     * @return list<array{?string, ?string}>
     */
    private function rows(): array
    {
        $statement = new PDO('sqlite:'.$this->database)->query('SELECT starts_at, ends_at FROM events ORDER BY id');
        self::assertInstanceOf(PDOStatement::class, $statement);

        /** @var list<array{?string, ?string}> */
        return $statement->fetchAll(PDO::FETCH_NUM);
    }
}
