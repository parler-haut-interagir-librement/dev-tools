<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Fixtures\PhpStan\ElapsedTimeRefused;

use DateInterval;
use DateTime;
use DateTimeImmutable;

final class Deadline
{
    public function dates(DateTimeImmutable $at, ?DateTimeImmutable $maybe, DateTime $mutable, string $given, int $n, bool $late): void
    {
        $grace = '+15 min';
        $at->modify('+1 hour');
        $at->modify(\sprintf('+%d seconds', $n));
        $at->modify(\sprintf('%+d minutes', $n));
        $at->modify('-'.$n.' minutes');
        $at->modify("+{$n} hours");
        $at->modify($n.' hours '.$n.' minutes');
        $at->modify('+1 day -1 second');
        $at->modify('next hour');
        $at->modify($grace);
        $at->modify($late ? '+1 day' : \sprintf('+%d secs', $n));
        $at->modify(\sprintf('+%1$02d MINS', $n));
        $at->modify($given ?: \sprintf('+%d sec', $n));
        $at->modify($late ? \sprintf('+%d secs', $n) : '+1 day');
        $maybe?->modify('+1 second');
        $mutable->modify('10 minutes ago');
        DateInterval::createFromDateString('2 hours');
    }
}
