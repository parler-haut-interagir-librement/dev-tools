<?php

declare(strict_types=1);

namespace Phil\DevTools\Config;

/**
 * The expressions the `Forbidden` layer of Deptrac leaves out, in a few alternations of bounded length: PCRE stopped
 * compiling the single expression of negative lookaheads used before at about 38,000 characters, a thousand layers.
 */
final class Exclusions
{
    /**
     * The longest alternation, a quarter of what PCRE refused, whatever the size of the workspace.
     */
    public const int MAX_LENGTH = 8_000;

    private function __construct()
    {
    }

    /**
     * The expressions, each once, joined into alternations anchored at the start of the class name
     * (`^(?:Phil\\Slug\\.*|Psr\\.*)`) of at most `MAX_LENGTH` characters, but an expression longer on its own. The
     * group keeps an alternation inside an expression from escaping the anchor.
     *
     * @param list<string> $regexes
     *
     * @return list<string>
     */
    public static function of(array $regexes): array
    {
        $exclusions = [];
        $alternation = [];
        $length = 0;

        foreach (array_unique(array_map(static fn (string $regex): string => ltrim($regex, '^'), $regexes)) as $regex) {
            if ([] !== $alternation && $length + 1 + \strlen($regex) > self::MAX_LENGTH) {
                $exclusions[] = '^(?:'.implode('|', $alternation).')';
                $alternation = [];
            }

            $length = [] === $alternation ? \strlen($regex) : $length + 1 + \strlen($regex);
            $alternation[] = $regex;
        }

        if ([] !== $alternation) {
            $exclusions[] = '^(?:'.implode('|', $alternation).')';
        }

        return $exclusions;
    }
}
