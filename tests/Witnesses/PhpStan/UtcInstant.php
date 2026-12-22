<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Witnesses\PhpStan;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * An instant is mapped in UTC.
 *
 * Expected identifier: `phil.utcInstant`
 */
#[ORM\Entity]
final class UtcInstant
{
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public DateTimeImmutable $at;
}
