<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Witnesses\PhpStan;

/**
 * strtotime() without its base timestamp computes from the time of the system.
 *
 * Expected identifier: `phil.systemTime`
 */
function systemTimeStrtotimeWitness(): false|int
{
    return strtotime('+1 day');
}
