<?php

declare(strict_types=1);

namespace App;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query\ResultSetMapping;
use Symfony\Component\HttpFoundation\Request;

/**
 * Each method moves a value of the request into a query: the lines the taint analysis reports end with "reported".
 */
final class Reports
{
    public function __construct(private Connection $connection, private EntityManagerInterface $entities)
    {
    }

    public function sortedByTheRequest(Request $request): void
    {
        $this->connection->createQueryBuilder()->select('id')->from('report')->orderBy($request->query->getString('sort')); // reported
    }

    public function sortedByAnAllowedColumn(Request $request): void
    {
        $sort = match ($request->query->getString('sort')) {
            'title' => 'title',
            default => 'id',
        };

        $this->connection->createQueryBuilder()->select('id')->from('report')->orderBy($sort);
    }

    public function filteredByABoundValue(Request $request): void
    {
        $this->connection->createQueryBuilder()->select('id')->from('report')->where('title = :title')->setParameter('title', $request->query->getString('title'));
    }

    public function fromAQuotedTable(Request $request): void
    {
        $this->connection->createQueryBuilder()->select('id')->from($this->connection->quoteIdentifier($request->query->getString('table')));
    }

    public function filteredByTheRequest(Request $request): void
    {
        $this->entities->createQueryBuilder()->select('r')->from('App\Report', 'r')->where('r.title = '.$request->query->getString('title')); // reported
    }

    public function dqlOfTheRequest(Request $request): void
    {
        $this->entities->createQuery('SELECT r FROM App\Report r ORDER BY '.$request->query->getString('sort')); // reported
    }

    public function sqlOfTheRequest(Request $request): void
    {
        $this->entities->createNativeQuery('SELECT id FROM report ORDER BY '.$request->query->getString('sort'), new ResultSetMapping()); // reported
    }

    public function sortedByTheBody(Request $request): void
    {
        $this->connection->createQueryBuilder()->select('id')->from('report')->orderBy((string) $request->toArray()['sort']); // reported
    }

    public function fetchedWithTheRequest(Request $request): void
    {
        $this->connection->fetchOne('SELECT id FROM report WHERE title = '.$request->query->getString('title')); // reported
    }
}
