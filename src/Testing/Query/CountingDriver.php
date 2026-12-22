<?php

declare(strict_types=1);

namespace Phil\DevTools\Testing\Query;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Override;
use SensitiveParameter;

/**
 * @internal
 */
final class CountingDriver extends AbstractDriverMiddleware
{
    public function __construct(Driver $driver, private readonly QueryLog $log)
    {
        parent::__construct($driver);
    }

    #[Override]
    public function connect(#[SensitiveParameter] array $params): Connection
    {
        return new CountingConnection(parent::connect($params), $this->log);
    }
}
