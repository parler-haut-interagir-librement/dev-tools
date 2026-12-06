<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Witnesses\PhpStan;

use DateTimeImmutable;

/**
 * A date built without its moment reads the time of the system.
 *
 * Expected identifier: `phil.systemTime`
 */
function systemTimeConstructorWitness(): DateTimeImmutable
{
    return new DateTimeImmutable();
}
