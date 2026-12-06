<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Witnesses\PhpStan;

use DateTimeImmutable;

/**
 * date_create_immutable() without its moment reads the time of the system.
 *
 * Expected identifier: `phil.systemTime`
 */
function systemTimeCreateWitness(): DateTimeImmutable|false
{
    return date_create_immutable();
}
