<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Fixtures\PhpStan;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
final class UtcInstants
{
    private const string NAME = 'utc';

    #[ORM\Column(type: Types::DATETIME_UTC_IMMUTABLE)]
    private DateTimeImmutable $createdAt;

    #[ORM\Column('updated', 'datetime_utc_immutable')]
    private DateTimeImmutable $updatedAt;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private DateTimeImmutable $day;

    #[ORM\Column(type: $type)]
    private DateTimeImmutable $dynamic;

    #[ORM\Column]
    private string $name = '';

    #[ORM\Column]
    private int|string $code = 0;

    #[ORM\Column(name: 'kept')]
    private DateTimeImmutable|string $mixed = '';

    private DateTimeImmutable $notMapped;

    #[ORM\Id]
    private ?DateTimeImmutable $idOnly = null;

    public function __construct(
        #[ORM\Column]
        DateTimeImmutable $notPromoted,
        #[ORM\Column(type: 'string')]
        private string $label,
    ) {
    }
}

final class UtcParameters
{
    /**
     * @return array<mixed>
     */
    public function types(object $query, object $form, string $type): array
    {
        $query->setParameter('before', null, Types::DATETIME_UTC_IMMUTABLE);
        $query->setParameter('label', 'datetime');
        $query->setParameter('upper', null, 'DATETIME_IMMUTABLE');
        $query->format('datetime_immutable');
        $query->{$type}('datetime_immutable');
        $form->add('until', null, ['input' => 'datetime_immutable', 'widget' => 'single_text']);
        $callable = $query->setParameter(...);
        $other = \Other\Types::DATETIME_IMMUTABLE;
        $dynamic = Types::{$type};

        return [1 => 'datetime_immutable_not', 'type' => Types::DATE_IMMUTABLE];
    }
}
