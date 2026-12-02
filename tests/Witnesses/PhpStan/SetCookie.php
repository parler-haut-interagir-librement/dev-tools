<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Witnesses\PhpStan;

/**
 * A cookie is set on the Response, not around it.
 *
 * Expected identifier: `phil.processState`
 */
function setCookieWitness(string $value): bool
{
    return setcookie('theme', $value);
}
