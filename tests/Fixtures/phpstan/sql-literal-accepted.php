<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Fixtures\PhpStan;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Query\Expression\CompositeExpression;
use Doctrine\DBAL\Query\QueryBuilder;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query\Expr;
use Doctrine\ORM\QueryBuilder as OrmQueryBuilder;
use SortDirection;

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
     * @param list<list<list<literal-string>>> $deeper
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
        private array $deeper,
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

    public function writtenByDoctrine(AbstractPlatform $platform, SortDirection $direction, int $days): void
    {
        $this->connection->executeQuery($this->builder->getSQL(), [$this->title]);
        $this->maybe?->where('id IN ('.$this->builder->getSQL().')');
        $this->entities->createQuery($this->orm->getDQL());
        $this->connection->executeStatement('DELETE FROM '.$this->connection->quoteSingleIdentifier($this->title));
        $this->connection->executeStatement($platform->getTruncateTableSQL($platform->quoteIdentifier($this->title)));
        $this->connection->fetchOne("SELECT {$platform->getCurrentTimestampSQL()}, title FROM {$this->entity}");
        $this->builder->select('id')->where('created_at < '.$platform->getDateSubDaysExpression('NOW()', $days));
        $this->builder->select($platform->getConcatExpression(...$this->columns));
        $this->connection->fetchOne('SELECT id FROM report LIMIT '.$days.' OFFSET '.$days);
        $this->orm->orderBy('r.id', $direction)->orderBy('r.title', SortDirection::Descending);
    }

    public function joined(AbstractPlatform $platform, ClassMetadata $metadata, int $limit): void
    {
        $this->connection->fetchAllAssociative(\sprintf('SELECT %s FROM %s LIMIT %d', implode(', ', $this->columns), $metadata->getTableName(), $limit));
        $this->connection->delete($metadata->getTableName(), ['id' => $this->title]);
        $this->builder->select($metadata->getColumnName('title'));
        $this->connection->fetchOne($platform->modifyLimitQuery('SELECT id FROM report', $limit));
        $this->connection->fetchOne(sprintf('SELECT %s, %s', ...$this->columns));
        $this->builder->select(...$this->deeper);
        $this->connection->executeStatement($platform->getInsertSQL('report', $this->grid));
        $this->connection->executeStatement($platform->getInsertSQL(...$this->deeper));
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
