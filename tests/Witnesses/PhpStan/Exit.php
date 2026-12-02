<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Witnesses\PhpStan;

/**
 * An exit stops the worker, not the request. `die` is the same construct, which PHP-CS-Fixer writes `exit`, so that
 * this witness stands for both.
 *
 * Expected identifier: `phil.processState`
 */
function exitWitness(bool $done): void
{
    if ($done) {
        exit(0);
    }
}
