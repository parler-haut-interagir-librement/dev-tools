<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Doctrine;

use DateTimeZone;
use Override;
use PDO;
use PDOException;
use PDOStatement;
use Phil\DevTools\Doctrine\UtcConversion;
use Phil\DevTools\Doctrine\UtcConversionReport;
use Phil\DevTools\Exception\UtcConversionRefused;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(UtcConversion::class)]
#[CoversClass(UtcConversionReport::class)]
final class UtcConversionTest extends TestCase
{
    private PDO $connection;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = $this->sqlite();
    }

    public function testTheWallTimesOfTheTimezoneBecomeUtc(): void
    {
        $this->rows(['2026-07-01 12:00:00', '2026-07-01 12:00:00', '2026-01-15 08:30:00', null]);

        $report = $this->conversion('America/Toronto')->convert('events', 'at', true);

        self::assertSame(['2026-01-15 13:30:00', '2026-07-01 16:00:00', '2026-07-01 16:00:00', null], $this->values());
        self::assertSame(['events', 'at', 2, 3, 0, 0], [$report->table, $report->column, $report->values, $report->rows, $report->ambiguous, $report->skipped]);
    }

    public function testAValueIsNeverConvertedTwiceWhenTheClockMovesLater(): void
    {
        // 08:00 in Toronto is 13:00 UTC, the value the second row starts from: 13:00 must move first.
        $this->rows(['2026-01-15 08:00:00', '2026-01-15 13:00:00', '2026-01-15 03:00:00']);

        $this->conversion('America/Toronto')->convert('events', 'at', true);

        self::assertSame(['2026-01-15 08:00:00', '2026-01-15 13:00:00', '2026-01-15 18:00:00'], $this->values());
    }

    public function testAValueIsNeverConvertedTwiceWhenTheClockMovesEarlier(): void
    {
        // 10:45 in Kathmandu is 05:00 UTC, and 16:30 is 10:45: 10:45 must move first.
        $this->rows(['2026-01-15 16:30:00', '2026-01-15 10:45:00', '2026-01-15 21:30:00']);

        $this->conversion('Asia/Kathmandu')->convert('events', 'at', true);

        self::assertSame(['2026-01-15 05:00:00', '2026-01-15 10:45:00', '2026-01-15 15:45:00'], $this->values());
    }

    public function testTheFractionOfASecondIsKept(): void
    {
        $this->rows(['2026-01-15 08:00:00.123456']);

        $this->conversion('America/Toronto')->convert('events', 'at', true);

        self::assertSame(['2026-01-15 13:00:00.123456'], $this->values());
    }

    public function testTheRepeatedHourIsReadAsItsFirstOccurrence(): void
    {
        $this->rows(['2026-11-01 01:30:00', '2026-11-01 01:30:00', '2026-11-01 00:30:00', '2026-11-01 01:45:00']);

        $report = $this->conversion('America/Toronto')->convert('events', 'at', true);

        self::assertSame(['2026-11-01 04:30:00', '2026-11-01 05:30:00', '2026-11-01 05:30:00', '2026-11-01 05:45:00'], $this->values());
        self::assertSame([3, 0], [$report->ambiguous, $report->skipped]);
    }

    public function testTheSkippedHourMovesForward(): void
    {
        $this->rows(['2026-03-08 02:30:00', '2026-03-08 01:30:00', '2026-03-08 02:15:00', '2026-03-08 02:15:00']);

        $report = $this->conversion('America/Toronto')->convert('events', 'at', true);

        self::assertSame(['2026-03-08 06:30:00', '2026-03-08 07:15:00', '2026-03-08 07:15:00', '2026-03-08 07:30:00'], $this->values());
        self::assertSame([0, 3], [$report->ambiguous, $report->skipped]);
        self::assertFalse($this->connection->inTransaction());
    }

    public function testWithoutWritingTheRowsStayAsTheyAre(): void
    {
        $this->rows(['2026-07-01 12:00:00', '2026-07-01 13:00:00']);

        $report = $this->conversion('America/Toronto')->convert('events', 'at', false);

        self::assertSame(['2026-07-01 12:00:00', '2026-07-01 13:00:00'], $this->values());
        self::assertSame([2, 2], [$report->values, $report->rows]);
    }

    public function testUtcChangesNothing(): void
    {
        $this->rows(['2026-07-01 12:00:00']);

        $report = $this->conversion('UTC')->convert('events', 'at', true);

        self::assertSame(['2026-07-01 12:00:00'], $this->values());
        self::assertSame([0, 0], [$report->values, $report->rows]);
    }

    public function testValuesThatWouldMoveBothWaysAreRefused(): void
    {
        // London kept its mean time, 75 seconds behind UTC, until 1847; in summer it is an hour ahead.
        $this->rows(['1800-01-01 00:00:00', '2026-07-01 12:00:00']);

        try {
            $this->conversion('Europe/London')->convert('events', 'at', true);
            self::fail('Refused');
        } catch (UtcConversionRefused $utcConversionRefused) {
            self::assertSame('events.at holds values that would move both later and earlier: no order converts them in place.', $utcConversionRefused->getMessage());
        }

        self::assertSame(['1800-01-01 00:00:00', '2026-07-01 12:00:00'], $this->values());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notWallTimes(): iterable
    {
        yield 'text' => ['soon'];
        yield 'day out of the month' => ['2026-02-30 08:00:00'];
        yield 'date alone' => ['2026-02-03'];
        yield 'digits, which PDO gives back as an integer key' => ['20260115'];
    }

    #[DataProvider('notWallTimes')]
    public function testAValueThatIsNoWallTimeIsRefused(string $value): void
    {
        $this->rows([$value]);

        $this->assertRefused(\sprintf('events.at holds "%s", which is no wall time of the form Y-m-d H:i:s.', $value), 'events', 'at');
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function notIdentifiers(): iterable
    {
        yield 'table with a space' => ['events x', 'at', 'events x'];
        yield 'column with a quote' => ['events', 'at"', 'at"'];
        yield 'leading digit' => ['1events', 'at', '1events'];
        yield 'trailing line' => ["events\n", 'at', "events\n"];
        yield 'empty' => ['events', '', ''];
    }

    #[DataProvider('notIdentifiers')]
    public function testANameThatIsNoPlainIdentifierIsRefused(string $table, string $column, string $refused): void
    {
        $this->rows([]);

        $this->assertRefused(\sprintf('"%s" is no plain table or column name.', $refused), $table, $column);
    }

    public function testAFailedWriteLeavesTheColumnAsItWas(): void
    {
        $this->rows(['2026-07-01 12:00:00', '2026-07-01 08:00:00']);
        $this->connection->exec("CREATE TRIGGER refuse BEFORE UPDATE ON events WHEN NEW.at = '2026-07-01 12:00:00' BEGIN SELECT RAISE(ABORT, 'refused'); END");

        try {
            $this->conversion('America/Toronto')->convert('events', 'at', true);
            self::fail('The write failed');
        } catch (PDOException) {
        }

        self::assertSame(['2026-07-01 08:00:00', '2026-07-01 12:00:00'], $this->values());
        self::assertFalse($this->connection->inTransaction());
    }

    public function testMysqlNamesAreQuotedWithBackticks(): void
    {
        $connection = new class('sqlite::memory:') extends PDO {
            /** @var list<string> */
            public array $statements = [];

            #[Override]
            public function getAttribute(int $attribute): mixed
            {
                return self::ATTR_DRIVER_NAME === $attribute ? 'mysql' : parent::getAttribute($attribute);
            }

            #[Override]
            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
            {
                $this->statements[] = $query;

                return parent::query($query);
            }

            /**
             * @param array<mixed> $options
             */
            #[Override]
            public function prepare(string $query, array $options = []): PDOStatement|false
            {
                $this->statements[] = $query;

                return parent::prepare($query, $options);
            }
        };
        $connection->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $connection->exec('CREATE TABLE events (id INTEGER PRIMARY KEY, at TEXT NULL)');
        $connection->exec("INSERT INTO events (at) VALUES ('2026-07-01 12:00:00')");

        new UtcConversion($connection, new DateTimeZone('America/Toronto'))->convert('events', 'at', true);

        self::assertSame([
            'SELECT `at`, COUNT(*) FROM `events` WHERE `at` IS NOT NULL GROUP BY `at`',
            'UPDATE `events` SET `at` = ? WHERE `at` = ?',
        ], $connection->statements);
        self::assertSame('2026-07-01 16:00:00', $this->statement($connection, 'SELECT at FROM events')->fetchColumn());
    }

    private function sqlite(): PDO
    {
        $connection = new PDO('sqlite::memory:');
        $connection->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        return $connection;
    }

    private function conversion(string $timezone): UtcConversion
    {
        return new UtcConversion($this->connection, new DateTimeZone($timezone));
    }

    /**
     * @param list<string|null> $values
     */
    private function rows(array $values): void
    {
        $this->connection->exec('CREATE TABLE events (id INTEGER PRIMARY KEY, at TEXT NULL)');
        $insert = $this->connection->prepare('INSERT INTO events (at) VALUES (?)');
        self::assertInstanceOf(PDOStatement::class, $insert);

        foreach ($values as $value) {
            $insert->execute([$value]);
        }
    }

    /**
     * @return list<string|null>
     */
    private function values(): array
    {
        /** @var list<string|null> */
        return $this->statement($this->connection, 'SELECT at FROM events ORDER BY at IS NULL, at')->fetchAll(PDO::FETCH_COLUMN);
    }

    private function statement(PDO $connection, string $query): PDOStatement
    {
        $statement = $connection->query($query);
        self::assertInstanceOf(PDOStatement::class, $statement);

        return $statement;
    }

    private function assertRefused(string $message, string $table, string $column): void
    {
        try {
            $this->conversion('America/Toronto')->convert($table, $column, true);
            self::fail('Refused');
        } catch (UtcConversionRefused $utcConversionRefused) {
            self::assertSame($message, $utcConversionRefused->getMessage());
        }
    }
}
