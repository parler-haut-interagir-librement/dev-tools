<?php

declare(strict_types=1);

// The classes of Doctrine the fixtures of SqlLiteralRule call, reduced to their names, their parents and the methods a
// chain of calls needs: this package does not require Doctrine, nor symfony/polyfill-php86 for `SortDirection`.

namespace {
    if (!enum_exists(SortDirection::class)) {
        enum SortDirection
        {
            case Ascending;
            case Descending;
        }
    }
}

namespace Doctrine\DBAL\Platforms {
    abstract class AbstractPlatform
    {
        public function getCurrentTimestampSQL(): string
        {
            return 'CURRENT_TIMESTAMP';
        }

        public function getTruncateTableSQL(string $tableName, bool $cascade = false): string
        {
            return 'TRUNCATE '.$tableName;
        }

        public function getConcatExpression(string ...$string): string
        {
            return implode(' || ', $string);
        }

        public function getDateSubDaysExpression(string $date, int|string $days): string
        {
            return $date.' - '.$days;
        }

        /**
         * @return array<string, string>
         */
        public function getAlterTableSQL(): array
        {
            return ['report' => 'ALTER TABLE report'];
        }

        public function getInsertSQL(mixed ...$parts): string
        {
            return '';
        }

        public function modifyLimitQuery(string $query, ?int $limit, int $offset = 0): string
        {
            return $query;
        }

        public function getSQLResultCasing(string $column): string
        {
            return $column;
        }

        // Not a getter, though its name ends as the SQL of a platform does.
        public function escapeSQL(string $sql): string
        {
            return $sql;
        }

        public function quoteIdentifier(string $identifier): string
        {
            return '"'.$identifier.'"';
        }

        public function quoteSingleIdentifier(string $identifier): string
        {
            return '"'.$identifier.'"';
        }

        public function quoteStringLiteral(string $str): string
        {
            return "'".$str."'";
        }
    }
}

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

        public function getSQL(): string
        {
            return '';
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
