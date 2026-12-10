<?php

declare(strict_types=1);

/*
 * Runs nikic/php-fuzzer as its own bin/php-fuzzer does, its mutator patched to run under PHP 8.5 (see MutatorPatch), and
 * exits with 1 after a crash it reports, where php-fuzzer exits with 0 (see CrashWatch): phil-dev fuzz starts it in a
 * process of its own, with the arguments of php-fuzzer and two variables.
 *
 *     PHIL_DEV_FUZZER_AUTOLOAD=vendor-bin/fuzzer/vendor/autoload.php PHIL_DEV_FUZZER_PATCHES=var/phil-dev/fuzz/php-fuzzer \
 *         php php-fuzzer.php fuzz target.php corpus/
 */
require __DIR__.'/../../src/Fuzz/CrashWatch.php';
require __DIR__.'/../../src/Fuzz/MutatorPatch.php';

use Phil\DevTools\Fuzz\CrashWatch;
use Phil\DevTools\Fuzz\MutatorPatch;

$autoload = getenv('PHIL_DEV_FUZZER_AUTOLOAD');
$patches = getenv('PHIL_DEV_FUZZER_PATCHES');

if (!is_string($autoload) || !is_file($autoload) || !is_string($patches)) {
    echo "php-fuzzer is not installed: run composer bin fuzzer install.\n";

    exit(1);
}

error_reporting(E_ALL);

/** @var Composer\Autoload\ClassLoader $loader */
$loader = require $autoload;
$mutator = $loader->findFile(MutatorPatch::MUTATOR);

if (is_string($mutator)) {
    spl_autoload_register(new MutatorPatch($mutator, $patches), prepend: true);
}

$watch = new CrashWatch();
// A chunk size of 1 passes each write on at once: the progress of the fuzzer shows as it goes.
ob_start($watch, 1);
$status = new PhpFuzzer\Fuzzer()->handleCliArgs();
ob_end_flush();

exit(0 === $status && $watch->crashed() ? 1 : $status);
