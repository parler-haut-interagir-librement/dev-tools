<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Fixtures\PhpStan\RegexEndAnchorRefused;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Constraints\Regex;

final class Names
{
    public const string SLUG = '/^[a-z]+$/';

    private const array ALL = [
        '#^\d+$#i',
        '{^[a-z]{2}$}',
    ];

    #[Regex('/^a$/')]
    public string $first = '';

    #[Assert\Regex(message: 'no', pattern: '/^a$/')]
    public string $second = '';

    public function match(string $text, string $part): void
    {
        preg_match('/^[a-z]+$/u', $text);
        PREG_MATCH_ALL('~^\\\\$~', $text);
        preg_match('/^(?:'.$part.')$/', $text);
        preg_match('/^'.self::class.$part.'$/i', $text);
        preg_replace(['/^a$/', '/b/'], '', $text);
        preg_replace_callback(callback: strtoupper(...), subject: $text, pattern: '(^a$)');
        preg_filter('[^a$]', '', $text);
        preg_split('<^a$>', $text);
        preg_grep(' /^a$/', [$text]);
        new Regex('/^a$/');
    }
}
