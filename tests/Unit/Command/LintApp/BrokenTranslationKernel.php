<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Command\LintApp;

use Override;

/**
 * An application whose catalogs are broken: lint:translations fails on them.
 */
final class BrokenTranslationKernel extends TranslationKernel
{
    #[Override]
    public function getProjectDir(): string
    {
        return __DIR__.'/broken';
    }
}
