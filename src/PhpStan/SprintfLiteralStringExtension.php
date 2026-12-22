<?php

declare(strict_types=1);

namespace Phil\DevTools\PhpStan;

use Override;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Type\Accessory\AccessoryLiteralStringType;
use PHPStan\Type\ExpressionTypeResolverExtension;
use PHPStan\Type\IntegerType;
use PHPStan\Type\IntersectionType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

/**
 * `sprintf()` of a literal format and of literal strings or integers is a `literal-string`, as their concatenation is:
 * PHPStan forgets it unless every argument is a constant.
 *
 * PHPStan asks its own extension for `sprintf()` before those of a project and keeps the first answer, so this one
 * resolves the expression itself, from the type PHPStan gives it.
 */
final class SprintfLiteralStringExtension implements ExpressionTypeResolverExtension
{
    /**
     * The calls whose own type is being asked for, by object id: the answer to those is PHPStan's.
     *
     * @var array<int, FuncCall>
     */
    private array $resolving = [];

    #[Override]
    public function getType(Expr $expr, Scope $scope): ?Type
    {
        if (!$expr instanceof FuncCall || !$expr->name instanceof Name || 'sprintf' !== $expr->name->toLowerString() || $expr->isFirstClassCallable()) {
            return null;
        }

        $id = spl_object_id($expr);

        if (isset($this->resolving[$id])) {
            return null;
        }

        $literal = new IntersectionType([new StringType(), new AccessoryLiteralStringType()]);
        $accepted = TypeCombinator::union($literal, new IntegerType());

        foreach ($expr->getArgs() as $argument) {
            if ($argument->unpack || !$accepted->isSuperTypeOf($scope->getType($argument->value))->yes()) {
                return null;
            }
        }

        $this->resolving[$id] = $expr;

        try {
            return TypeCombinator::intersect($scope->getType($expr), $literal);
        } finally {
            unset($this->resolving[$id]);
        }
    }
}
