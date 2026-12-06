<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Witnesses\PhpStan;

/**
 * The time is read from a PSR-20 clock, which a test freezes; a duration is measured with hrtime().
 *
 * Expected identifier: `phil.systemTime`
 */
function systemTimeWitness(): int
{
    return time();
}
