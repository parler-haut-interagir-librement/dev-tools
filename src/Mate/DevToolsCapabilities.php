<?php

declare(strict_types=1);

namespace Phil\DevTools\Mate;

use Phil\DevTools\Merge\MergeLock;
use Phil\DevTools\Process\Executables;
use Phil\DevTools\Process\LocalProcessRunner;
use Phil\DevTools\Process\ProcessRunner;
use Symfony\AI\Mate\Attribute\MateTool;

/**
 * The tools Symfony AI Mate gives a coding agent from phil/dev-tools: the JSON report of check-packages and check-docs,
 * and the state of the merge lock. Mate loads them through `extra.ai-mate` of composer.json; the project's root is
 * `mate.root_dir`. The reports name files, rules and packages, never the content of a file.
 */
final readonly class DevToolsCapabilities
{
    /** The lock of `phil-dev merge-lot`, in the git directory the worktrees share. */
    private const string LOCK = 'fusion-lot.lock';

    public function __construct(
        private string $rootDir,
        private ProcessRunner $runner = new LocalProcessRunner(),
        private string $philDev = __DIR__.'/../../bin/phil-dev',
    ) {
    }

    /**
     * @param list<string> $packages the packages, by directory or Composer name; all by default
     *
     * @return array<mixed>
     */
    #[MateTool(name: 'phil-dev-check-packages', title: 'Check the packages on their own', description: 'Installs each package of the project on its own and runs its dependency analysis and its tests (phil-dev check-packages --format=json): one finding per failure or warning, with its package and rule, and a summary. Slow: minutes per package.')]
    public function checkPackages(array $packages = []): array
    {
        return $this->report('check-packages', $packages);
    }

    /**
     * @param list<string> $packages the packages, by directory or Composer name; all by default
     *
     * @return array<mixed>
     */
    #[MateTool(name: 'phil-dev-check-docs', title: 'Check the documentation', description: 'Checks the documentation of each package (phil-dev check-docs --format=json): missing files, broken links, tables, the README index, forbidden terms; one finding per problem with its file and line.')]
    public function checkDocs(array $packages = []): array
    {
        return $this->report('check-docs', $packages);
    }

    /**
     * @return array<mixed>
     */
    #[MateTool(name: 'phil-dev-merge-lock', title: 'State of the merge lock', description: 'Whether a phil-dev merge-lot holds the merge lock of the repository: its lot, branch, process and start, how long it has not moved, and whether another merge could take it over.')]
    public function mergeLock(): array
    {
        $common = $this->runner->capture(['git', 'rev-parse', '--path-format=absolute', '--git-common-dir'], $this->rootDir);

        if (!$common->successful()) {
            return ['repository' => false, 'held' => false];
        }

        $path = trim($common->output).'/'.self::LOCK;
        $state = new MergeLock($path, $this->runner, Executables::fromEnvironment()->find('ps'))->inspect(time());

        return ['repository' => true, 'file' => $path, 'held' => null !== $state, ...$state ?? []];
    }

    /**
     * @param list<string> $packages
     *
     * @return array<mixed>
     */
    private function report(string $command, array $packages): array
    {
        $result = $this->runner->capture([\PHP_BINARY, $this->philDev, $command, '--format=json', '--no-interaction', ...$packages], $this->rootDir, ['PHIL_DEV_ROOT' => $this->rootDir]);
        $report = json_decode($result->output, true);

        return \is_array($report) ? $report : ['command' => $command, 'exit_code' => $result->exitCode, 'error' => 'phil-dev wrote no JSON report.'];
    }
}
