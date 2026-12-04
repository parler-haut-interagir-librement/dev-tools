<?php

namespace Doctrine\Persistence {
    interface ObjectManager
    {
    }
}

namespace Doctrine\DBAL\Query\Expression {
    class CompositeExpression
    {
    }
}

namespace Doctrine\DBAL\Platforms {
    abstract class AbstractPlatform
    {
        public function quoteIdentifier(string $identifier): string
        {
            return $identifier;
        }

        public function quoteSingleIdentifier(string $str): string
        {
            return $str;
        }
    }
}

namespace Doctrine\DBAL\Query {
    class QueryBuilder
    {
        public function select(string ...$expressions): self
        {
            return $this;
        }

        public function from(string $table, ?string $alias = null): self
        {
            return $this;
        }

        public function where(string|Expression\CompositeExpression $predicate, string|Expression\CompositeExpression ...$predicates): self
        {
            return $this;
        }

        public function orderBy(string $sort, ?string $order = null): self
        {
            return $this;
        }

        public function setParameter(int|string $key, mixed $value): self
        {
            return $this;
        }
    }
}

namespace Doctrine\DBAL {
    class Connection
    {
        public function createQueryBuilder(): Query\QueryBuilder
        {
            return new Query\QueryBuilder();
        }

        public function fetchOne(string $query, array $params = [], array $types = []): mixed
        {
            return false;
        }

        public function quoteIdentifier(string $identifier): string
        {
            return $identifier;
        }

        public function quoteSingleIdentifier(string $identifier): string
        {
            return $identifier;
        }
    }
}

namespace Doctrine\ORM\Query {
    class ResultSetMapping
    {
    }

    class Expr
    {
    }
}

namespace Doctrine\ORM {
    class Query
    {
    }

    class NativeQuery
    {
    }

    class QueryBuilder
    {
        public function select(mixed ...$select): static
        {
            return $this;
        }

        public function from(string $from, string $alias, ?string $indexBy = null): static
        {
            return $this;
        }

        public function where(mixed ...$predicates): static
        {
            return $this;
        }

        public function orderBy(string $sort, ?string $order = null): static
        {
            return $this;
        }
    }

    interface EntityManagerInterface extends \Doctrine\Persistence\ObjectManager
    {
        public function createQueryBuilder(): QueryBuilder;

        public function createQuery(string $dql = ''): Query;

        public function createNativeQuery(string $sql, Query\ResultSetMapping $rsm): NativeQuery;
    }
}
