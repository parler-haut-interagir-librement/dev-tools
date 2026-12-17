<?php

declare(strict_types=1);

namespace Phil\DevTools\Fixtures\DoctrineAudit\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * A mapped entity, so that the mapping analyzers of Doctrine Doctor have something to read.
 */
#[ORM\Entity]
class Ticket
{
    #[ORM\Id]
    #[ORM\Column]
    public int $id = 0;

    #[ORM\Column(type: 'float')]
    public float $price = 0.0;
}
