<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Fixtures\PhpStan\RegexEndAnchorAccepted;

use Symfony\Component\Validator\Constraints\Regex;

final class Names
{
    public const string SLUG = '/^[a-z]+$/D';

    private const string PRICE = '^5$';

    #[Regex('/^a$/D')]
    public string $first = '';

    #[\Deprecated('/^a$/')]
    public function match(string $text, string $part, string $flags): void
    {
        preg_match('/^[a-z]+$/iD', $text);
        preg_match('/^[a-z]+\z/', $text);
        preg_match('/^[a-z]+$/m', $text);
        preg_match('/^[a-z]+/', $text);
        preg_match('/[a-z]+$/', $text);
        preg_match('/^5\$/', $text);
        preg_match('/^5\\\\\$/', $text);
        preg_match('/^a$#', $text);
        preg_match('/^'.$part.'$/'.$flags, $text);
        preg_match($part.'$/', $text);
        preg_match('/^a'.$part, $text);
        preg_match(self::SLUG, $text);
        preg_match(subject: $text, pattern: $part);
        preg_match(...);
        preg_quote('/^a$/');
        $part('/^a$/');
        new Names('/^a$/');
        new Regex(message: '/^a$/', pattern: '/^a$/D');
        new $part('/^a$/');
    }
}
