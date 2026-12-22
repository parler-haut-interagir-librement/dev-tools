<?php

declare(strict_types=1);

namespace Phil\DevTools\Doctrine;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;
use Phil\DevTools\Exception\UtcConversionRefused;
use Throwable;

/**
 * Moves the instants a column holds as the wall time of one timezone to UTC, row values in place.
 *
 * Each distinct value is read, read again as a wall time of the timezone and written as the same instant in UTC. A
 * single `UPDATE … WHERE column = old` per value keeps the conversion free of any primary key, so it must never write
 * a value a later step reads as old: the values move in the direction of their shift (the latest first when the clock
 * moves forward), and a column whose values would move both ways is refused before anything is written. The whole
 * column changes in one transaction.
 *
 * A wall time the timezone repeats when the clock goes back is read as its first occurrence, and one it skips when the
 * clock goes forward is moved forward by the gap, as PHP reads them; both are counted, so the report names them.
 */
final readonly class UtcConversion
{
    /**
     * The wall time as Doctrine writes `datetime_immutable` on MySQL, MariaDB, PostgreSQL and SQLite; fractions of a
     * second, when a column keeps them, follow and are kept as they are.
     */
    private const string FORMAT = 'Y-m-d H:i:s';

    private const int FORMAT_LENGTH = 19;

    private const string IDENTIFIER = '/\A[A-Za-z_][A-Za-z0-9_]*\z/';

    /**
     * The widest gap between two offsets a timezone switches between, around a wall time: a day on each side.
     */
    private const int TRANSITION_WINDOW = 86_400;

    private string $quote;

    private DateTimeZone $utc;

    public function __construct(private PDO $connection, private DateTimeZone $from)
    {
        $this->utc = new DateTimeZone('UTC');
        $this->quote = 'mysql' === $connection->getAttribute(PDO::ATTR_DRIVER_NAME) ? '`' : '"';
    }

    /**
     * Converts the column, or only counts what would change when $write is false.
     *
     * @throws UtcConversionRefused when a name is no plain identifier, a value is no wall time, or values move both ways
     */
    public function convert(string $table, string $column, bool $write): UtcConversionReport
    {
        $changes = [];
        $rows = 0;
        $ambiguous = 0;
        $skipped = 0;

        foreach ($this->distinctValues($table, $column) as [$value, $count]) {
            $wall = substr($value, 0, self::FORMAT_LENGTH);
            $asUtc = DateTimeImmutable::createFromFormat('!'.self::FORMAT, $wall, $this->utc);

            if (false === $asUtc || $asUtc->format(self::FORMAT) !== $wall) {
                throw new UtcConversionRefused(\sprintf('%s.%s holds "%s", which is no wall time of the form %s.', $table, $column, $value, self::FORMAT));
            }

            $readings = $this->readings($wall, $asUtc->getTimestamp());
            $ambiguous += $readings > 1 ? $count : 0;
            $skipped += 0 === $readings ? $count : 0;
            $converted = new DateTimeImmutable($wall, $this->from)->setTimezone($this->utc)->format(self::FORMAT).substr($value, self::FORMAT_LENGTH);

            if ($converted !== $value) {
                $changes[$value] = $converted;
                $rows += $count;
            }
        }

        $ordered = $this->ordered($table, $column, $changes);

        if ($write && [] !== $ordered) {
            $this->write($table, $column, $ordered);
        }

        return new UtcConversionReport($table, $column, \count($ordered), $rows, $ambiguous, $skipped);
    }

    /**
     * @return list<array{string, int}>
     */
    private function distinctValues(string $table, string $column): array
    {
        $statement = $this->connection->query(\sprintf('SELECT %2$s, COUNT(*) FROM %1$s WHERE %2$s IS NOT NULL GROUP BY %2$s', $this->identifier($table), $this->identifier($column)));

        if (!$statement instanceof PDOStatement) {
            throw new UtcConversionRefused(\sprintf('%s.%s could not be read.', $table, $column));
        }

        $values = [];

        foreach ($statement->fetchAll(PDO::FETCH_KEY_PAIR) as $value => $count) {
            // A driver may give the count as a string of digits.
            $values[] = [(string) $value, (int) filter_var($count, \FILTER_VALIDATE_INT)];
        }

        return $values;
    }

    /**
     * How many instants of the timezone show this wall time: 1 most of the time, 2 in the hour the clock repeats, 0 in
     * the hour it skips.
     */
    private function readings(string $wall, int $asUtc): int
    {
        $instants = [];

        foreach ($this->from->getTransitions($asUtc - self::TRANSITION_WINDOW, $asUtc + self::TRANSITION_WINDOW) as $transition) {
            $instant = $asUtc - $transition['offset'];

            if (new DateTimeImmutable('@'.$instant)->setTimezone($this->from)->format(self::FORMAT) === $wall) {
                $instants[$instant] = true;
            }
        }

        return \count($instants);
    }

    /**
     * The changes in the order no write lands on a value still to be read: the latest first when values move later,
     * the earliest first when they move earlier.
     *
     * @param array<string, string> $changes
     *
     * @return array<string, string>
     */
    private function ordered(string $table, string $column, array $changes): array
    {
        $later = array_filter($changes, static fn (string $converted, string $value): bool => $converted > $value, \ARRAY_FILTER_USE_BOTH);

        if ([] !== $later && \count($later) !== \count($changes)) {
            throw new UtcConversionRefused(\sprintf('%s.%s holds values that would move both later and earlier: no order converts them in place.', $table, $column));
        }

        $values = array_map(strval(...), array_keys($changes));
        [] === $later ? sort($values, \SORT_STRING) : rsort($values, \SORT_STRING);

        return array_combine($values, array_map(static fn (string $value): string => $changes[$value], $values));
    }

    /**
     * @param array<string, string> $changes
     */
    private function write(string $table, string $column, array $changes): void
    {
        $statement = $this->connection->prepare(\sprintf('UPDATE %1$s SET %2$s = ? WHERE %2$s = ?', $this->identifier($table), $this->identifier($column)));

        if (!$statement instanceof PDOStatement) {
            throw new UtcConversionRefused(\sprintf('%s.%s could not be written.', $table, $column));
        }

        $this->connection->beginTransaction();

        try {
            foreach ($changes as $value => $converted) {
                $statement->execute([$converted, $value]);
            }

            $this->connection->commit();
        } catch (Throwable $throwable) {
            $this->connection->rollBack();

            throw $throwable;
        }
    }

    private function identifier(string $name): string
    {
        if (1 !== preg_match(self::IDENTIFIER, $name)) {
            throw new UtcConversionRefused(\sprintf('"%s" is no plain table or column name.', $name));
        }

        return $this->quote.$name.$this->quote;
    }
}
