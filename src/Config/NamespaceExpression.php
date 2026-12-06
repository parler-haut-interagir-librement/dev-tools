<?php

declare(strict_types=1);

namespace Phil\DevTools\Config;

/**
 * What the regular expressions of the Deptrac layers say about namespaces: the namespace one starts with, whether one
 * covers a namespace, and one narrowed by those that start inside it, so that a class sits in one generated layer only.
 */
final class NamespaceExpression
{
    private function __construct()
    {
    }

    /**
     * The namespace a regular expression starts with, without its last separator: `^League\\Uri\\.*` →
     * `League\Uri`, `^Psr\\Log\\LoggerInterface$` → `Psr\Log`; null when it starts with no namespace segment
     * followed by a separator.
     */
    public static function namespaceOf(string $regex): ?string
    {
        if (1 !== preg_match('/^\^((?:[A-Za-z0-9_]+\\\\\\\\)+)/', $regex, $match)) {
            return null;
        }

        return rtrim(str_replace('\\\\', '\\', $match[1]), '\\');
    }

    /**
     * Whether one of the regular expressions matches the classes of a namespace.
     *
     * @param list<string> $regexes
     */
    public static function covers(array $regexes, string $namespace): bool
    {
        return array_any($regexes, static fn (string $regex): bool => 1 === preg_match('{'.$regex.'}', $namespace.'\\Probe'));
    }

    /**
     * A regular expression that starts with a namespace, without the classes of the expressions given that start inside
     * it: `^Doctrine\\ORM\\.*` without `^Doctrine\\ORM\\Mapping\\.*` is
     * `^(?!Doctrine\\ORM\\Mapping\\.*)Doctrine\\ORM\\.*`. An expression that starts with no namespace, on either
     * side, is kept as it is.
     *
     * @param list<string> $others
     */
    public static function narrowed(string $regex, array $others): string
    {
        $namespace = self::namespaceOf($regex);

        if (null === $namespace) {
            return $regex;
        }

        $lookaheads = '';

        foreach ($others as $other) {
            $inside = self::namespaceOf($other);

            if ($other !== $regex && null !== $inside && str_starts_with($inside.'\\', $namespace.'\\')) {
                $lookaheads .= '(?!'.ltrim($other, '^').')';
            }
        }

        return '^'.$lookaheads.ltrim($regex, '^');
    }
}
