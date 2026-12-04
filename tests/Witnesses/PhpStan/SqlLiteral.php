<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Witnesses\PhpStan;

use Doctrine\DBAL\Query\QueryBuilder;

/**
 * The query builder of Doctrine takes no fragment of SQL built from a string that is not literal.
 *
 * Expected identifier: `phil.sqlLiteral`
 */
final class SqlLiteral
{
    public function __construct(private QueryBuilder $builder, private string $sort)
    {
    }

    public function sorted(): QueryBuilder
    {
        return $this->builder->orderBy($this->sort);
    }
}
