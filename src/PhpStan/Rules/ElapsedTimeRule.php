<?php

declare(strict_types=1);

namespace Phil\DevTools\PhpStan\Rules;

use DateInterval;
use DateTimeInterface;
use Override;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Identifier;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\InterpolatedString;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\TypeCombinator;

/**
 * Hours, minutes and seconds are added to a date with `add()` or `sub()`, never with `modify()`.
 *
 * In a timezone that changes its clocks, `modify()` moves the hands and reads the timezone again: `+30 minutes` lasts
 * an hour and a half on the night the clocks go back, and `-1 second` lands an hour away. A `DateInterval` built from
 * `PT…S` lasts what it says; one built by `DateInterval::createFromDateString()` behaves as `modify()` does.
 *
 * The rule reads the literal parts of the text: a constant, a concatenation, an interpolated string, the format of a
 * `sprintf()`, the two sides of a ternary. A unit held in a variable is not seen. Days, weeks, months and years move
 * on the calendar, which is what `modify()` is for.
 *
 * @implements Rule<CallLike>
 */
final class ElapsedTimeRule implements Rule
{
    public const string IDENTIFIER = 'phil.elapsedTime';

    /**
     * An amount, in digits, in words or as a conversion of `sprintf()`, of a unit of the clock.
     */
    private const string CLOCK_AMOUNT = '/(?:(?:\d|%[-+ .\d$]*[a-z])\s*|\b(?:next|last|previous|first|third|fourth|fifth|sixth|seventh|eighth|ninth|tenth|eleventh|twelfth)\s+)(?:hour|min(?:ute)?|sec(?:ond)?)s?\b/i';

    /**
     * What stands for a value only known at run time: an amount, as far as the units are concerned.
     */
    private const string UNKNOWN = '1';

    #[Override]
    public function getNodeType(): string
    {
        return CallLike::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    #[Override]
    public function processNode(Node $node, Scope $scope): array
    {
        $method = $this->method($node, $scope);

        if (null === $method || $node->isFirstClassCallable()) {
            return [];
        }

        $text = $node->getArgs()[0]->value ?? null;

        if (!$text instanceof Expr || 1 !== preg_match(self::CLOCK_AMOUNT, $this->text($text, $scope))) {
            return [];
        }

        return [
            RuleErrorBuilder::message(\sprintf("%s given hours, minutes or seconds is wrong when the clocks change: add or subtract a new DateInterval('PT…S').", $method))
                ->identifier(self::IDENTIFIER)
                ->tip('add() and sub() count elapsed time in every timezone; a negative number of seconds is subtracted, since PT-5S is refused.')
                ->build(),
        ];
    }

    /**
     * The method that reads a relative date, as the message names it, or null for any other call.
     */
    private function method(Node $call, Scope $scope): ?string
    {
        // PHPStan visits a nullsafe call again as a plain method call: one report is enough.
        if ($call instanceof MethodCall && $call->name instanceof Identifier && 'modify' === $call->name->toLowerString()) {
            $date = TypeCombinator::removeNull($scope->getType($call->var));

            return new ObjectType(DateTimeInterface::class)->isSuperTypeOf($date)->yes() ? 'modify()' : null;
        }

        if ($call instanceof StaticCall && $call->class instanceof Name && $call->name instanceof Identifier && 'createfromdatestring' === $call->name->toLowerString()) {
            return DateInterval::class === $scope->resolveName($call->class) ? 'DateInterval::createFromDateString()' : null;
        }

        return null;
    }

    private function text(Expr $expr, Scope $scope): string
    {
        $constants = $scope->getType($expr)->getConstantStrings();

        if ([] !== $constants) {
            return implode('|', array_map(static fn (ConstantStringType $constant): string => $constant->getValue(), $constants));
        }

        return match (true) {
            $expr instanceof Concat => $this->text($expr->left, $scope).$this->text($expr->right, $scope),
            $expr instanceof InterpolatedString => implode('', array_map(
                fn (Expr|InterpolatedStringPart $part): string => $part instanceof Expr ? $this->text($part, $scope) : $part->value,
                $expr->parts,
            )),
            $expr instanceof Ternary => $this->text($expr->if ?? $expr->cond, $scope).'|'.$this->text($expr->else, $scope),
            $expr instanceof FuncCall && $expr->name instanceof Name && 'sprintf' === $expr->name->toLowerString() && !$expr->isFirstClassCallable() => $this->text($expr->getArgs()[0]->value, $scope),
            default => self::UNKNOWN,
        };
    }
}
