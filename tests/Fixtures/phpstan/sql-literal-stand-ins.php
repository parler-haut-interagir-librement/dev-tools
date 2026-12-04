<?php

declare(strict_types=1);

// The classes of Doctrine the fixtures of SqlLiteralRule call, reduced to their names, their parents and the methods a
// chain of calls needs: this package does not require Doctrine.

namespace Doctrine\DBAL\Query\Expression {
    class CompositeExpression
    {
    }
}

namespace Doctrine\DBAL\Query {
    class QueryBuilder
    {
        public function select(mixed ...$arguments): static
        {
            return $this;
        }

        public function addSelect(mixed ...$arguments): static
        {
            return $this;
        }

        public function from(mixed ...$arguments): static
        {
            return $this;
        }

        public function join(mixed ...$arguments): static
        {
            return $this;
        }

        public function leftJoin(mixed ...$arguments): static
        {
            return $this;
        }

        public function where(mixed ...$arguments): static
        {
            return $this;
        }

        public function andWhere(mixed ...$arguments): static
        {
            return $this;
        }

        public function orderBy(mixed ...$arguments): static
        {
            return $this;
        }

        public function addOrderBy(mixed ...$arguments): static
        {
            return $this;
        }

        public function groupBy(mixed ...$arguments): static
        {
            return $this;
        }

        public function set(mixed ...$arguments): static
        {
            return $this;
        }

        public function insert(mixed ...$arguments): static
        {
            return $this;
        }

        public function values(mixed ...$arguments): static
        {
            return $this;
        }

        public function setParameter(mixed ...$arguments): static
        {
            return $this;
        }

        public function setMaxResults(mixed ...$arguments): static
        {
            return $this;
        }
    }
}

namespace Doctrine\DBAL {
    class Connection
    {
        public function __call(string $name, array $arguments): mixed
        {
            return null;
        }
    }
}

namespace Doctrine\ORM\Query\Expr {
    class Base
    {
    }

    class Literal extends Base
    {
    }

    class Comparison
    {
    }

    class Func
    {
    }

    class OrderBy
    {
    }
}

namespace Doctrine\ORM {
    class QueryBuilder
    {
        public function select(mixed ...$arguments): static
        {
            return $this;
        }

        public function addSelect(mixed ...$arguments): static
        {
            return $this;
        }

        public function from(mixed ...$arguments): static
        {
            return $this;
        }

        public function where(mixed ...$arguments): static
        {
            return $this;
        }

        public function orWhere(mixed ...$arguments): static
        {
            return $this;
        }

        public function having(mixed ...$arguments): static
        {
            return $this;
        }

        public function orderBy(mixed ...$arguments): static
        {
            return $this;
        }

        public function setParameter(mixed ...$arguments): static
        {
            return $this;
        }
    }

    interface EntityManagerInterface
    {
        public function createQuery(string $dql = ''): object;

        public function createNativeQuery(string $sql, object $rsm): object;
    }

    final class EntityManager implements EntityManagerInterface
    {
        public function createQuery(string $dql = ''): object
        {
            return $this;
        }

        public function createNativeQuery(string $sql, object $rsm): object
        {
            return $this;
        }
    }
}
