<?php

declare(strict_types=1);

namespace Phil\DevTools\Process;

use Override;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Runs each command with its output captured, then written to the error output: the standard output of `phil-dev`
 * keeps a JSON report alone. A command with a timeout runs as it would, its output on the terminal.
 */
final readonly class ErrorOutputRunner implements ProcessRunner
{
    public function __construct(private ProcessRunner $runner, private OutputInterface $errors)
    {
    }

    #[Override]
    public function run(array $command, string $directory, array $environment = [], ?int $timeout = null): ProcessResult
    {
        if (null !== $timeout) {
            return $this->runner->run($command, $directory, $environment, $timeout);
        }

        $result = $this->runner->capture($command, $directory, $environment, withErrors: true);
        $this->errors->write($result->output, options: OutputInterface::OUTPUT_RAW);

        return new ProcessResult($result->exitCode);
    }

    #[Override]
    public function capture(array $command, string $directory, array $environment = [], bool $withErrors = false): ProcessResult
    {
        return $this->runner->capture($command, $directory, $environment, $withErrors);
    }
}
