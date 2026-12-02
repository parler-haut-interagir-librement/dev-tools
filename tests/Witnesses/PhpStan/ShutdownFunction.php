<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Witnesses\PhpStan;

/**
 * A shutdown function runs when the worker stops, not after the request.
 *
 * Expected identifier: `phil.processState`
 */
function shutdownFunctionWitness(): void
{
    register_shutdown_function(static function (): void {
    });
}
