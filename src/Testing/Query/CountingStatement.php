<?php

declare(strict_types=1);

namespace Phil\DevTools\Testing\Query;

use Doctrine\DBAL\Driver\Middleware\AbstractStatementMiddleware;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;
use Override;

/**
 * Counts a prepared statement at each execution: prepared once and executed in a loop, it is still an N+1.
 *
 * @internal
 */
final class CountingStatement extends AbstractStatementMiddleware
{
    public function __construct(Statement $statement, private readonly QueryLog $log, private readonly string $sql)
    {
        parent::__construct($statement);
    }

    #[Override]
    public function execute(): Result
    {
        $this->log->record($this->sql);

        return parent::execute();
    }
}
