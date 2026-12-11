<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\PhpStan\Rules;

use Override;
use Phil\DevTools\DevTools;
use Phil\DevTools\PhpStan\Rules\SqlLiteralRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * @extends RuleTestCase<SqlLiteralRule>
 */
#[CoversClass(SqlLiteralRule::class)]
final class SqlLiteralRuleTest extends RuleTestCase
{
    private const string TIP = 'A validator of names, such as tableName(), checks its argument with preg_match() and declares @return literal-string: the one place where a string becomes a literal one.';

    public function testAccepted(): void
    {
        $this->analyse([$this->fixture('stand-ins'), $this->fixture('accepted')], []);
    }

    public function testRefused(): void
    {
        $this->analyse([$this->fixture('stand-ins'), $this->fixture('refused')], [
            [$this->message('#1', 'Doctrine\DBAL\Connection', 'fetchOne', 'string'), 44, self::TIP],
            [$this->message('$query', 'Doctrine\DBAL\Connection', 'iterateAssociative', 'string'), 45, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Connection', 'executeQuery', 'string'), 46, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Connection', 'executeCacheQuery', 'string'), 47, self::TIP],
            [$this->message('$sql', 'Doctrine\DBAL\Connection', 'prepare', 'string'), 48, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Connection', 'insert', 'string'), 49, self::TIP],
            [$this->message('#2 (its keys)', 'Doctrine\DBAL\Connection', 'update', 'string'), 50, self::TIP],
            [$this->message('$criteria (its keys)', 'Doctrine\DBAL\Connection', 'delete', 'string'), 51, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Query\QueryBuilder', 'from', 'string'), 52, self::TIP],
            [$this->message('#2', 'Doctrine\DBAL\Query\QueryBuilder', 'orderBy', 'string'), 53, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Query\QueryBuilder', 'values', 'array<string, string>'), 54, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Query\QueryBuilder', 'groupBy', 'string'), 55, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Query\QueryBuilder', 'where', 'string'), 56, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Query\QueryBuilder', 'select', 'list<list<list<string>>>'), 57, self::TIP],
            [$this->message('#2', 'Doctrine\DBAL\Query\QueryBuilder', 'set', 'mixed'), 58, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Query\QueryBuilder', 'orderBy', 'string'), 59, self::TIP],
            [$this->message('#2', 'Doctrine\DBAL\Query\QueryBuilder', 'orderBy', 'string'), 59, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Query\QueryBuilder', 'where', 'int|string'), 60, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Query\QueryBuilder', 'where', 'object'), 61, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Query\QueryBuilder', 'from', 'Doctrine\DBAL\Connection'), 62, self::TIP],
            [$this->message('#1', 'Doctrine\ORM\QueryBuilder', 'orderBy', 'string'), 67, self::TIP],
            [$this->message('#1', 'Doctrine\ORM\EntityManagerInterface', 'createQuery', 'string'), 68, self::TIP],
            [$this->message('#1', 'Doctrine\ORM\EntityManagerInterface', 'createNativeQuery', 'string'), 69, self::TIP],
            [$this->message('#3', 'Doctrine\ORM\QueryBuilder', 'addSelect', 'string'), 70, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Connection', 'executeQuery', 'string'), 75, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Connection', 'executeQuery', 'string'), 76, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Connection', 'executeQuery', 'string'), 77, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Connection', 'executeQuery', 'string'), 78, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Connection', 'executeQuery', 'string'), 79, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Connection', 'executeQuery', 'string'), 80, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Connection', 'executeQuery', 'mixed'), 81, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Connection', 'executeQuery', 'Closure'), 82, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Connection', 'executeQuery', 'string'), 83, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Connection', 'executeQuery', 'string'), 84, self::TIP],
            [$this->message('#2 (its keys)', 'Doctrine\DBAL\Connection', 'update', 'string'), 85, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Query\QueryBuilder', 'select', 'string'), 86, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Connection', 'fetchOne', 'string'), 91, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Connection', 'fetchOne', 'string'), 92, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Query\QueryBuilder', 'select', 'string'), 93, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Query\QueryBuilder', 'select', 'string'), 94, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Query\QueryBuilder', 'select', 'Closure'), 95, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Connection', 'fetchOne', 'string'), 96, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Connection', 'fetchOne', 'string'), 97, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Connection', 'fetchOne', 'string'), 98, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Connection', 'fetchOne', 'mixed'), 99, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Query\QueryBuilder', 'select', 'string'), 100, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Connection', 'executeStatement', 'string'), 101, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Connection', 'executeStatement', 'string'), 102, self::TIP],
        ]);
    }

    public function testTheSharedConfigurationLoadsTheRuleBehindItsSwitch(): void
    {
        $shared = (string) file_get_contents(DevTools::directory().'/config/phpstan.neon');

        self::assertStringContainsString('class: '.SqlLiteralRule::class, $shared);
        self::assertStringContainsString('phpstan.rules.rule: %phil.sqlLiteral%', $shared);
        self::assertStringContainsString('literalString: %phil.sqlLiteral%', $shared);
        self::assertStringContainsString('- '.SqlLiteralRule::class, (string) file_get_contents(DevTools::directory().'/config/phpstan-witnesses.neon'));
    }

    public function testTheIdentifierIsStable(): void
    {
        self::assertSame('phil.sqlLiteral', SqlLiteralRule::IDENTIFIER);
    }

    private function message(string $argument, string $class, string $method, string $type): string
    {
        return \sprintf('Argument %s of %s::%s() is SQL built from %s, not a literal string: bind each value as a parameter, and take each identifier from a constant or from a validator that returns a literal-string.', $argument, $class, $method, $type);
    }

    #[Override]
    protected function getRule(): Rule
    {
        return new SqlLiteralRule();
    }

    /**
     * The fixture, declared too, so that PHPStan finds its classes, and the stand-ins of Doctrine, by reflection.
     */
    private function fixture(string $name): string
    {
        $file = DevTools::directory().'/tests/Fixtures/phpstan/sql-literal-'.$name.'.php';
        require_once $file;

        return $file;
    }
}
