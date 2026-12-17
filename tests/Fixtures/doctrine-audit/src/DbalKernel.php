<?php

declare(strict_types=1);

namespace Phil\DevTools\Fixtures\DoctrineAudit;

use Override;

/**
 * An application with DoctrineBundle and DBAL alone, without the ORM, as the bundles that write their tables with DBAL.
 */
final class DbalKernel extends DoctrineKernel
{
    #[Override]
    protected function doctrine(): array
    {
        return ['dbal' => ['url' => 'sqlite:///:memory:']];
    }
}
