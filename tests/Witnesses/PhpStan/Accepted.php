<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Witnesses\PhpStan;

use ArrayObject;
use DateTimeImmutable;
use DateTimeZone;

/**
 * What the forbidden calls and the rules of this package accept: an address checked without parse_url() nor
 * FILTER_VALIDATE_URL, a time zone and a locale passed where they are used, a moment given rather than read from the
 * system, a duration measured with hrtime(), a key derived per use, one assignment per target, the parts of a loop
 * merged once.
 *
 * Expected identifier: `none`
 *
 * @param list<list<int>> $parts
 *
 * @return list<int>
 */
function acceptedWitness(string $email, string $zone, string $secret, array $parts, int $timestamp): array
{
    $valid = false !== filter_var($email, \FILTER_VALIDATE_EMAIL);
    $now = new DateTimeImmutable('@'.$timestamp)->setTimezone(new DateTimeZone($zone));
    $day = date('Y-m-d', $timestamp).gmdate('H', $timestamp).strtotime('+1 day', $timestamp);
    $created = date_create_immutable('2026-12-05 12:00');
    $elapsed = hrtime(true);
    $key = hash_hkdf('sha256', $secret, 32, 'phil_example.digest');
    $digest = hash_hmac('sha256', $now->format('c'), $key);
    $first = new ArrayObject();
    $second = new ArrayObject();
    $collected = [];

    foreach ($parts as $part) {
        $collected[] = $part;
    }

    unset($first, $second, $digest, $valid, $day, $created, $elapsed);

    return array_merge(...$collected);
}
