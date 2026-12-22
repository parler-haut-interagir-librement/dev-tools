<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Testing\Query;

use Override;
use Phil\DevTools\Files;
use Phil\DevTools\Testing\QueryBudget;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * The trait in the base class the tests of a bundle share, which the test cases themselves then call.
 */
abstract class QueryBudgetTestCase extends KernelTestCase
{
    use QueryBudget;

    #[Override]
    public static function tearDownAfterClass(): void
    {
        Files::removeDirectory(CountingKernel::directory());
    }

    /**
     * @param array<array-key, mixed> $options
     */
    #[Override]
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new CountingKernel(false !== ($options['counting'] ?? true));
    }
}
