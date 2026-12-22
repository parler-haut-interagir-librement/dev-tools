<?php

declare(strict_types=1);

namespace Phil\DevTools\Testing\Query;

/**
 * What two executions of one query share: its SQL without its values, its spacing and the length of its `IN` lists.
 */
final class QueryShape
{
    /** Skipped by the patterns that start with it: a digit, an apostrophe or a space it holds is part of a name. */
    private const string QUOTED_IDENTIFIER = '(?:"[^"]*"|`[^`]*`)(*SKIP)(*FAIL)';

    public static function of(string $sql): string
    {
        return preg_replace([
            '~'.self::QUOTED_IDENTIFIER.'|\'(?:[^\']|\'\')*+\'|\b\d+(?:\.\d+)?\b~',
            '~'.self::QUOTED_IDENTIFIER.'|\s+~',
            '~\bIN ?\( ?(?:\?|:\w+)(?: ?, ?(?:\?|:\w+))* ?\)~i',
        ], ['?', ' ', 'IN (?, …)'], trim($sql)) ?? $sql;
    }
}
