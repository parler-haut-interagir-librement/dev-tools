<?php

declare(strict_types=1);

namespace Phil\DevTools\Command;

use Override;
use Phil\DevTools\Exception\InvalidManifest;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'bench', description: 'Runs the benchmarks, stores them as the baseline, or compares them with it', help: <<<'TXT'
    Runs phil/bench, required by the root or installed in vendor-bin/bench, on the tests/ directory of the
    package, or of each member of a monorepo: PHIL_DEV_PACKAGES narrows them, and a path among the arguments
    replaces them.

    --baseline stores the run in var/bench: timings belong to the machine that measured them, so the baseline
    stays on it, made on the commit the comparison starts from.
    --compare runs again against that baseline, and fails when a subject sends more SQL queries, or when the
    Mann-Whitney test finds it slower and the mode of its time grew by more than the threshold: --threshold,
    else the root's bench.threshold, else 5 %.
    TXT)]
final class BenchCommand extends WorkspaceCommand
{
    /**
     * The tolerance of phil/bench itself.
     */
    public const int DEFAULT_THRESHOLD = 5;

    #[Override]
    protected function configure(): void
    {
        $this
            ->addOption('baseline', null, InputOption::VALUE_NONE, 'Store this run as the baseline')
            ->addOption('compare', null, InputOption::VALUE_NONE, 'Compare this run with the baseline')
            ->addOption('threshold', null, InputOption::VALUE_REQUIRED, 'For --compare: the slowdown allowed, in percent')
            ->addArgument('arguments', InputArgument::IS_ARRAY, 'More arguments for the tool, after --');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $root = $this->workspace()->root;
        $baseline = true === $input->getOption('baseline');
        $threshold = !$baseline && true === $input->getOption('compare')
            ? $this->threshold($input->getOption('threshold') ?? $root->manifest->get('bench', 'threshold'))
            : null;

        /** @var list<string> $arguments */
        $arguments = $input->getArgument('arguments');
        $paths = $this->pathsBesides($arguments);

        if ([] === $paths) {
            $output->writeln($this->workspace()->isNarrowed() ? 'No benchmark in the packages PHIL_DEV_PACKAGES names: nothing to run.' : 'No tests directory: nothing to run.');

            return self::SUCCESS;
        }

        $bench = $this->bench();

        if (null === $bench) {
            $output->writeln('<error>phil/bench is not installed: composer require --dev phil/bench.</error>');

            return self::FAILURE;
        }

        $options = match (true) {
            $baseline => ['--baseline'],
            null !== $threshold => ['--compare', '--tolerance='.$threshold],
            default => [],
        };

        return $this->runner->run([$bench, 'run', ...$options, ...$arguments, ...($paths ?? [])], $root->dir)->exitCode;
    }

    /**
     * The binary of phil/bench: the root requires it for the attributes of its benchmarks, or keeps it apart.
     */
    private function bench(): ?string
    {
        return array_find([$this->workspace()->root->path('vendor/bin/phil-bench'), $this->tool('bench', 'phil-bench')], static fn (string $file): bool => is_file($file));
    }

    /**
     * The directories phil/bench searches, null when the arguments name some themselves.
     *
     * @param list<string> $arguments
     *
     * @return list<string>|null
     */
    private function pathsBesides(array $arguments): ?array
    {
        $root = $this->workspace()->root;

        foreach ($arguments as $argument) {
            if (!str_starts_with($argument, '-') && (file_exists($argument) || file_exists($root->path($argument)))) {
                return null;
            }
        }

        $paths = [];

        foreach ($this->workspace()->targets() as $package) {
            if (is_dir($package->path('tests'))) {
                $paths[] = $package->path('tests');
            }
        }

        return $paths;
    }

    private function threshold(mixed $value): int
    {
        if (null === $value) {
            return self::DEFAULT_THRESHOLD;
        }

        $threshold = self::wholeNumber($value);

        if (null === $threshold || $threshold < 0) {
            throw new InvalidManifest('The bench threshold is a percentage, zero or more.');
        }

        return $threshold;
    }
}
