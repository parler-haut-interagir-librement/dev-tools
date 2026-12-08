<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Witnesses\PhpStan;

/**
 * A raw cookie is set on the Response too, not around it.
 *
 * Expected identifier: `phil.processState`
 */
function setRawCookieWitness(string $value): bool
{
    return setrawcookie('theme', $value);
}
