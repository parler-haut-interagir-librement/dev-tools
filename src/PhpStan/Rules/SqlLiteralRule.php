<?php

declare(strict_types=1);

namespace Phil\DevTools\PhpStan\Rules;

use Override;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\InterpolatedString;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\UnionType;
use PHPStan\Type\VerbosityLevel;

/**
 * The SQL and the DQL a query of Doctrine is built from are literal strings: a value reaches the query as a bound
 * parameter, an identifier as a constant or through a validator that returns a `literal-string`.
 *
 * The rule looks at:
 *
 * - the query of `Connection::prepare()`, `executeQuery()`, `executeCacheQuery()`, `executeStatement()`, `fetch*()`
 *   and `iterate*()`, and the table and the keys of the data and the criteria of `insert()`, `update()` and
 *   `delete()`;
 * - the DQL of `EntityManagerInterface::createQuery()` and the SQL of `createNativeQuery()`;
 * - every argument of the DBAL query builder's `select()`, `addSelect()`, `from()`, `join()`, `innerJoin()`,
 *   `leftJoin()`, `rightJoin()`, `where()`, `andWhere()`, `orWhere()`, `having()`, `andHaving()`, `orHaving()`,
 *   `groupBy()`, `addGroupBy()`, `orderBy()`, `addOrderBy()`, `set()`, `update()`, `delete()`, `insert()` and
 *   `values()`, the keys and the values of an array included;
 * - every argument of the ORM query builder's `select()`, `addSelect()`, `orWhere()`, `having()`, `andHaving()`,
 *   `orHaving()`, `groupBy()`, `addGroupBy()`, `orderBy()`, `addOrderBy()` and `set()`.
 *
 * The stubs of phpstan-doctrine, under its `literalString` parameter, ask for a `literal-string` on the rest of the
 * ORM query builder: `from()`, the joins, `where()`, `andWhere()`, `update()` and `delete()`. They also cover the
 * connection of DBAL 4, but phpstan-doctrine picks the stubs of DBAL by the version installed beside PHPStan, in
 * `vendor-bin/phpstan`, which holds no DBAL: the rule covers the connection itself.
 *
 * Accepted: a literal string, an integer, a class string, null, an expression object of the ORM (`Expr\*`) or a
 * `CompositeExpression` of DBAL, a case of `SortDirection`, and an array of those. So is a string put together, by
 * concatenation, interpolation, `sprintf()` or `implode()`, from accepted parts and from what Doctrine itself writes:
 * the SQL of a DBAL query builder (`getSQL()`) or the DQL of an ORM one (`getDQL()`), whose fragments this rule checks;
 * an identifier the connection or the platform quotes (`quoteIdentifier()`, `quoteSingleIdentifier()`); the name of
 * a table or a column the mapping of an entity declares (`getTableName()`, `getColumnName()` of `ClassMetadata`); and
 * the SQL a platform writes, a `get…SQL()`, a `get…Expression()` or `modifyLimitQuery()` of `AbstractPlatform` given
 * accepted arguments. Anything else — a string read from the configuration, a `string` parameter, `mixed`, a variable
 * that holds a query put together earlier — is reported. An expression object is trusted as it is: what it was built
 * from is the taint analysis's to follow.
 *
 * The receiver is recognised by its type, compared by name, so that a project without Doctrine runs this rule as any
 * other. A nullsafe call reaches the rule as a method call on the receiver without `null`.
 *
 * @implements Rule<MethodCall>
 */
final class SqlLiteralRule implements Rule
{
    public const string IDENTIFIER = 'phil.sqlLiteral';

    private const string CONNECTION = 'Doctrine\DBAL\Connection';

    private const string ENTITY_MANAGER = 'Doctrine\ORM\EntityManagerInterface';

    private const string DBAL_BUILDER = 'Doctrine\DBAL\Query\QueryBuilder';

    private const string ORM_BUILDER = 'Doctrine\ORM\QueryBuilder';

    private const string PLATFORM = 'Doctrine\DBAL\Platforms\AbstractPlatform';

    private const string METADATA = 'Doctrine\ORM\Mapping\ClassMetadata';

    /**
     * The methods of each query builder whose every argument is a fragment of the query, by lowercase name.
     */
    private const array BUILDER_METHODS = [
        self::DBAL_BUILDER => [
            'select', 'addselect', 'from', 'join', 'innerjoin', 'leftjoin', 'rightjoin', 'where', 'andwhere', 'orwhere',
            'having', 'andhaving', 'orhaving', 'groupby', 'addgroupby', 'orderby', 'addorderby', 'set', 'update',
            'delete', 'insert', 'values',
        ],
        self::ORM_BUILDER => [
            'select', 'addselect', 'orwhere', 'having', 'andhaving', 'orhaving', 'groupby', 'addgroupby', 'orderby',
            'addorderby', 'set',
        ],
    ];

    /**
     * The arguments of the entity manager and of the connection that hold SQL or DQL, by lowercase method name: each
     * with its position, its name, and whether only the keys of the array it is are SQL.
     */
    private const array METHOD_ARGUMENTS = [
        self::ENTITY_MANAGER => [
            'createquery' => [[0, 'dql', false]],
            'createnativequery' => [[0, 'sql', false]],
        ],
        self::CONNECTION => [
            'prepare' => [[0, 'sql', false]],
            'executequery' => [[0, 'sql', false]],
            'executecachequery' => [[0, 'sql', false]],
            'executestatement' => [[0, 'sql', false]],
            'insert' => [[0, 'table', false], [1, 'data', true]],
            'update' => [[0, 'table', false], [1, 'data', true], [2, 'criteria', true]],
            'delete' => [[0, 'table', false], [1, 'criteria', true]],
        ],
    ];

    /**
     * The prefixes of the methods of the connection whose first argument, `$query`, is the query, in lowercase.
     */
    private const array CONNECTION_PREFIXES = ['fetch', 'iterate'];

    /**
     * The methods whose result is the query a builder wrote from the fragments this rule checks, by lowercase name.
     */
    private const array WRITTEN_QUERIES = [
        self::DBAL_BUILDER => 'getsql',
        self::ORM_BUILDER => 'getdql',
    ];

    /**
     * The methods that quote an identifier, so that nothing in it can end the quotes, by lowercase name.
     */
    private const array QUOTING_METHODS = ['quoteidentifier', 'quotesingleidentifier'];

    /**
     * The methods of the mapping of an entity that return a name its attributes declare, by lowercase name.
     */
    private const array MAPPED_NAMES = ['gettablename', 'getcolumnname'];

    /**
     * The functions whose result is made only of their arguments, by lowercase name.
     */
    private const array JOINING_FUNCTIONS = ['sprintf', 'implode'];

    /**
     * The objects a query builder takes in place of a string: its expression objects, and the direction of a sort.
     */
    private const array EXPRESSIONS = [
        'SortDirection',
        'Doctrine\DBAL\Query\Expression\CompositeExpression',
        'Doctrine\ORM\Query\Expr\Base',
        'Doctrine\ORM\Query\Expr\Comparison',
        'Doctrine\ORM\Query\Expr\Func',
        'Doctrine\ORM\Query\Expr\Math',
        'Doctrine\ORM\Query\Expr\Join',
        'Doctrine\ORM\Query\Expr\OrderBy',
    ];

    /**
     * How deep the rule looks into nested arrays.
     */
    private const int DEPTH = 2;

    #[Override]
    public function getNodeType(): string
    {
        return MethodCall::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    #[Override]
    public function processNode(Node $node, Scope $scope): array
    {
        if (!$node->name instanceof Identifier || $node->isFirstClassCallable()) {
            return [];
        }

        $method = $node->name->toLowerString();
        $receiver = TypeCombinator::removeNull($scope->getType($node->var));
        $class = $this->builder($receiver, $method);
        $arguments = null;

        if (null === $class) {
            $query = $this->query($receiver, $method);

            if (null === $query) {
                return [];
            }

            [$class, $arguments] = $query;
        }

        $errors = [];
        $position = 0;

        foreach ($node->getArgs() as $argument) {
            $keysOnly = null === $arguments ? false : $this->keysOnly($arguments, $argument, $position);
            $error = null === $keysOnly ? null : $this->check($argument, $keysOnly, $position, $class.'::'.$node->name->name.'()', $scope);

            if ($error instanceof IdentifierRuleError) {
                $errors[] = $error;
            }

            if (null === $argument->name) {
                ++$position;
            }
        }

        return $errors;
    }

    /**
     * The error of an argument that holds SQL, when what it holds, or the keys of it, is not safe.
     */
    private function check(Arg $argument, bool $keysOnly, int $position, string $call, Scope $scope): ?IdentifierRuleError
    {
        $type = $scope->getType($argument->value);

        if ($argument->unpack) {
            $type = $type->getIterableValueType();
        }

        if ($keysOnly) {
            $type = $type->getIterableKeyType();
        }

        if ($this->isSafe($type, 0) || (!$keysOnly && !$argument->unpack && $this->isSafeExpression($argument->value, $scope))) {
            return null;
        }

        $label = ($argument->name instanceof Identifier ? '$'.$argument->name->name : '#'.($position + 1)).($keysOnly ? ' (its keys)' : '');

        return RuleErrorBuilder::message(\sprintf('Argument %s of %s is SQL built from %s, not a literal string: bind each value as a parameter, and take each identifier from a constant or from a validator that returns a literal-string.', $label, $call, $type->describe(VerbosityLevel::typeOnly())))
            ->identifier(self::IDENTIFIER)
            ->line($argument->getStartLine())
            ->tip('A validator of names, such as tableName(), checks its argument with preg_match() and declares @return literal-string: the one place where a string becomes a literal one.')
            ->build();
    }

    /**
     * The query builder whose method this is, when it is one whose every argument is a fragment of the query.
     */
    private function builder(Type $receiver, string $method): ?string
    {
        foreach (self::BUILDER_METHODS as $class => $methods) {
            if (\in_array($method, $methods, true) && $this->is($receiver, $class)) {
                return $class;
            }
        }

        return null;
    }

    /**
     * The entity manager or the connection whose method this is, with the arguments of it that hold SQL or DQL.
     *
     * @return array{string, list<array{int, string, bool}>}|null
     */
    private function query(Type $receiver, string $method): ?array
    {
        foreach (self::METHOD_ARGUMENTS as $class => $methods) {
            $arguments = $methods[$method] ?? null;

            if (null === $arguments && self::CONNECTION === $class && array_any(self::CONNECTION_PREFIXES, static fn (string $prefix): bool => str_starts_with($method, $prefix))) {
                $arguments = [[0, 'query', false]];
            }

            if (null !== $arguments && $this->is($receiver, $class)) {
                return [$class, $arguments];
            }
        }

        return null;
    }

    /**
     * Whether only the keys of the argument are SQL, for an argument that holds SQL; null for one that holds none, or
     * that is unpacked, whose position cannot be told.
     *
     * @param list<array{int, string, bool}> $arguments
     */
    private function keysOnly(array $arguments, Arg $argument, int $position): ?bool
    {
        if ($argument->unpack) {
            return null;
        }

        foreach ($arguments as [$index, $name, $keysOnly]) {
            if ($argument->name instanceof Identifier ? $name === $argument->name->name : $index === $position) {
                return $keysOnly;
            }
        }

        return null;
    }

    private function is(Type $type, string $class): bool
    {
        return new ObjectType($class)->isSuperTypeOf($type)->yes();
    }

    /**
     * Whether every value the type may take is safe in a query; an array's keys, which are never arrays, are checked as
     * at the deepest level.
     */
    private function isSafe(Type $type, int $depth): bool
    {
        if ($type->isNull()->yes()) {
            return true;
        }

        $type = TypeCombinator::removeNull($type);

        if ($type instanceof UnionType) {
            return array_all($type->getTypes(), fn (Type $member): bool => $this->isSafe($member, $depth));
        }

        if ($type->isLiteralString()->yes() || $type->isInteger()->yes() || $type->isClassString()->yes() || $this->isExpression($type)) {
            return true;
        }

        return $depth < self::DEPTH
            && $type->isArray()->yes()
            && $this->isSafe($type->getIterableKeyType(), self::DEPTH)
            && $this->isSafe($type->getIterableValueType(), $depth + 1);
    }

    /**
     * Whether a string is put together only from safe parts and from SQL that Doctrine writes, when its type alone does
     * not tell.
     */
    private function isSafeExpression(Expr $expression, Scope $scope): bool
    {
        return match (true) {
            $this->isSafe($scope->getType($expression), 0) => true,
            $expression instanceof Concat => $this->isSafeExpression($expression->left, $scope) && $this->isSafeExpression($expression->right, $scope),
            $expression instanceof InterpolatedString => array_all($expression->parts, fn (Expr|InterpolatedStringPart $part): bool => $part instanceof InterpolatedStringPart || $this->isSafeExpression($part, $scope)),
            $expression instanceof MethodCall => $this->isWrittenByDoctrine($expression, $scope),
            $expression instanceof FuncCall => $this->isJoined($expression, $scope),
            default => false,
        };
    }

    /**
     * Whether the call is `sprintf()` or `implode()` given safe arguments only. The name is compared without its
     * namespace, as PHP falls back to the global function.
     */
    private function isJoined(FuncCall $call, Scope $scope): bool
    {
        return $call->name instanceof Name
            && 1 === \count($call->name->getParts())
            && \in_array($call->name->toLowerString(), self::JOINING_FUNCTIONS, true)
            && !$call->isFirstClassCallable()
            && $this->areSafeArguments($call->getArgs(), $scope);
    }

    /**
     * @param array<Arg> $arguments
     */
    private function areSafeArguments(array $arguments, Scope $scope): bool
    {
        return array_all($arguments, fn (Arg $argument): bool => $argument->unpack
            ? $this->isSafe($scope->getType($argument->value)->getIterableValueType(), 0)
            : $this->isSafeExpression($argument->value, $scope));
    }

    /**
     * Whether the call returns SQL or DQL that Doctrine wrote: the query of a builder, a quoted identifier, a name from
     * the mapping, or the SQL of a platform method whose arguments are themselves safe.
     */
    private function isWrittenByDoctrine(MethodCall $call, Scope $scope): bool
    {
        if (!$call->name instanceof Identifier || $call->isFirstClassCallable()) {
            return false;
        }

        $method = $call->name->toLowerString();
        $receiver = TypeCombinator::removeNull($scope->getType($call->var));

        foreach (self::WRITTEN_QUERIES as $class => $written) {
            if ($written === $method && $this->is($receiver, $class)) {
                return true;
            }
        }

        if (\in_array($method, self::QUOTING_METHODS, true)) {
            return $this->is($receiver, self::CONNECTION) || $this->is($receiver, self::PLATFORM);
        }

        if (\in_array($method, self::MAPPED_NAMES, true)) {
            return $this->is($receiver, self::METADATA);
        }

        $writesSql = str_starts_with($method, 'get') && (str_ends_with($method, 'sql') || str_ends_with($method, 'expression'))
            || 'modifylimitquery' === $method;

        return $writesSql
            && $this->is($receiver, self::PLATFORM)
            && $this->areSafeArguments($call->getArgs(), $scope);
    }

    private function isExpression(Type $type): bool
    {
        $classes = $type->getObjectClassNames();

        return [] !== $classes
            && $type->isObject()->yes()
            && array_all($classes, fn (string $class): bool => array_any(self::EXPRESSIONS, fn (string $expression): bool => $this->is(new ObjectType($class), $expression)));
    }
}
