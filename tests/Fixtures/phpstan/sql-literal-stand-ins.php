<?php

declare(strict_types=1);

// The classes of Doctrine ORM the fixtures of SqlLiteralRule call, reduced to their names, their parents and the methods
// a chain of calls needs: this package does not require the ORM, nor symfony/polyfill-php86 for `SortDirection`.

namespace {
    if (!enum_exists(SortDirection::class)) {
        enum SortDirection
        {
            case Ascending;
            case Descending;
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

namespace Doctrine\ORM\Mapping {
    class ClassMetadata
    {
        public function getName(): string
        {
            return '';
        }

        public function getTableName(): string
        {
            return '';
        }

        public function getColumnName(string $fieldName): string
        {
            return $fieldName;
        }
    }
}

namespace Phil\DevTools\Tests\Fixtures\PhpStan\Joins {
    // A function of a namespace, named as a global one that joins its arguments.
    function implode(string $separator, array $array): string
    {
        return '';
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

        public function getDQL(): string
        {
            return '';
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
