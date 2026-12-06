<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Witnesses\PhpStan;

/**
 * date() without its timestamp formats the time of the system.
 *
 * Expected identifier: `phil.systemTime`
 */
function systemTimeDateWitness(): string
{
    return date('Y');
}
