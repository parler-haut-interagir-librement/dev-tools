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
            [$this->message('#1', 'Doctrine\DBAL\Connection', 'fetchOne', 'string'), 40, self::TIP],
            [$this->message('$query', 'Doctrine\DBAL\Connection', 'iterateAssociative', 'string'), 41, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Connection', 'executeQuery', 'string'), 42, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Connection', 'executeCacheQuery', 'string'), 43, self::TIP],
            [$this->message('$sql', 'Doctrine\DBAL\Connection', 'prepare', 'string'), 44, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Connection', 'insert', 'string'), 45, self::TIP],
            [$this->message('#2 (its keys)', 'Doctrine\DBAL\Connection', 'update', 'string'), 46, self::TIP],
            [$this->message('$criteria (its keys)', 'Doctrine\DBAL\Connection', 'delete', 'string'), 47, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Query\QueryBuilder', 'from', 'string'), 48, self::TIP],
            [$this->message('#2', 'Doctrine\DBAL\Query\QueryBuilder', 'orderBy', 'string'), 49, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Query\QueryBuilder', 'values', 'array<string, string>'), 50, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Query\QueryBuilder', 'groupBy', 'string'), 51, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Query\QueryBuilder', 'where', 'string'), 52, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Query\QueryBuilder', 'select', 'list<list<list<string>>>'), 53, self::TIP],
            [$this->message('#2', 'Doctrine\DBAL\Query\QueryBuilder', 'set', 'mixed'), 54, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Query\QueryBuilder', 'orderBy', 'string'), 55, self::TIP],
            [$this->message('#2', 'Doctrine\DBAL\Query\QueryBuilder', 'orderBy', 'string'), 55, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Query\QueryBuilder', 'where', 'int|string'), 56, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Query\QueryBuilder', 'where', 'object'), 57, self::TIP],
            [$this->message('#1', 'Doctrine\DBAL\Query\QueryBuilder', 'from', 'Doctrine\DBAL\Connection'), 58, self::TIP],
            [$this->message('#1', 'Doctrine\ORM\QueryBuilder', 'orderBy', 'string'), 63, self::TIP],
            [$this->message('#1', 'Doctrine\ORM\EntityManagerInterface', 'createQuery', 'string'), 64, self::TIP],
            [$this->message('#1', 'Doctrine\ORM\EntityManagerInterface', 'createNativeQuery', 'string'), 65, self::TIP],
            [$this->message('#3', 'Doctrine\ORM\QueryBuilder', 'addSelect', 'string'), 66, self::TIP],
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
