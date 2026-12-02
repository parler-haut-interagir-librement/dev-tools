<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Witnesses\PhpStan;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * A console command reads the environment of its own process: $_SERVER and $_ENV are allowed there.
 *
 * Expected identifier: `none`
 */
final class AcceptedConsoleCommand extends Command
{
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln(\is_string($_SERVER['APP_ENV'] ?? null) ? $_SERVER['APP_ENV'] : (\is_string($_ENV['APP_ENV'] ?? null) ? $_ENV['APP_ENV'] : 'prod'));

        return self::SUCCESS;
    }
}
