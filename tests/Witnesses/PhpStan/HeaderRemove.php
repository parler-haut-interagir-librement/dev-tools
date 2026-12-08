<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Witnesses\PhpStan;

/**
 * A header is removed from the Response, not around it.
 *
 * Expected identifier: `phil.processState`
 */
function headerRemoveWitness(): void
{
    header_remove('X-Powered-By');
}
