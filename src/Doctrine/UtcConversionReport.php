<?php

declare(strict_types=1);

namespace Phil\DevTools\Doctrine;

/**
 * What `utc:convert` changed in a column, or would change: distinct values and rows, and among the rows those whose
 * wall time the timezone repeats (read as the first occurrence) or skips (moved forward by the gap).
 */
final readonly class UtcConversionReport
{
    public function __construct(
        public string $table,
        public string $column,
        public int $values,
        public int $rows,
        public int $ambiguous,
        public int $skipped,
    ) {
    }
}
