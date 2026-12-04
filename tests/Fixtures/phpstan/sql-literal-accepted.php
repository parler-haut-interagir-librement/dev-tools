<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Fixtures\PhpStan;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\Expression\CompositeExpression;
use Doctrine\DBAL\Query\QueryBuilder;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query\Expr;
use Doctrine\ORM\QueryBuilder as OrmQueryBuilder;

final class AcceptedReports
{
    private const string TABLE = 'report';

    /**
     * @param literal-string        $column
     * @param class-string          $entity
     * @param 'ASC'|'DESC'          $order
     * @param list<literal-string>  $columns
     * @param array<literal-string, literal-string> $values
     * @param list<list<literal-string>> $grid
     * @param list<string>          $titles
     */
    public function __construct(
        private Connection $connection,
        private QueryBuilder $builder,
        private OrmQueryBuilder $orm,
        private EntityManagerInterface $entities,
        private ?QueryBuilder $maybe,
        private string $column,
        private string $entity,
        private string $order,
        private array $columns,
        private array $values,
        private string $title,
        private array $grid,
        private array $titles,
    ) {
    }

    public function dbal(CompositeExpression $either, int $limit, ?string $nothing): void
    {
        $this->connection->fetchOne('SELECT id FROM '.self::TABLE.' WHERE title = ?', [$this->title]);
        $this->connection->fetchAllAssociative(query: 'SELECT id FROM report', params: [$this->title]);
        $this->connection->iterateColumn('SELECT id FROM report', [$this->title], [$this->title]);
        $this->connection->quote($this->title);
        $this->connection->executeStatement('DELETE FROM report WHERE id = ?', [$this->title]);
        $this->connection->prepare(sql: 'SELECT 1');
        $this->connection->insert('report', ['title' => $this->title, 2 => $this->title]);
        $this->connection->update(self::TABLE, $this->values, criteria: ['id' => $this->title]);
        $this->connection->delete('report', types: [$this->title], criteria: ['id' => $this->title]);
        $this->connection->fetchOne(...$this->columns);
        $this->builder->select('id', $this->column)->from(self::TABLE, 'r')->where($either)->andWhere('r.id > :id');
        $this->builder->orderBy($this->column, $this->order)->addOrderBy('id')->groupBy(...$this->columns);
        $this->builder->insert('report')->values($this->values)->values(['title' => '?', 2 => ':body']);
        $this->builder->setParameter('id', $this->title)->setMaxResults($limit);
        $this->builder->join('r', 'author', 'a', null)->leftJoin('r', 'tag', 't', $nothing === null ? null : 'a.id = t.author');
        $this->maybe?->where('1 = 1');
        $this->builder->select(1);
        $this->builder->select($this->grid);
        $this->connection->fetchOne(...$this->titles);
    }

    public function orm(Expr\Comparison|Expr\Func $predicate, Expr\Literal $literal, Expr\OrderBy $sort): void
    {
        $this->orm->select('r')->addSelect(['r.id', 'r.title'])->orWhere($predicate)->having($literal)->orderBy($sort);
        $this->orm->from($this->title, 'r')->where($this->title)->setParameter('title', $this->title);
        $this->orm->select($this->entity);
        $this->entities->createQuery('SELECT r FROM '.self::class.' r');
        $this->entities->createNativeQuery('SELECT id FROM report', $this);
        $this->entities->getRepository($this->title);
        $this->entities->fetchOne($this->title);
    }

    public function notDoctrine(Unrelated $unrelated): void
    {
        $unrelated->where($this->title);
        $unrelated->fetchOne($this->title);
        $this->connection->{$this->title}($this->title);
        $this->connection->fetchOne(...);
    }
}

final class Unrelated
{
    public function where(string $sql): void
    {
    }

    public function fetchOne(string $sql): void
    {
    }
}
