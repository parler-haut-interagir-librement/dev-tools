<?php

declare(strict_types=1);

namespace Phil\DevTools\Command;

use FilesystemIterator;
use Override;
use Phil\DevTools\DevTools;
use Phil\DevTools\Exception\InvalidManifest;
use Phil\DevTools\Exception\WorkspaceNotFound;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'fuzz', description: 'Fuzzes the parsers the packages declare, each for a time budget', help: <<<'TXT'
    Runs nikic/php-fuzzer, installed in vendor-bin/fuzzer, on each fuzz target the packages analysed declare
    under fuzz.targets — a name and a PHP file that gives $config its target —, for the time budget of
    --budget, else of the manifest's fuzz.budget, else 60 seconds each. The corpus of a target lives in
    fuzz.corpus/<name> (tests/Fuzz/corpus/<name> by default) and holds its seeds, which the run never touches:
    the fuzzer works on a copy, var/phil-dev/fuzz/<package>/<name>/corpus/, where it adds the inputs that
    reach new code and shortens the others, from one run to the next. A crash fails the run and leaves its
    input in var/phil-dev/fuzz/<package>/<name>/crash-<hash>.txt. The mutator of php-fuzzer 0.0.11 is patched
    to run under PHP 8.5, in a copy under var/phil-dev/fuzz/php-fuzzer/.

    Each target is named after its package, without the vendor, in a monorepo as in a single package, so that
    a target keeps its name in the split repository: text-diff:three-way-merge, worked on under
    var/phil-dev/fuzz/text-diff/three-way-merge/. Two members may then both declare a merge target; two that
    share a name without their vendor and a target fail the run. An argument names a target in full, or by its
    own name when a single package declares it.

    The target file loads the classes with require getenv('PHIL_DEV_AUTOLOAD'). Fuzzing is slow by nature:
    it runs as its own script, once a week and after a change to a parser.
    TXT)]
final class FuzzCommand extends WorkspaceCommand
{
    public const string AUTOLOAD_VARIABLE = 'PHIL_DEV_AUTOLOAD';

    /**
     * The fuzzer's own autoloader, under vendor-bin/fuzzer/, and the directory of its patched mutator, which the launcher
     * reads.
     */
    public const string FUZZER_AUTOLOAD_VARIABLE = 'PHIL_DEV_FUZZER_AUTOLOAD';

    public const string PATCHES_VARIABLE = 'PHIL_DEV_FUZZER_PATCHES';

    public const string PATCHES = 'var/phil-dev/fuzz/php-fuzzer';

    /**
     * Runs php-fuzzer in place of its bin/php-fuzzer, with its mutator patched for PHP 8.5.
     */
    public const string LAUNCHER = 'fuzz/php-fuzzer.php';

    public const int DEFAULT_BUDGET = 60;

    /**
     * The directory, under var/phil-dev/fuzz/<package>/<name>/, of the copy of the corpus the fuzzer works on:
     * php-fuzzer deletes an input of its corpus once it finds a shorter one with the same features, a named seed
     * among them.
     */
    public const string WORKING_CORPUS = 'corpus';

    /**
     * Between the package and the target in the full name of a target.
     */
    public const string PACKAGE_SEPARATOR = ':';

    #[Override]
    protected function configure(): void
    {
        $this
            ->addArgument('targets', InputArgument::IS_ARRAY, 'The targets to fuzz, by name; all by default')
            ->addOption('budget', null, InputOption::VALUE_REQUIRED, 'The seconds each target is fuzzed for')
            ->addOption('max-runs', null, InputOption::VALUE_REQUIRED, 'Stop each target after this many runs');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $root = $this->workspace()->root;
        /** @var list<string> $names */
        $names = $input->getArgument('targets');
        $targets = $this->targets($input->getOption('budget'), $names);

        if ([] === $targets) {
            $output->writeln('No fuzz target declared: nothing to fuzz.');
        }

        $maxRuns = $input->getOption('max-runs');
        $failures = [];

        foreach ($targets as $name => $target) {
            $work = $root->path('var/phil-dev/fuzz/'.str_replace(self::PACKAGE_SEPARATOR, '/', $name));

            $corpus = $work.'/'.self::WORKING_CORPUS;

            // The working copy lies under $work, which its mkdir creates as well.
            foreach ([$target['corpus'], $corpus] as $directory) {
                if (!is_dir($directory)) {
                    mkdir($directory, recursive: true);
                }
            }

            $this->copySeeds($target['corpus'], $corpus);

            $output->writeln(\sprintf('== %s, for %d seconds', $name, $target['budget']));
            $command = [\PHP_BINARY, DevTools::resource(self::LAUNCHER), 'fuzz', $target['file'], $corpus, ...(\is_string($maxRuns) ? ['--max-runs', $maxRuns] : [])];
            $environment = [
                self::AUTOLOAD_VARIABLE => $root->path('vendor/autoload.php'),
                self::FUZZER_AUTOLOAD_VARIABLE => $root->path('vendor-bin/fuzzer/vendor/autoload.php'),
                self::PATCHES_VARIABLE => $root->path(self::PATCHES),
            ];
            $crashesBefore = $this->crashes($work);
            $result = $this->runner->run($command, $work, $environment, $target['budget']);

            // php-fuzzer exits with 0 after its crashes, and so does a run stopped at the end of its budget: a crash
            // shows as a crash file written during the run.
            if (!$result->successful() || [] !== array_diff_assoc($this->crashes($work), $crashesBefore)) {
                $failures[] = \sprintf('%s crashed: its input is in %s', $name, $work);
            }
        }

        foreach ($failures as $failure) {
            $output->writeln($failure);
        }

        return [] === $failures ? self::SUCCESS : self::FAILURE;
    }

    /**
     * The targets of every package analysed, or those named, each with its file, its corpus and its budget.
     *
     * @param list<string> $names
     *
     * @return array<string, array{file: string, corpus: string, budget: positive-int}>
     */
    private function targets(mixed $budgetOption, array $names): array
    {
        $workspace = $this->workspace();
        $targets = [];
        /** @var array<string, list<string>> $byOwnName the full names of the targets, by the name their package gives them */
        $byOwnName = [];

        foreach ($workspace->analysed() as $package) {
            $budget = $this->budget($budgetOption ?? $package->manifest->get('fuzz', 'budget'));
            $corpus = $package->manifest->get('fuzz', 'corpus') ?? 'tests/Fuzz/corpus';

            if (!\is_string($corpus)) {
                throw new InvalidManifest(\sprintf('fuzz.corpus of %s must be a directory.', $package->name));
            }

            foreach ($package->manifest->map('fuzz', 'targets') as $name => $file) {
                if (!\is_string($name) || !\is_string($file)) {
                    throw new InvalidManifest(\sprintf('fuzz.targets of %s maps a name to the PHP file of the target.', $package->name));
                }

                $fullName = basename($package->name).self::PACKAGE_SEPARATOR.$name;

                if (isset($targets[$fullName])) {
                    throw new InvalidManifest(\sprintf('Two packages declare the fuzz target %s; one of them renames it.', $fullName));
                }

                $targets[$fullName] = ['file' => $package->path($file), 'corpus' => $package->path($corpus.'/'.$name), 'budget' => $budget];
                $byOwnName[$name][] = $fullName;
            }
        }

        if ([] === $names) {
            return $targets;
        }

        $chosen = [];

        foreach ($names as $name) {
            $fullName = isset($targets[$name]) ? $name : $this->fullName($name, $byOwnName[$name] ?? [], $targets);
            $chosen[$fullName] = $targets[$fullName];
        }

        return $chosen;
    }

    /**
     * The target a name without its package designates: the only one a package declares under that name.
     *
     * @param list<string>                                                             $fullNames the targets declared under that name
     * @param array<string, array{file: string, corpus: string, budget: positive-int}> $targets
     */
    private function fullName(string $name, array $fullNames, array $targets): string
    {
        if (1 === \count($fullNames)) {
            return $fullNames[0];
        }

        if ([] !== $fullNames) {
            throw new WorkspaceNotFound(\sprintf('The fuzz target "%s" is declared by several packages: name one of %s.', $name, implode(', ', $fullNames)));
        }

        throw new WorkspaceNotFound(\sprintf('No fuzz target "%s"; the targets are %s.', $name, [] === $targets ? 'none' : implode(', ', array_keys($targets))));
    }

    /**
     * The crash files php-fuzzer left in the working directory of a target, each with the time it was last written: a
     * crash found again rewrites its file under the same name.
     *
     * @return array<string, int|false>
     */
    private function crashes(string $work): array
    {
        // The fuzzer, another process, writes the files: PHP would answer from what it last read of one.
        clearstatcache();
        $crashes = [];

        $files = glob($work.'/crash-*.txt');

        foreach (false === $files ? [] : $files as $file) {
            $crashes[$file] = filemtime($file);
        }

        return $crashes;
    }

    /**
     * Copies each file of the corpus into the working copy, under the same relative path; a seed changed since the last
     * run replaces its copy, and what the fuzzer found before stays.
     */
    private function copySeeds(string $corpus, string $copy): void
    {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($corpus, FilesystemIterator::SKIP_DOTS));

        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            $target = $copy.substr($file->getPathname(), \strlen($corpus));

            if (!is_dir(\dirname($target))) {
                mkdir(\dirname($target), recursive: true);
            }

            copy($file->getPathname(), $target);
        }
    }

    /**
     * @return positive-int
     */
    private function budget(mixed $value): int
    {
        if (null === $value) {
            return self::DEFAULT_BUDGET;
        }

        $budget = self::wholeNumber($value);

        if (null === $budget || $budget < 1) {
            throw new InvalidManifest('The fuzz budget is a number of seconds, one or more.');
        }

        return $budget;
    }
}
