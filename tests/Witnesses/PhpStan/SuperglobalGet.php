<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Witnesses\PhpStan;

/**
 * $_GET belongs to the process: in a worker it holds what the runtime last put there.
 *
 * Expected identifier: `phil.processState`
 */
function superglobalGetWitness(): mixed
{
    return $_GET;
}
