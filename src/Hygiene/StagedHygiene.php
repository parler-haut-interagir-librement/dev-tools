<?php

declare(strict_types=1);

namespace Phil\DevTools\Hygiene;

/**
 * What must never be committed, looked for in what is staged: conflict markers, files of secrets and keys.
 *
 * Only the lines the index adds are read, from its patch: what was committed before was read at its own commit. A
 * conflict marker is refused everywhere. Files of secrets and keys are refused outside `tests/`, where the fixtures
 * keep keys made for the tests. A finding names the file, the line and the kind of secret, never the secret itself,
 * which would end up in the logs of the hook.
 */
final readonly class StagedHygiene
{
    /**
     * The formats of keys and tokens, each by what it is. The patterns are those their issuers publish, long enough
     * that ordinary code never matches them.
     *
     * @var array<string, non-empty-string>
     */
    public const array KEYS = [
        'a private key' => '/-----BEGIN (?:[A-Z0-9]+ )*PRIVATE KEY(?: BLOCK)?-----/',
        'an AWS access key' => '/\b(?:AKIA|ASIA)[0-9A-Z]{16}\b/',
        'a GitHub token' => '/\b(?:gh[pousr]_[A-Za-z0-9]{36}|github_pat_[A-Za-z0-9]{22}_[A-Za-z0-9]{59})\b/',
        'a GitLab token' => '/\bglpat-[A-Za-z0-9_-]{20}/',
        'a Slack token' => '/\bxox[abposr]-[A-Za-z0-9-]{10,}/',
        'a Slack webhook' => '#https://hooks\.slack\.com/services/T[A-Za-z0-9_]+/B[A-Za-z0-9_]+/[A-Za-z0-9_]+#',
        'a Stripe live key' => '/\b[rs]k_live_[A-Za-z0-9]{20,}/',
        'a Google API key' => '/\bAIza[0-9A-Za-z_-]{35}/',
        'an npm token' => '/\bnpm_[A-Za-z0-9]{36}\b/',
        'an OpenAI or Anthropic key' => '/\bsk-(?:proj|svcacct|admin|ant)-[A-Za-z0-9_-]{20,}/',
    ];

    /**
     * The names of files that hold secrets: the local values of Symfony's `.env` and their dump, certificates and keys.
     */
    private const string SECRET_FILE = '/^(?:\.env(?:\.[^.]+)?\.local(?:\.php)?|id_(?:rsa|dsa|ecdsa|ed25519)|.+\.(?:pem|key|p12|pfx))$/iD';

    /**
     * A marker git leaves in a file whose merge conflicts, at the start of a line: `<<<<<<< ours`, `>>>>>>> theirs`.
     * The `=======` between them is left alone, a Markdown heading underlines itself so; the two others are enough.
     */
    private const string CONFLICT_MARKER = '/^(?:<{7}|>{7})(?:\s|$)/';

    /**
     * @param list<string> $files the files staged, added, copied, modified or renamed, in git's order
     * @param list<string> $added those of them the index adds
     * @param string       $patch the patch of the index for those files, without context, in the same order
     *
     * @return list<string> each finding, `file: what` or `file:line: what`
     */
    public static function findings(array $files, array $added, string $patch): array
    {
        // Every block starts a line with its header; the content lines start with a space, a sign or a backslash.
        $blocks = \array_slice(explode("\ndiff --git ", "\n".$patch), 1);
        $findings = [];

        foreach ($files as $index => $file) {
            $fixture = 1 === preg_match('#(?:^|/)tests/#', $file);

            if (!$fixture) {
                $findings = [...$findings, ...self::nameFindings($file, \in_array($file, $added, true))];
            }

            $findings = [...$findings, ...self::lineFindings($file, $blocks[$index] ?? '', $fixture)];
        }

        return $findings;
    }

    /**
     * @return list<string>
     */
    private static function nameFindings(string $file, bool $added): array
    {
        $name = basename($file);

        if (1 === preg_match(self::SECRET_FILE, $name)) {
            return [$file.': a file of secrets, refused outside tests/.'];
        }

        // A Symfony application commits its defaults to .env: only a new one is refused, its values belong in .env.local.
        if ($added && '.env' === $name) {
            return [$file.': a new .env, refused outside tests/: secrets go in .env.local, which git ignores.'];
        }

        return [];
    }

    /**
     * The lines the patch of one file adds, each numbered from its hunk header: before the first one, the lines that
     * start with `+` are the header's `+++`. A line number has at most 18 digits, which no file reaches: counted on, a
     * longer one would overflow the integers of PHP.
     *
     * @return list<string>
     */
    private static function lineFindings(string $file, string $block, bool $fixture): array
    {
        $findings = [];
        $number = 0;

        foreach (explode("\n", $block) as $line) {
            if (1 === preg_match('/^@@ -\d+(?:,\d+)? \+(\d{1,18})(?:,\d+)? @@/', $line, $hunk)) {
                $number = (int) $hunk[1];

                continue;
            }

            if (0 === $number || !str_starts_with($line, '+')) {
                continue;
            }

            $added = substr($line, 1);

            if (1 === preg_match(self::CONFLICT_MARKER, $added)) {
                $findings[] = \sprintf('%s:%d: a conflict marker.', $file, $number);
            }

            foreach ($fixture ? [] : self::KEYS as $kind => $pattern) {
                if (1 === preg_match($pattern, $added)) {
                    $findings[] = \sprintf('%s:%d: %s.', $file, $number, $kind);
                }
            }

            ++$number;
        }

        return $findings;
    }
}
