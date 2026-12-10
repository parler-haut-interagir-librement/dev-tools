<?php

declare(strict_types=1);

namespace Phil\DevTools\Fuzz;

/**
 * An output handler that lets the output of php-fuzzer through and notes the crashes it reports.
 *
 * php-fuzzer exits with 0 after a crash: once a seed of the corpus crashes ("CORPUS CRASH in …!", no crash file), once
 * it reaches its maximum of crashes, once its runs are done. The launcher `resources/fuzz/php-fuzzer.php` exits with 1
 * when the watch saw one. Like MutatorPatch, it uses no other class of phil/dev-tools.
 */
final class CrashWatch
{
    /**
     * The lines php-fuzzer prints for a crash: CRASH, CORPUS CRASH and DUPLICATE CRASH.
     */
    public const string CRASH_LINE = '/^(?:CORPUS |DUPLICATE )?CRASH\b/m';

    private bool $crashed = false;

    /**
     * Called for each write, the output buffer of the launcher having a chunk size of 1: php-fuzzer prints the line of a
     * crash in a single echo, at the start of a line.
     *
     * @return string the output, unchanged
     */
    public function __invoke(string $output): string
    {
        if (1 === preg_match(self::CRASH_LINE, $output)) {
            $this->crashed = true;
        }

        return $output;
    }

    public function crashed(): bool
    {
        return $this->crashed;
    }
}
