<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Witnesses\PhpStan;

/**
 * The session is the Request's: session_start() sends its cookie around the Response.
 *
 * Expected identifier: `phil.processState`
 */
function sessionStartWitness(): bool
{
    return session_start();
}
