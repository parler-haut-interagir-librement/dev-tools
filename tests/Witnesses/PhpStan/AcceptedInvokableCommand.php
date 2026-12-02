<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Witnesses\PhpStan;

use Symfony\Component\Console\Attribute\AsCommand;

/**
 * An invokable console command, known by its attribute, reads the environment of its own process too.
 *
 * Expected identifier: `none`
 */
#[AsCommand(name: 'app:environment')]
final class AcceptedInvokableCommand
{
    public function __invoke(): int
    {
        return \is_string($_SERVER['APP_ENV'] ?? null) ? 0 : 1;
    }
}
