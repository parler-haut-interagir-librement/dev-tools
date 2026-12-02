<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Witnesses\PhpStan;

/**
 * A directive of the process is never changed: it outlives the request in a worker.
 *
 * Expected identifier: `phil.processState`
 */
function iniSetWitness(): string|false
{
    return ini_set('memory_limit', '512M');
}
