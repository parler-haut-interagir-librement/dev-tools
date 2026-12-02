<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Witnesses\PhpStan;

/**
 * $_ENV belongs to the process: in a worker it holds what the runtime last put there.
 *
 * Expected identifier: `phil.processState`
 */
function superglobalEnvWitness(): mixed
{
    return $_ENV;
}
