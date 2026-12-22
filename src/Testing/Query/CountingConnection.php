<?php

declare(strict_types=1);

namespace Phil\DevTools\Testing\Query;

use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;
use Override;

/**
 * @internal
 */
final class CountingConnection extends AbstractConnectionMiddleware
{
    public function __construct(Connection $connection, private readonly QueryLog $log)
    {
        parent::__construct($connection);
    }

    #[Override]
    public function prepare(string $sql): Statement
    {
        return new CountingStatement(parent::prepare($sql), $this->log, $sql);
    }

    #[Override]
    public function query(string $sql): Result
    {
        $this->log->record($sql);

        return parent::query($sql);
    }

    #[Override]
    public function exec(string $sql): int|string
    {
        $this->log->record($sql);

        return parent::exec($sql);
    }
}
