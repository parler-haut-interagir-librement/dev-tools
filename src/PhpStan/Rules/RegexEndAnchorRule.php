<?php

declare(strict_types=1);

namespace Phil\DevTools\PhpStan\Rules;

use Override;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Attribute;
use PhpParser\Node\Const_;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassConst;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * A pattern anchored from `^` to `$` carries the modifier `D`, or ends with `\z`.
 *
 * Without `D`, `$` also matches before a final line feed: `/^[a-z]+$/` accepts "abc\n", which then goes into an
 * identifier, a header or a file name.
 *
 * The rule looks at the patterns given to the `preg_*()` functions and to the `Regex` constraint of Symfony, alone or in
 * an array, and at the class constants. It reads a pattern put together by concatenation from its two ends, and leaves
 * alone one whose modifiers are not written there. With the modifier `m`, `$` is the end of a line, on purpose.
 *
 * @implements Rule<Node>
 */
final class RegexEndAnchorRule implements Rule
{
    public const string IDENTIFIER = 'phil.regexEndAnchor';

    private const array FUNCTIONS = [
        'preg_match',
        'preg_match_all',
        'preg_replace',
        'preg_replace_callback',
        'preg_filter',
        'preg_split',
        'preg_grep',
    ];

    /**
     * The constraint by its name, never loaded: a project without the Validator component runs this rule too.
     */
    private const string CONSTRAINT = 'symfony\component\validator\constraints\regex';

    private const string START = '/^\s*(?<delimiter>[^\w\s\\\\])\^/';

    /**
     * An unescaped `$`, the closing delimiter and the modifiers.
     */
    private const string END = '/(?<!\\\\)(?:\\\\{2})*\$(?<delimiter>[^\w\s\\\\])(?<modifiers>[a-zA-Z]*)\z/';

    private const array CLOSING = ['(' => ')', '[' => ']', '{' => '}', '<' => '>'];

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
        $errors = [];

        foreach ($this->patterns($node) as $pattern) {
            if ($this->acceptsFinalLineFeed($pattern)) {
                $errors[] = RuleErrorBuilder::message('A pattern anchored by $ without the modifier D accepts a final line feed: add D, or end it with \z.')
                    ->identifier(self::IDENTIFIER)
                    ->line($pattern->getStartLine())
                    ->build();
            }
        }

        return $errors;
    }

    /**
     * @return list<Expr>
     */
    private function patterns(Node $node): array
    {
        $values = match (true) {
            $node instanceof ClassConst => array_map(static fn (Const_ $const): Expr => $const->value, $node->consts),
            $node instanceof FuncCall && $node->name instanceof Name && \in_array($node->name->toLowerString(), self::FUNCTIONS, true) && !$node->isFirstClassCallable() => $this->argument($node->getArgs()),
            $node instanceof Attribute && self::CONSTRAINT === $node->name->toLowerString() => $this->argument($node->args),
            $node instanceof New_ && $node->class instanceof Name && self::CONSTRAINT === $node->class->toLowerString() => $this->argument($node->getArgs()),
            default => [],
        };
        $patterns = [];

        foreach ($values as $value) {
            array_push($patterns, ...($value instanceof Array_ ? array_map(static fn (ArrayItem $item): Expr => $item->value, $value->items) : [$value]));
        }

        return $patterns;
    }

    /**
     * The pattern among the arguments: named, else the first.
     *
     * @param array<Arg> $args
     *
     * @return list<Expr>
     */
    private function argument(array $args): array
    {
        foreach ($args as $index => $arg) {
            if (null === $arg->name ? 0 === $index : 'pattern' === $arg->name->toLowerString()) {
                return [$arg->value];
            }
        }

        return [];
    }

    private function acceptsFinalLineFeed(Expr $pattern): bool
    {
        $first = $pattern;
        $last = $pattern;

        while ($first instanceof Concat) {
            $first = $first->left;
        }

        while ($last instanceof Concat) {
            $last = $last->right;
        }

        if (!$first instanceof String_ || !$last instanceof String_
            || 1 !== preg_match(self::START, $first->value, $start)
            || 1 !== preg_match(self::END, $last->value, $end)) {
            return false;
        }

        return $end['delimiter'] === (self::CLOSING[$start['delimiter']] ?? $start['delimiter'])
            && false === strpbrk($end['modifiers'], 'Dm');
    }
}
