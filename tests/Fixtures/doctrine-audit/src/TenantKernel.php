<?php

declare(strict_types=1);

namespace Phil\DevTools\Fixtures\DoctrineAudit;

/**
 * An application whose kernel needs a tenant besides the environment and the debug flag: no script can build it.
 */
final class TenantKernel extends DoctrineKernel
{
    public function __construct(string $environment, bool $debug, public readonly string $tenant)
    {
        parent::__construct($environment, $debug);
    }
}
