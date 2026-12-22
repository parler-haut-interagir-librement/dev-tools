<?php

declare(strict_types=1);

namespace Phil\DevTools\Testing;

use LogicException;
use Phil\DevTools\Testing\Query\QueryCountingMiddleware;
use Phil\DevTools\Testing\Query\QueryLog;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The most statements a page may send to the database, however many rows it lists. The test kernel calls
 * {@see QueryCountingMiddleware::register()}, and the test lists more rows than its budget, so that one query per row
 * goes over it.
 *
 * ```php
 * $this->assertQueryBudget(2, static fn () => $client->request('GET', '/articles'));
 * ```
 *
 * @phpstan-require-extends KernelTestCase
 */
trait QueryBudget
{
    /**
     * @template T
     *
     * @param positive-int  $budget
     * @param callable(): T $action
     *
     * @return T
     */
    protected function assertQueryBudget(int $budget, callable $action): mixed
    {
        self::queryLog()->clear();
        $result = $action();
        // Read again: a client that restarts the kernel before its request gave it a new container, and a new log.
        $log = self::queryLog();
        $count = $log->count();

        self::assertGreaterThan(0, $count, 'No query was counted: the action read nothing, or on a connection the middleware does not wrap.');

        $lines = [];

        foreach ($log->shapes() as $shape => $times) {
            $lines[] = \sprintf('%4d × %s', $times, $shape);
        }

        self::assertLessThanOrEqual($budget, $count, \sprintf("%d queries for a budget of %d:\n%s\n", $count, $budget, implode("\n", $lines)));

        return $result;
    }

    private static function queryLog(): QueryLog
    {
        $container = self::getContainer();

        if (!$container->has(QueryLog::class)) {
            throw new LogicException(\sprintf('The test kernel does not count its queries: call %s::register() in its configureContainer().', QueryCountingMiddleware::class));
        }

        $log = $container->get(QueryLog::class);
        \assert($log instanceof QueryLog);

        return $log;
    }
}
