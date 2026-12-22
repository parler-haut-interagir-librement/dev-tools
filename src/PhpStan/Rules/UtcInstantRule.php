<?php

declare(strict_types=1);

namespace Phil\DevTools\PhpStan\Rules;

use Override;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Attribute;
use PhpParser\Node\AttributeGroup;
use PhpParser\Node\ComplexType;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\Param;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Property;
use PhpParser\Node\UnionType;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * An instant goes to the database as `datetime_utc_immutable`, never as `datetime_immutable` or `datetimetz_immutable`.
 *
 * `datetime_immutable` writes the wall time of the object's own timezone and drops the timezone: the same instant
 * written from two servers, or before and after a change of `date.timezone`, reads back as two moments. The UTC type
 * writes and reads every value in UTC. The rule reports the two types wherever Doctrine is told them: a
 * `Types::DATETIME_IMMUTABLE` or `Types::DATETIMETZ_IMMUTABLE` constant (columns of a schema, types of parameters), the
 * type name as a string passed to a method of DBAL that takes a type or held in an array (a key `input` excepted: that
 * is the option of a Symfony form, not a column), a `#[Column]` that names it, and a `#[Column]` without a type on a `\DateTimeImmutable` or
 * `\DateTimeInterface` property, which Doctrine maps as `datetime_immutable`.
 *
 * A wall time stored next to its timezone is no instant: its line ignores the identifier `phil.utcInstant`, with the
 * reason. Names are read as written and never loaded; type names, as Doctrine registers them, in lowercase.
 *
 * @implements Rule<Node>
 */
final class UtcInstantRule implements Rule
{
    public const string IDENTIFIER = 'phil.utcInstant';

    private const string COLUMN = 'doctrine\orm\mapping\column';

    private const string TYPES = 'doctrine\dbal\types\types';

    /**
     * The refused types, by their name, and the constant of `Doctrine\DBAL\Types\Types` that names each.
     */
    private const array REFUSED = [
        'datetime_immutable' => 'DATETIME_IMMUTABLE',
        'datetimetz_immutable' => 'DATETIMETZ_IMMUTABLE',
    ];

    /**
     * The native types Doctrine maps as `datetime_immutable` when a column names no type, by lowercase name.
     */
    private const array INFERRED = ['datetimeimmutable', 'datetimeinterface'];

    /**
     * The methods of DBAL that take a type by its name, in lowercase: parameters, schema columns and the registry.
     */
    private const array TYPED_METHODS = [
        'setparameter',
        'createnamedparameter',
        'createpositionalparameter',
        'bindvalue',
        'settypename',
        'addcolumn',
        'gettype',
    ];

    /**
     * The key of a Symfony form option whose value names a PHP class, never a column type.
     */
    private const string FORM_INPUT = 'input';

    #[Override]
    public function getNodeType(): string
    {
        return Node::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    #[Override]
    public function processNode(Node $node, Scope $scope): array
    {
        return match (true) {
            $node instanceof ClassLike => $this->mapping($node),
            $node instanceof ClassConstFetch => $this->constant($node),
            // PHPStan visits a nullsafe call again as a plain method call: one report is enough.
            $node instanceof MethodCall, $node instanceof StaticCall => $this->arguments($node),
            $node instanceof Array_ => $this->items($node),
            default => [],
        };
    }

    /**
     * The columns of a class mapped with a refused type: named as a string, or left to Doctrine on a date property.
     * A constant is left to the constant fetch, which PHPStan visits inside attributes too.
     *
     * @return list<IdentifierRuleError>
     */
    private function mapping(ClassLike $class): array
    {
        $errors = [];

        foreach ($this->properties($class) as [$type, $groups]) {
            $column = $this->column($groups);

            if (!$column instanceof Attribute) {
                continue;
            }

            $declared = $this->declaredType($column);

            if ($declared instanceof String_) {
                $refused = $this->refusedName($declared);

                if (null !== $refused) {
                    $errors[] = $this->error($refused, $declared->getStartLine());
                }
            } elseif (!$declared instanceof Expr && null !== $type && $this->isInferredDate($type)) {
                $errors[] = $this->error('datetime_immutable', $column->getStartLine());
            }
        }

        return $errors;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private function constant(ClassConstFetch $fetch): array
    {
        if (!$fetch->class instanceof Name || !$fetch->name instanceof Identifier || self::TYPES !== strtolower($fetch->class->toString())) {
            return [];
        }

        $refused = array_search($fetch->name->toString(), self::REFUSED, true);

        return \is_string($refused) ? [$this->error($refused, $fetch->getStartLine())] : [];
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private function arguments(MethodCall|StaticCall $call): array
    {
        if (!$call->name instanceof Identifier || !\in_array($call->name->toLowerString(), self::TYPED_METHODS, true) || $call->isFirstClassCallable()) {
            return [];
        }

        $errors = [];

        foreach ($call->getArgs() as $argument) {
            $refused = $argument->value instanceof String_ ? $this->refusedName($argument->value) : null;

            if (null !== $refused) {
                $errors[] = $this->error($refused, $argument->getStartLine());
            }
        }

        return $errors;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private function items(Array_ $array): array
    {
        $errors = [];

        foreach ($array->items as $item) {
            $isFormInput = $item->key instanceof String_ && self::FORM_INPUT === $item->key->value;
            $refused = !$isFormInput && $item->value instanceof String_ ? $this->refusedName($item->value) : null;

            if (null !== $refused) {
                $errors[] = $this->error($refused, $item->value->getStartLine());
            }
        }

        return $errors;
    }

    private function refusedName(String_ $string): ?string
    {
        return \array_key_exists($string->value, self::REFUSED) ? $string->value : null;
    }

    private function error(string $type, int $line): IdentifierRuleError
    {
        return RuleErrorBuilder::message(\sprintf('An instant is stored as "%s": use Types::DATETIME_UTC_IMMUTABLE, which writes and reads it in UTC.', $type))
            ->identifier(self::IDENTIFIER)
            ->line($line)
            ->tip('A wall time kept next to its timezone is no instant: ignore phil.utcInstant on its line, with the reason.')
            ->build();
    }

    /**
     * The properties of a class, declared or promoted: their native type and attributes.
     *
     * @return list<array{Identifier|Name|ComplexType|null, array<AttributeGroup>}>
     */
    private function properties(ClassLike $class): array
    {
        $properties = [];

        foreach ($class->stmts as $statement) {
            if ($statement instanceof Property) {
                $properties[] = [$statement->type, $statement->attrGroups];
            } elseif ($statement instanceof ClassMethod && '__construct' === $statement->name->toLowerString()) {
                foreach ($statement->params as $param) {
                    if ($this->isPromoted($param)) {
                        $properties[] = [$param->type, $param->attrGroups];
                    }
                }
            }
        }

        return $properties;
    }

    private function isPromoted(Param $param): bool
    {
        return $param->var instanceof Variable && (0 !== $param->flags || [] !== $param->hooks);
    }

    /**
     * @param array<AttributeGroup> $groups
     */
    private function column(array $groups): ?Attribute
    {
        foreach ($groups as $group) {
            foreach ($group->attrs as $attribute) {
                if (self::COLUMN === strtolower($attribute->name->toString())) {
                    return $attribute;
                }
            }
        }

        return null;
    }

    /**
     * The type a column names, by its argument `type` or its second positional argument; null when it names none.
     */
    private function declaredType(Attribute $column): ?Expr
    {
        $type = null;

        foreach ($column->args as $position => $argument) {
            if ($this->isTypeArgument($argument, $position)) {
                $type = $argument->value;
            }
        }

        return $type;
    }

    private function isTypeArgument(Arg $argument, int $position): bool
    {
        return $argument->name instanceof Identifier ? 'type' === $argument->name->toString() : 1 === $position;
    }

    /**
     * Doctrine infers a type from a single class, nullable or not: `T|null` reflects as `?T`, a wider union as none.
     */
    private function isInferredDate(Identifier|Name|ComplexType $type): bool
    {
        if ($type instanceof NullableType) {
            $type = $type->type;
        } elseif ($type instanceof UnionType) {
            $others = array_values(array_filter($type->types, static fn (Node $member): bool => !$member instanceof Identifier || 'null' !== $member->toLowerString()));
            $type = 1 === \count($others) ? $others[0] : $type;
        }

        return $type instanceof Name && \in_array(strtolower($type->toString()), self::INFERRED, true);
    }
}
