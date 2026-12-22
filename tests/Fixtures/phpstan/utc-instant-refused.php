<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Fixtures\PhpStan;

use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
final class LocalInstants
{
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $updatedAt;

    #[ORM\Column('zoned', 'datetimetz_immutable')]
    private DateTimeImmutable $zonedAt;

    #[ORM\Column]
    private ?DateTimeImmutable $seenAt = null;

    public function __construct(
        #[ORM\Column(nullable: true)]
        private DateTimeInterface|null $closedAt,
    ) {
    }
}

final class LocalParameters
{
    /**
     * @return array<mixed>
     */
    public function types(object $query, ?object $builder, object $connection, object $column, object $statement): array
    {
        $query->setParameter('before', null, 'datetime_immutable');
        $connection->insert('t', [], ['at' => Types::DATETIMETZ_IMMUTABLE]);
        $builder?->createNamedParameter(null, 'datetime_immutable');
        $builder?->createPositionalParameter(null, 'datetime_immutable');
        $statement->bindValue(1, null, 'datetime_immutable');
        $column->setTypeName('datetime_immutable');
        $column->addColumn('at', 'datetime_immutable');
        \Doctrine\DBAL\Types\Type::getType('datetimetz_immutable');

        return ['fieldName' => 'published', 'type' => 'datetime_immutable', 'list' => ['datetimetz_immutable']];
    }
}

#[ORM\Entity]
final class LaterInstants
{
    private string $notMapped = '';

    #[ORM\Column]
    private null|DateTimeImmutable $nullFirst = null;

    /**
     * @return array<mixed>
     */
    public function twice(object $schema): array
    {
        $schema->addColumn('datetime_immutable', 'datetimetz_immutable');

        return ['datetime_immutable', 'datetimetz_immutable'];
    }
}
