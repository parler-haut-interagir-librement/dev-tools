<?php

declare(strict_types=1);

namespace Phil\DevTools\Command;

use Closure;
use DateTimeZone;
use Override;
use PDO;
use PDOException;
use Phil\DevTools\Doctrine\UtcConversion;
use Phil\DevTools\Doctrine\UtcConversionReport;
use Phil\DevTools\Exception\UtcConversionRefused;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'utc:convert', description: 'Moves the instants a column wrote as the wall time of a timezone to UTC', help: <<<'TXT'
    The rows a package wrote as datetime_immutable, in the wall time of --from, rewritten as the same instants
    in UTC, once the package maps them as datetime_utc_immutable. Each argument names a column as
    <table>.<column>. The database comes from --url, else from DATABASE_URL: a Doctrine URL of MySQL,
    MariaDB, PostgreSQL or SQLite.

    Without --force nothing is written: the command counts, for each column, the distinct values and the rows
    that would change. With --force each column changes in one transaction. A wall time the timezone repeats
    when the clock goes back is read as its first occurrence, one it skips is moved forward by the gap; both
    are counted. Run it once, while nothing writes to the columns: a value already in UTC would move again.
    TXT)]
final class UtcConvertCommand extends Command
{
    public const string URL_VARIABLE = 'DATABASE_URL';

    /**
     * A Doctrine URL: `scheme://user:password@host:port/database?options`, every part but the scheme optional; the
     * options are left to the server's defaults.
     */
    private const string URL = '#\A(?<scheme>[A-Za-z][A-Za-z0-9+.-]*)://(?:(?<user>[^:@/]*)(?::(?<password>[^@/]*))?@)?(?<host>[^:/?@]*)(?::(?<port>[0-9]+))?(?<path>/[^?]*)?(?:\?.*)?\z#s';

    /**
     * The PDO driver of each scheme of a Doctrine URL.
     */
    private const array DRIVERS = [
        'mysql' => 'mysql',
        'mysql2' => 'mysql',
        'mariadb' => 'mysql',
        'pdo-mysql' => 'mysql',
        'postgres' => 'pgsql',
        'postgresql' => 'pgsql',
        'pgsql' => 'pgsql',
        'pdo-pgsql' => 'pgsql',
        'sqlite' => 'sqlite',
        'sqlite3' => 'sqlite',
        'pdo-sqlite' => 'sqlite',
    ];

    /**
     * @var Closure(string, ?string, ?string): PDO
     */
    private readonly Closure $connect;

    /**
     * @param (Closure(string, ?string, ?string): PDO)|null $connect opens the connection of a PDO DSN, user and password
     */
    public function __construct(?Closure $connect = null)
    {
        $this->connect = $connect ?? static fn (string $dsn, ?string $user, ?string $password): PDO => new PDO($dsn, $user, $password);
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this
            ->addArgument('columns', InputArgument::REQUIRED | InputArgument::IS_ARRAY, 'The columns, each as <table>.<column>')
            ->addOption('from', null, InputOption::VALUE_REQUIRED, 'The timezone the rows were written in, such as America/Toronto')
            ->addOption('url', null, InputOption::VALUE_REQUIRED, 'The Doctrine URL of the database; DATABASE_URL when absent')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Write the converted values; without it, only count them');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $from = $this->timezone($input->getOption('from'));
        $url = $input->getOption('url') ?? getenv(self::URL_VARIABLE);
        /** @var list<string> $columns */
        $columns = $input->getArgument('columns');
        $write = true === $input->getOption('force');

        if (!$from instanceof DateTimeZone || !\is_string($url) || '' === $url) {
            $output->writeln($from instanceof DateTimeZone ? '<error>Give the database with --url or DATABASE_URL.</error>' : '<error>--from must name a timezone PHP knows, such as America/Toronto.</error>');

            return self::INVALID;
        }

        $connection = $this->connection($url);

        if (!$connection instanceof PDO) {
            $output->writeln('<error>The URL names no database of MySQL, MariaDB, PostgreSQL or SQLite.</error>');

            return self::INVALID;
        }

        $conversion = new UtcConversion($connection, $from);

        foreach ($columns as $name) {
            [$table, $column] = explode('.', $name, 2) + [1 => ''];

            try {
                $output->writeln($this->describe($conversion->convert($table, $column, $write), $write));
            } catch (UtcConversionRefused|PDOException $refused) {
                // The message quotes the names given, which may hold what the console would read as a style.
                $output->writeln(\sprintf('<error>%s</error>', OutputFormatter::escape($refused->getMessage())));

                return self::FAILURE;
            }
        }

        if (!$write) {
            $output->writeln('Nothing written: run again with --force to convert.');
        }

        return self::SUCCESS;
    }

    private function timezone(mixed $name): ?DateTimeZone
    {
        return \is_string($name) && \in_array($name, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true) ? new DateTimeZone($name) : null;
    }

    /**
     * The connection a Doctrine URL names: scheme, user, password, host, port, and the database as its path.
     */
    private function connection(string $url): ?PDO
    {
        if (1 !== preg_match(self::URL, $url, $parts, \PREG_UNMATCHED_AS_NULL)) {
            return null;
        }

        $driver = self::DRIVERS[strtolower($parts['scheme'])] ?? null;

        if (null === $driver) {
            return null;
        }

        $database = rawurldecode(ltrim($parts['path'] ?? '', '/'));
        $dsn = match ($driver) {
            'sqlite' => 'sqlite:'.('' === $database || ':memory:' === $database ? ':memory:' : '/'.$database),
            default => \sprintf('%s:host=%s;port=%s;dbname=%s', $driver, '' === $parts['host'] ? 'localhost' : $parts['host'], $parts['port'] ?? ('mysql' === $driver ? '3306' : '5432'), $database),
        };
        $user = null === $parts['user'] ? null : rawurldecode($parts['user']);
        $password = null === $parts['password'] ? null : rawurldecode($parts['password']);

        // PDO throws on an error by default since PHP 8: the conversion relies on it to roll back.
        return ($this->connect)($dsn, $user, $password);
    }

    private function describe(UtcConversionReport $report, bool $written): string
    {
        $line = \sprintf('%s.%s: %d value(s) in %d row(s) %s', $report->table, $report->column, $report->values, $report->rows, $written ? 'converted' : 'to convert');

        if ($report->ambiguous > 0) {
            $line .= \sprintf('; %d row(s) in an hour the clock repeats, read as its first occurrence', $report->ambiguous);
        }

        if ($report->skipped > 0) {
            $line .= \sprintf('; %d row(s) in an hour the clock skips, moved forward', $report->skipped);
        }

        return $line.'.';
    }
}
