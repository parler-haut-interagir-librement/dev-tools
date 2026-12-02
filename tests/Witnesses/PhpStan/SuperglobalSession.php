<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Witnesses\PhpStan;

/**
 * $_SESSION belongs to the process: in a worker it holds what the runtime last put there.
 *
 * Expected identifier: `phil.processState`
 */
function superglobalSessionWitness(): mixed
{
    return $_SESSION;
}
