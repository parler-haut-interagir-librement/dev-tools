<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Witnesses\PhpStan;

use DateTime;

/**
 * `now`, whatever its case, is the time of the system.
 *
 * Expected identifier: `phil.systemTime`
 */
function systemTimeNowWitness(): DateTime
{
    return new DateTime('NOW');
}
