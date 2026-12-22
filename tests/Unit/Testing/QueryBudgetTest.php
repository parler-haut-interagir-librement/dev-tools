<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Testing;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use LogicException;
use Phil\DevTools\Testing\Query\CountingConnection;
use Phil\DevTools\Testing\Query\CountingDriver;
use Phil\DevTools\Testing\Query\CountingStatement;
use Phil\DevTools\Testing\Query\QueryCountingMiddleware;
use Phil\DevTools\Testing\Query\QueryLog;
use Phil\DevTools\Testing\Query\QueryShape;
use Phil\DevTools\Testing\QueryBudget;
use Phil\DevTools\Tests\Unit\Testing\Query\QueryBudgetTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\ExpectationFailedException;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * The trait run as a bundle runs it, on a connection of its test kernel.
 */
#[CoversTrait(QueryBudget::class)]
#[CoversClass(QueryCountingMiddleware::class)]
#[CoversClass(CountingDriver::class)]
#[CoversClass(CountingConnection::class)]
#[CoversClass(CountingStatement::class)]
#[CoversClass(QueryLog::class)]
#[CoversClass(QueryShape::class)]
final class QueryBudgetTest extends QueryBudgetTestCase
{
    public function testAnActionWithinItsBudgetGivesItsResult(): void
    {
        $connection = self::connection();
        $connection->executeStatement('CREATE TABLE book (id INTEGER, title TEXT)');

        $written = $this->assertQueryBudget(3, static function () use ($connection): int|string {
            $connection->executeStatement('DELETE FROM book');
            $written = $connection->executeStatement('INSERT INTO book VALUES (?, ?)', [1, 'Dune'], [ParameterType::INTEGER, ParameterType::STRING]);
            $connection->fetchAllAssociative('SELECT id FROM book');

            return $written;
        });

        self::assertSame(1, $written);
        self::assertSame(3, $this->counted());
    }

    public function testAQueryPerRowGoesOverTheBudgetAndIsNamedFirst(): void
    {
        $connection = self::connection();

        try {
            $this->assertQueryBudget(3, static function () use ($connection): void {
                $connection->fetchOne('SELECT 1 WHERE 1 = 1');
                $statement = $connection->prepare("SELECT ?,\n  'author'");

                foreach ([1, 2, 3] as $id) {
                    $statement->bindValue(1, $id, ParameterType::INTEGER);
                    $statement->executeQuery()->fetchOne();
                }
            });
        } catch (ExpectationFailedException $expectationFailedException) {
            self::assertStringStartsWith("4 queries for a budget of 3:\n   3 × SELECT ?, ?\n   1 × SELECT ? WHERE ? = ?\n", $expectationFailedException->getMessage());

            return;
        }

        self::fail('The budget was exceeded and the assertion passed.');
    }

    public function testAnActionThatReadsNothingFails(): void
    {
        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessageIsOrContains('No query was counted');

        $this->assertQueryBudget(1, static fn (): null => null);
    }

    public function testTheQueriesOfAKernelRestartedByTheActionAreCounted(): void
    {
        self::connection()->fetchOne('SELECT 1');

        $kernel = $this->assertQueryBudget(1, static function (): KernelInterface {
            $kernel = self::bootKernel();
            self::connection()->fetchOne('SELECT 2');

            return $kernel;
        });

        self::assertSame(self::$kernel, $kernel);
        self::assertSame(1, $this->counted());
    }

    public function testAKernelWithoutTheMiddlewareIsToldHowToRegisterIt(): void
    {
        self::bootKernel(['counting' => false]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageIsOrContains('call '.QueryCountingMiddleware::class.'::register() in its configureContainer()');

        $this->assertQueryBudget(1, static fn (): null => null);
    }

    private static function connection(): Connection
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }

    private function counted(): int
    {
        $log = self::getContainer()->get(QueryLog::class);
        self::assertInstanceOf(QueryLog::class, $log);

        return $log->count();
    }
}
