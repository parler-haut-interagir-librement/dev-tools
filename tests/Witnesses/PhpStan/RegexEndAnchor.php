<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Witnesses\PhpStan;

/**
 * A pattern anchored to the end refuses a final line feed.
 *
 * Expected identifier: `phil.regexEndAnchor`
 */
final class RegexEndAnchor
{
    public function isSlug(string $text): bool
    {
        return 1 === preg_match('/^[a-z]+$/', $text);
    }
}
