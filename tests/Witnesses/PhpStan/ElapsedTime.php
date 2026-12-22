<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Witnesses\PhpStan;

use DateTimeImmutable;

/**
 * Seconds are added to a date as elapsed time.
 *
 * Expected identifier: `phil.elapsedTime`
 */
final class ElapsedTime
{
    public function deadline(DateTimeImmutable $start, int $seconds): DateTimeImmutable
    {
        return $start->modify(\sprintf('+%d seconds', $seconds));
    }
}
