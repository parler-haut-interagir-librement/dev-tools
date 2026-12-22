<?php

declare(strict_types=1);

namespace Phil\DevTools\Workspace;

/**
 * A branch alias (`0.9.x-dev`), and whether a constraint (`^0.8@dev`) accepts it. Reads the constraints the root of a
 * monorepo puts on its members — carets, tildes, wildcards and comparisons, joined by `||`, a comma or a space —
 * without composer/semver, which phil/dev-tools does not install.
 */
final readonly class BranchAlias
{
    /**
     * Above every release of the alias's minor and below the next minor, as Composer normalizes `0.9.x-dev`.
     */
    private const string PATCH = '9999999.9999999-dev';

    private function __construct(public string $alias, private string $version)
    {
    }

    public static function parse(string $alias): ?self
    {
        if (1 !== preg_match('/^(\d+)\.(\d+)\.x-dev$/D', $alias, $match)) {
            return null;
        }

        return new self($alias, $match[1].'.'.$match[2].'.'.self::PATCH);
    }

    /**
     * @return bool|null null when no alternative accepts it and one of them cannot be read
     */
    public function satisfies(string $constraint): ?bool
    {
        $unread = false;

        foreach (explode('|', str_replace('||', '|', $constraint)) as $alternative) {
            $accepted = $this->satisfiesEach($alternative);

            if (true === $accepted) {
                return true;
            }

            $unread = $unread || null === $accepted;
        }

        return $unread ? null : false;
    }

    private function satisfiesEach(string $alternative): ?bool
    {
        $accepted = true;

        // `>= 0.9` is one term, though a space also joins two.
        $alternative = preg_replace('/([<>=!^~]+)\s+/', '$1', $alternative) ?? $alternative;

        if (0 === preg_match_all('/[^\s,]+/', $alternative, $terms)) {
            return null;
        }

        foreach ($terms[0] as $term) {
            $answer = $this->satisfiesTerm(preg_replace('/@[a-zA-Z]+$/', '', $term) ?? $term);

            if (null === $answer) {
                return null;
            }

            $accepted = $accepted && $answer;
        }

        return $accepted;
    }

    private function satisfiesTerm(string $term): ?bool
    {
        if ('*' === $term) {
            return true;
        }

        // `0.9.*` is `~0.9.0`, and `1.*` is `~1.0`.
        $term = preg_replace('/^(\d+(?:\.\d+)?)\.\*$/D', '~${1}.0', $term) ?? $term;

        if (1 === preg_match('/^([\^~])(\d+(?:\.\d+){0,2})(?:-[\w.]+)?\z/', $term, $match)) {
            $parts = array_map(intval(...), explode('.', $match[2]));

            return $this->within($parts, '^' === $match[1] ? $this->caretBump($parts) : $this->tildeBump($parts));
        }

        if (1 === preg_match('/^(>=|<=|>|<|!=|==|=)?v?(\d+(?:\.\d+){0,3}(?:-[\w.]+)?)\z/', $term, $match)) {
            return version_compare($this->version, $match[2], '' === $match[1] ? '==' : $match[1]);
        }

        return null;
    }

    /**
     * From the version given to the next value of the part at `$bump`. The alias's patch, above every release, keeps
     * it clear of both bounds, whatever their pre-release.
     *
     * @param list<int> $parts
     */
    private function within(array $parts, int $bump): bool
    {
        $upper = \array_slice($parts, 0, $bump);
        $upper[] = $parts[$bump] + 1;

        return version_compare($this->version, implode('.', $parts), '>=')
            && version_compare($this->version, implode('.', $upper), '<');
    }

    /**
     * The part `^` lets grow: the first one that is not zero, or the last one given (`^0.0.3` stays below 0.0.4).
     *
     * @param list<int> $parts
     */
    private function caretBump(array $parts): int
    {
        foreach ($parts as $index => $part) {
            if (0 !== $part) {
                return $index;
            }
        }

        return \count($parts) - 1;
    }

    /**
     * The part `~` lets grow: the major for `~1` and `~1.2`, the minor for `~1.2.3`.
     *
     * @param list<int> $parts
     */
    private function tildeBump(array $parts): int
    {
        return max(0, \count($parts) - 2);
    }
}
