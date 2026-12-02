<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Command\LintApp;

use Override;

/**
 * An application whose catalogs are sound: lint:translations passes.
 */
final class CleanTranslationKernel extends TranslationKernel
{
    #[Override]
    public function getProjectDir(): string
    {
        return __DIR__.'/clean';
    }
}
