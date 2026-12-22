<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Fixtures\PhpStan\ElapsedTimeAccepted;

use DateInterval;
use DateTimeImmutable;

final class Text
{
    public function modify(string $text): string
    {
        return $text;
    }

    public static function createFromDateString(string $text): string
    {
        return $text;
    }
}

final class Calendar
{
    public function dates(DateTimeImmutable $at, Text $text, mixed $unknown, string $given, int $n, bool $late, DateInterval $interval): void
    {
        $at->add(new DateInterval('PT1H'));
        $at->sub(new DateInterval(\sprintf('PT%dS', $n)));
        $at->modify('+1 day');
        $at->modify(\sprintf('+%d days', $n));
        $at->modify('first monday of next month');
        $at->modify('second monday of january');
        $at->modify('midnight');
        $at->modify('12:30');
        $at->modify($given);
        $at->modify(strtolower('+1 HOUR '.$given));
        $at->modify('monday'.$given);
        $at->modify($given('+1 hour'));
        $at->modify($late ? \sprintf('%d', $n) : 'hours '.$given);
        $at->modify(\sprintf(...));
        $at->modify(...);
        $at->format('1 hour');
        $text->modify('+1 hour');
        $unknown->modify('+1 hour');
        Text::createFromDateString('+1 hour');
        DateInterval::createFromDateString('2 days');
        DateInterval::createFromDateString(...);
        DateInterval::{$given}('2 hours');
        $interval::createFromDateString('2 hours');
    }
}
