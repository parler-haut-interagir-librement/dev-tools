<?php

declare(strict_types=1);

/*
 * The reader of ICU arguments, on messages nobody wrote: whatever it reads, it throws nothing, refuses with null or
 * returns arguments of a known type whose selectors are words without spaces nor braces, and never nests deeper than
 * its bound.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\DevTools\Translation\IcuArguments;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    $arguments = IcuArguments::read($input);

    if (null === $arguments) {
        return;
    }

    if (substr_count($input, '{') < count($arguments)) {
        throw new LogicException('More arguments than opening braces.');
    }

    foreach ($arguments as [$name, $type, $selectors]) {
        if (!in_array($type, ['plural', 'selectordinal', 'select'], true) || !str_contains($input, $name)) {
            throw new LogicException(sprintf('"%s" of type "%s" is not an argument the input holds.', $name, $type));
        }

        foreach ($selectors as $selector) {
            if ('' === $selector || 1 === preg_match('/[\s{}]/', $selector) || !str_contains($input, $selector)) {
                throw new LogicException(sprintf('"%s" is not a selector.', $selector));
            }
        }
    }
});
$config->setMaxLen(1024);
