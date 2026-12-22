<?php

declare(strict_types=1);

namespace Phil\DevTools\Testing\Query;

/**
 * The statements the connections of a test kernel sent to their database, in the order they were executed.
 */
final class QueryLog
{
    /** @var list<string> */
    private array $statements = [];

    public function record(string $sql): void
    {
        $this->statements[] = $sql;
    }

    public function clear(): void
    {
        $this->statements = [];
    }

    public function count(): int
    {
        return \count($this->statements);
    }

    /**
     * How many times each shape was executed, the most repeated first: the query of an N+1 comes at the top.
     *
     * @return array<string, int>
     */
    public function shapes(): array
    {
        $shapes = array_count_values(array_map(QueryShape::of(...), $this->statements));
        arsort($shapes);

        return $shapes;
    }
}
