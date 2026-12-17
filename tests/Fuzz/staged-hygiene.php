<?php

declare(strict_types=1);

/*
 * What `phil-dev staged hygiene` reads of git, on input nobody wrote: the first line of the input names the staged
 * files, separated by spaces, and the rest is read as the patch of the index. Whatever it holds, each finding names one
 * of those files, with a line number from 1 when it has one, without a warning nor an exception.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\DevTools\Hygiene\StagedHygiene;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    error_clear_last();
    [$names, $patch] = array_pad(explode("\n", $input, 2), 2, '');
    $files = array_values(array_filter(explode(' ', $names), static fn (string $file): bool => '' !== $file));

    foreach (StagedHygiene::findings($files, $files, $patch) as $finding) {
        $named = array_any($files, static fn (string $file): bool => 1 === preg_match('/^'.preg_quote($file, '/').'(?::[1-9]\d*)?: /', $finding));

        if (!$named) {
            throw new LogicException(sprintf('"%s" gave the finding "%s", which names none of its files.', $input, $finding));
        }
    }

    if (null !== error_get_last()) {
        throw new LogicException(sprintf('"%s" raised: %s', $input, error_get_last()['message']));
    }
});
$config->setMaxLen(512);
