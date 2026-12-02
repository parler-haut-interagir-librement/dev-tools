<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Witnesses\PhpStan;

/**
 * $_REQUEST belongs to the process: in a worker it holds what the runtime last put there.
 *
 * Expected identifier: `phil.processState`
 */
function superglobalRequestWitness(): mixed
{
    return $_REQUEST;
}
