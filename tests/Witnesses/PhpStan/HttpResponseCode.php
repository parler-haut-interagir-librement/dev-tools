<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Witnesses\PhpStan;

/**
 * A status is set on the Response, not around it.
 *
 * Expected identifier: `phil.processState`
 */
function httpResponseCodeWitness(): int|bool
{
    return http_response_code(404);
}
