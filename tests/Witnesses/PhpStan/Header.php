<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Witnesses\PhpStan;

/**
 * A header is set on the Response, not around it.
 *
 * Expected identifier: `phil.processState`
 */
function headerWitness(): void
{
    header('X-Frame-Options: DENY');
}
