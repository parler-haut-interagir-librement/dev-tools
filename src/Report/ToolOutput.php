<?php

declare(strict_types=1);

namespace Phil\DevTools\Report;

/**
 * The findings of a linter that writes one per line, as `file:line[:column]` then the message: cspell
 * (`a.md:3:10 - Unknown word`), markdownlint-cli2 (`a.md:3 MD022/blanks-around-headings …`) and Vale with
 * `--output=line` (`a.md:3:1:Vale.Spelling:…`). The lines of progress and of summary are left out.
 */
final class ToolOutput
{
    private const string LINE = '{^(?<file>[^\s:][^:]*):(?<line>\d+)(?::\d+)?(?:\s+-\s+|\s+|:)(?<message>\S.*)$}D';

    /**
     * @return list<array{file: string, line: int, message: string}>
     */
    public static function findings(string $output): array
    {
        $findings = [];

        foreach (explode("\n", $output) as $line) {
            if (1 === preg_match(self::LINE, rtrim($line), $match)) {
                $findings[] = ['file' => $match['file'], 'line' => (int) $match['line'], 'message' => $match['message']];
            }
        }

        return $findings;
    }
}
