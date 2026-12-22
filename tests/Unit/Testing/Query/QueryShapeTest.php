<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Testing\Query;

use Phil\DevTools\Testing\Query\QueryShape;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(QueryShape::class)]
final class QueryShapeTest extends TestCase
{
    #[DataProvider('provideStatements')]
    public function testAStatementLosesItsValuesOnly(string $sql, string $shape): void
    {
        self::assertSame($shape, QueryShape::of($sql));
    }

    /**
     * @return iterable<string, array{sql: string, shape: string}>
     */
    public static function provideStatements(): iterable
    {
        yield 'the aliases of the ORM keep their numbers' => ['sql' => 'SELECT b0_.id AS id_0 FROM book b0_', 'shape' => 'SELECT b0_.id AS id_0 FROM book b0_'];
        yield 'spacing, around and within' => ['sql' => "\n SELECT  id\n\tFROM book ", 'shape' => 'SELECT id FROM book'];
        yield 'numbers' => ['sql' => 'SELECT id FROM book WHERE price > 12.50 LIMIT 20', 'shape' => 'SELECT id FROM book WHERE price > ? LIMIT ?'];
        yield 'strings, a doubled apostrophe and an empty one' => ['sql' => "SELECT 'd''Artagnan', '' , 'b'", 'shape' => 'SELECT ?, ? , ?'];
        yield 'quoted identifiers' => ['sql' => "SELECT \"it's 2\", `l'an 1` , 'x'", 'shape' => "SELECT \"it's 2\", `l'an 1` , ?"];
        yield 'an IN list of any length' => ['sql' => 'DELETE FROM book WHERE id IN (?, ?,?)', 'shape' => 'DELETE FROM book WHERE id IN (?, …)'];
        yield 'an IN list of one' => ['sql' => 'DELETE FROM book WHERE id in(?)', 'shape' => 'DELETE FROM book WHERE id IN (?, …)'];
        yield 'an IN list of values' => ['sql' => "DELETE FROM book WHERE id IN ( 1 , 'b' )", 'shape' => 'DELETE FROM book WHERE id IN (?, …)'];
        yield 'an IN list of named placeholders' => ['sql' => 'DELETE FROM book WHERE id IN (:first, :second)', 'shape' => 'DELETE FROM book WHERE id IN (?, …)'];
        yield 'a subquery' => ['sql' => 'SELECT id FROM book WHERE id IN (SELECT 1)', 'shape' => 'SELECT id FROM book WHERE id IN (SELECT ?)'];
        yield 'a function whose name ends with in' => ['sql' => 'SELECT min(?)', 'shape' => 'SELECT min(?)'];
    }
}
