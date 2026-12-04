<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Fixtures\PhpStan;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder as OrmQueryBuilder;

final class RefusedReports
{
    /**
     * @param array<string, string> $values
     * @param list<string>          $columns
     * @param list<list<list<literal-string>>> $deep
     * @param int|string            $either
     */
    public function __construct(
        private Connection $connection,
        private QueryBuilder $builder,
        private OrmQueryBuilder $orm,
        private EntityManagerInterface $entities,
        private EntityManager $manager,
        private ?QueryBuilder $maybe,
        private string $table,
        private array $values,
        private array $columns,
        private array $deep,
        private mixed $anything,
        private int|string $either,
        private object $thing,
    ) {
    }

    public function dbal(): void
    {
        $this->connection->fetchOne('SELECT id FROM '.$this->table);
        $this->connection->iterateAssociative(query: "SELECT id FROM {$this->table}");
        $this->connection->executeQuery('SELECT '.$this->table);
        $this->connection->executeCacheQuery($this->table, [], [], null);
        $this->connection->prepare(sql: $this->table);
        $this->connection->insert($this->table, ['id' => 1]);
        $this->connection->update('report', $this->values, ['id' => 1]);
        $this->connection->delete('report', criteria: $this->values);
        $this->builder->select('id')->from($this->table);
        $this->builder->orderBy('id', $this->table);
        $this->builder->insert('report')->values($this->values);
        $this->builder->groupBy(...$this->columns);
        $this->maybe?->where($this->table);
        $this->builder->select($this->deep);
        $this->builder->set('title', $this->anything);
        $this->builder->orderBy($this->table, $this->table);
        $this->builder->where($this->either);
        $this->builder->where($this->thing);
        $this->builder->from($this->connection);
    }

    public function orm(): void
    {
        $this->orm->select('r')->orderBy($this->table);
        $this->entities->createQuery('SELECT r FROM '.$this->table.' r');
        $this->manager->createNativeQuery($this->table, $this);
        $this->orm->addSelect('r', null, $this->table);
    }
}
