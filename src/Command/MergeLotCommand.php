<?php

declare(strict_types=1);

namespace Phil\DevTools\Command;

use FilesystemIterator;
use Override;
use Phil\DevTools\Exception\MergeLockHeld;
use Phil\DevTools\Files;
use Phil\DevTools\Merge\LockHolder;
use Phil\DevTools\Merge\LockTakeover;
use Phil\DevTools\Merge\MergeFailure;
use Phil\DevTools\Merge\MergeLock;
use Phil\DevTools\Merge\MergeMessage;
use Phil\DevTools\Merge\Worktrees;
use Phil\DevTools\Process\Executables;
use Phil\DevTools\Process\ProcessResult;
use Phil\DevTools\Report\Report;
use Phil\DevTools\Report\Severity;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'merge-lot', description: 'Merges the branch of a lot into main, from its rebase to the removal of its worktree, stopping at the first failure', help: <<<'TXT'
    Runs from the checkout of main of a repository, PHIL_DEV_ROOT or the working directory, and merges the
    branch, checked out in a worktree of its own, step by step:

      1. takes the lock .git/fusion-lot.lock, which holds the PID, the start time, the lot and the branch;
      2. checks that no tracked file is modified, in the checkout of main and in the worktree;
      3. rebases the branch onto main in its worktree, then runs composer install there when a composer.lock
         changed;
      4. runs the gates in the worktree: each script of the gates script of its composer.json but Infection,
         the full PHPStan among them;
      5. merges with git merge --no-ff, the message « Fusion du lot <lot> » and one bullet per commit;
      6. checks the merge commit: its parents are main before the merge and the tip of the branch, its subject
         is the one above;
      7. runs composer install in the checkout of main when the merge changed a composer.lock;
      8. empties the worktree of what installs and the Finder leave behind — vendor/, the vendor/ of each
         vendor-bin/ tool, every .DS_Store — then removes it with git worktree remove, and the branch with
         git branch -d; the temporary directories the tests of the worktree left under /tmp go with it.

    The first step that fails stops the merge, with its exit code: 2 nothing to merge, 3 locked, 4 tracked files
    modified, 5 rebase, 6 composer install, 7 gate, 8 merge, 9 merge commit, 10 cleanup. A failed rebase or
    merge is aborted; nothing is removed, and the lock is released.

    A lock is taken over, with a message, when its process is gone or when it has not moved for 30 minutes; the
    merge touches it at each step. A merge of the same lot that stopped is then run again from the start: its
    unfinished git merge is aborted first. A branch already merged by its merge commit only has its worktree and
    branch removed.

    The lot is the branch without its b/ prefix, unless --lot names it. --processes=<n> runs the tests of the gates
    with that many ParaTest processes, through PHIL_DEV_TEST_PROCESSES, instead of one per core: a merge during the
    day leaves the machine to its user.

        phil-dev merge-lot b/r72-merge-lot

    With --format=json, the step that stopped the merge is an error whose rule is merge-<step> (merge-gates), a lock
    taken over a warning, and the summary gives the lot, the branch, the gates passed and failed with their duration,
    the lock and the merge commit. The output of git, Composer and the gates goes to the error output.
    TXT)]
final class MergeLotCommand extends WorkspaceCommand
{
    private const string LOCK = 'fusion-lot.lock';

    /**
     * The lock files whose change calls for `composer install`.
     */
    private const array LOCK_FILES = ['composer.lock', 'vendor-bin/*/composer.lock'];

    #[Override]
    protected function configure(): void
    {
        $this
            ->addArgument('branch', InputArgument::REQUIRED, 'The branch of the lot, checked out in its worktree')
            ->addOption('main', null, InputOption::VALUE_REQUIRED, 'The branch it is merged into', 'main')
            ->addOption('lot', null, InputOption::VALUE_REQUIRED, 'The lot named in the merge commit; the branch without b/ by default')
            ->addOption('processes', null, InputOption::VALUE_REQUIRED, 'The number of ParaTest processes of the tests of the gates; one per core by default')
            ->addFormatOption();
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $report = $this->report($input, $output);
        $output = $report->text;
        $branch = $input->getArgument('branch');
        $main = $input->getOption('main');
        $lotOption = $input->getOption('lot');
        $lot = \is_string($lotOption) ? $lotOption : MergeMessage::lotOf(\is_string($branch) ? $branch : '');
        $report->summarize('lot', $lot);
        $report->summarize('branch', $branch);
        $report->summarize('gates', []);
        $report->summarize('merge_commit', null);

        if (!\is_string($branch) || !\is_string($main) || !$this->isBranchName($branch) || !$this->isBranchName($main) || 1 !== preg_match('/^[^\x00-\x1f\x7f]+$/D', $lot)) {
            return $this->fail($report, MergeFailure::Usage, 'The branch, the main branch and the lot must be plain names.');
        }

        $processesOption = $input->getOption('processes');
        $processes = null === $processesOption ? null : self::wholeNumber($processesOption);

        if (null !== $processesOption && (null === $processes || $processes < 1)) {
            return $this->fail($report, MergeFailure::Usage, '--processes takes a whole number from 1.');
        }

        $gateEnvironment = null === $processes ? [] : [TestCommand::PROCESSES_VARIABLE => (string) $processes];

        $top = $this->git(['rev-parse', '--show-toplevel'], $this->root());
        $common = $this->git(['rev-parse', '--path-format=absolute', '--git-common-dir'], $this->root());

        if (!$top->successful() || !$common->successful()) {
            return $this->fail($report, MergeFailure::Usage, \sprintf('%s is not in a git repository.', $this->root()));
        }

        $pid = (int) getmypid();
        $lockFile = trim($common->output).'/'.self::LOCK;
        $lock = new MergeLock($lockFile, $this->runner, Executables::fromEnvironment()->find('ps'));
        $holder = new LockHolder($pid, $lot, $branch, date(\DATE_ATOM));

        try {
            $takeover = $lock->acquire($holder, time());
        } catch (MergeLockHeld $mergeLockHeld) {
            $report->summarize('lock', ['file' => $lockFile, 'holder' => is_file($lockFile) ? LockHolder::fromJson(Files::read($lockFile))->toArray() : null, 'taken_over' => null]);

            return $this->fail($report, MergeFailure::Locked, $mergeLockHeld->getMessage());
        }

        $report->summarize('lock', ['file' => $lockFile, 'holder' => $holder->toArray(), 'taken_over' => $takeover instanceof LockTakeover ? $takeover->previous->toArray() : null]);

        try {
            if ($takeover instanceof LockTakeover) {
                $output->writeln($takeover->describe());
                $report->add(Severity::Warning, 'lock-taken-over', $takeover->describe());
                $output->writeln($takeover->previous->lot === $lot
                    ? 'Its merge is run again.'
                    : \sprintf('The merge of lot %s did not finish: run phil-dev merge-lot %s again after this one.', $takeover->previous->lot, $takeover->previous->branch));
            }

            $failure = $this->merge($report, $lock, trim($top->output), $branch, $main, $lot, $takeover, $gateEnvironment);
        } finally {
            $lock->release($pid);
        }

        if (!$failure instanceof MergeFailure) {
            $report->summarize('merge_commit', $this->revision('HEAD', trim($top->output)));
        }

        return $report->close($failure->value ?? self::SUCCESS);
    }

    /**
     * Every step after the lock; null once the lot is merged and its worktree and branch removed.
     *
     * @param array<string, string> $gateEnvironment the variables the gates run with, besides TMPDIR
     */
    private function merge(Report $report, MergeLock $lock, string $top, string $branch, string $main, string $lot, ?LockTakeover $takeover, array $gateEnvironment): ?MergeFailure
    {
        $current = $this->git(['symbolic-ref', '--quiet', '--short', 'HEAD'], $top);

        if (trim($current->output) !== $main) {
            return $this->stop($report, MergeFailure::Usage, \sprintf('%s is not on %s: merge-lot runs from the checkout of %s.', $top, $main, $main));
        }

        $tip = $this->revision('refs/heads/'.$branch, $top);

        if (null === $tip) {
            return $this->stop($report, MergeFailure::Usage, \sprintf('No branch %s.', $branch));
        }

        $failure = $this->unfinishedMerge($report, $top, $tip, $lot, $takeover) ?? $this->clean($report, $top);

        if ($failure instanceof MergeFailure) {
            return $failure;
        }

        $worktree = Worktrees::parse($this->git(['worktree', 'list', '--porcelain', '-z'], $top)->output)[$branch] ?? null;

        if ($this->git(['merge-base', '--is-ancestor', $tip, 'HEAD'], $top)->successful()) {
            return $this->alreadyMerged($report, $lock, $top, $branch, $main, $lot, $tip, $worktree);
        }

        if (null === $worktree || $worktree === $top) {
            return $this->stop($report, MergeFailure::Usage, \sprintf('No worktree of its own has %s checked out.', $branch));
        }

        $failure = $this->clean($report, $worktree) ?? $this->rebase($report, $lock, $worktree, $main) ?? $this->gates($report, $lock, $worktree, $gateEnvironment);

        if ($failure instanceof MergeFailure) {
            return $failure;
        }

        $lock->touch();
        $before = (string) $this->revision('HEAD', $top);
        $tip = (string) $this->revision('refs/heads/'.$branch, $top);
        $subjects = explode("\n", $this->git(['log', '--reverse', '--format=%s', $before.'..'.$tip], $top)->output);
        $report->text->writeln(\sprintf('Merging %s into %s.', $branch, $main));

        if (!$this->runner->run(['git', 'merge', '--no-ff', '--no-edit', '-m', MergeMessage::build($lot, $subjects), $tip], $top)->successful()) {
            $this->runner->run(['git', 'merge', '--abort'], $top);

            return $this->stop($report, MergeFailure::Merge, 'git merge failed; it was aborted.');
        }

        if (!$this->isMergeCommit($top, 'HEAD', $before, $tip, $lot)) {
            return $this->stop($report, MergeFailure::Verify, \sprintf('HEAD of %s is not the merge commit of %s on %s.', $main, $tip, $before));
        }

        return $this->install($report, $lock, $top, $before, 'HEAD') ?? $this->cleanup($report, $lock, $top, $branch, $worktree);
    }

    /**
     * A git merge left unfinished in the checkout of main: aborted when the merge of the same lot stopped and its lock
     * was taken over, else a failure.
     */
    private function unfinishedMerge(Report $report, string $top, string $tip, string $lot, ?LockTakeover $takeover): ?MergeFailure
    {
        $merging = $this->revision('MERGE_HEAD', $top);

        if (null === $merging) {
            return null;
        }

        if (!$takeover instanceof LockTakeover || $takeover->previous->lot !== $lot || $merging !== $tip) {
            return $this->stop($report, MergeFailure::Dirty, \sprintf('A git merge is in progress in %s.', $top));
        }

        $report->text->writeln('Aborting the unfinished merge of the lot.');

        return $this->runner->run(['git', 'merge', '--abort'], $top)->successful() ? null : $this->stop($report, MergeFailure::Dirty, 'git merge --abort failed.');
    }

    private function clean(Report $report, string $directory): ?MergeFailure
    {
        $status = $this->git(['status', '--porcelain', '--untracked-files=no'], $directory);

        if (!$status->successful() || '' !== trim($status->output)) {
            return $this->stop($report, MergeFailure::Dirty, \sprintf('Tracked files are modified in %s.', $directory));
        }

        foreach (['rebase-merge', 'rebase-apply'] as $state) {
            $path = trim($this->git(['rev-parse', '--path-format=absolute', '--git-path', $state], $directory)->output);

            if ('' !== $path && is_dir($path)) {
                return $this->stop($report, MergeFailure::Dirty, \sprintf('A rebase is in progress in %s.', $directory));
            }
        }

        return null;
    }

    private function rebase(Report $report, MergeLock $lock, string $worktree, string $main): ?MergeFailure
    {
        $lock->touch();
        $before = (string) $this->revision('HEAD', $worktree);
        $report->text->writeln(\sprintf('Rebasing onto %s in %s.', $main, $worktree));

        if (!$this->runner->run(['git', 'rebase', $main], $worktree)->successful()) {
            $this->runner->run(['git', 'rebase', '--abort'], $worktree);

            return $this->stop($report, MergeFailure::Rebase, 'The rebase failed; it was aborted.');
        }

        if ($before !== $this->revision('HEAD', $worktree)) {
            $this->removeTestCaches($report, $worktree);
        }

        return $this->install($report, $lock, $worktree, $before, 'HEAD');
    }

    /**
     * The containers and templates the test kernels compiled before the rebase name files the new main may have moved or
     * removed. They lie in the TMPDIR of the gates, or in the directory the test bootstrap of our monorepos derives from
     * the path of the checkout, one per ParaTest process: `/tmp/<name>-<crc32b of the path>`, then `-<number>`.
     */
    private function removeTestCaches(Report $report, string $worktree): void
    {
        if ($this->removeRunDirectories($worktree, [$worktree.'/var/tmp'])) {
            $report->text->writeln('Removed the caches of the test kernels, older than the rebase.');
        }
    }

    /**
     * @param list<string> $others directories removed with them
     *
     * @return bool whether there was one to remove
     */
    private function removeRunDirectories(string $worktree, array $others = []): bool
    {
        $prefix = $this->runDirectory($worktree);
        $numbered = glob($prefix.'-[0-9]*', \GLOB_ONLYDIR);
        $removed = false;

        foreach ([...$others, $prefix, ...(false === $numbered ? [] : $numbered)] as $directory) {
            if (is_dir($directory) && !is_link($directory)) {
                Files::removeDirectory($directory);
                $removed = true;
            }
        }

        return $removed;
    }

    private function runDirectory(string $worktree): string
    {
        return '/tmp/'.basename($worktree).'-'.hash('crc32b', $worktree);
    }

    /**
     * Runs each gate of the worktree's `gates` script but Infection, the full PHPStan among them.
     *
     * @param array<string, string> $environment
     */
    private function gates(Report $report, MergeLock $lock, string $worktree, array $environment): ?MergeFailure
    {
        $gates = $this->gatesOf($worktree);

        if ([] === $gates) {
            return $this->stop($report, MergeFailure::Gates, \sprintf('The composer.json of %s has neither a gates script nor a phpstan script.', $worktree));
        }

        $temporary = $worktree.'/var/tmp';

        if (!is_dir($temporary)) {
            mkdir($temporary, recursive: true);
        }

        $passed = [];

        foreach ($gates as $gate) {
            $lock->touch();
            $report->text->writeln(\sprintf('Gate %s.', $gate));
            $started = hrtime(true);
            $successful = $this->runner->run([...$this->composer(), 'run-script', $gate], $worktree, ['TMPDIR' => $temporary, ...$environment])->successful();
            $passed[] = ['gate' => $gate, 'passed' => $successful, 'duration_seconds' => round((hrtime(true) - $started) / 1e9, 3)];
            $report->summarize('gates', $passed);

            if (!$successful) {
                return $this->stop($report, MergeFailure::Gates, \sprintf('The gate %s failed.', $gate));
            }
        }

        return null;
    }

    /**
     * The scripts the `gates` script runs, Infection left out, then `phpstan` when the gates do not name it.
     *
     * @return list<string>
     */
    private function gatesOf(string $directory): array
    {
        $composer = json_decode(is_file($directory.'/composer.json') ? Files::read($directory.'/composer.json') : '', true);
        $scripts = \is_array($composer) && \is_array($composer['scripts'] ?? null) ? $composer['scripts'] : [];
        $gates = [];

        foreach ((array) ($scripts['gates'] ?? []) as $entry) {
            if (\is_string($entry) && str_starts_with($entry, '@') && !str_starts_with($entry, '@infection')) {
                $gates[] = substr($entry, 1);
            }
        }

        if (!\in_array('phpstan', $gates, true) && \array_key_exists('phpstan', $scripts)) {
            $gates[] = 'phpstan';
        }

        return $gates;
    }

    /**
     * Runs `composer install` in the directory when a lock file changed between the two revisions.
     */
    private function install(Report $report, MergeLock $lock, string $directory, string $from, string $to): ?MergeFailure
    {
        if ($this->git(['diff', '--quiet', $from, $to, '--', ...self::LOCK_FILES], $directory)->successful()) {
            return null;
        }

        $lock->touch();
        $report->text->writeln(\sprintf('composer.lock changed: composer install in %s.', $directory));

        return $this->runner->run([...$this->composer(), 'install', '--no-interaction', '--no-progress'], $directory)->successful()
            ? null
            : $this->stop($report, MergeFailure::Composer, \sprintf('composer install failed in %s.', $directory));
    }

    /**
     * A branch main already holds: its worktree and branch are removed when its merge commit is found.
     */
    private function alreadyMerged(Report $report, MergeLock $lock, string $top, string $branch, string $main, string $lot, string $tip, ?string $worktree): ?MergeFailure
    {
        $log = $this->git(['log', '--merges', '--max-count=500', '--format=%H %P', 'HEAD'], $top)->output;

        foreach (explode("\n", $log) as $line) {
            $fields = explode(' ', trim($line));

            if (3 === \count($fields) && $fields[2] === $tip && $this->isMergeCommit($top, $fields[0], $fields[1], $tip, $lot)) {
                $report->text->writeln(\sprintf('%s is already merged by %s.', $branch, substr($fields[0], 0, 12)));

                return $this->install($report, $lock, $top, $fields[1], $fields[0]) ?? $this->cleanup($report, $lock, $top, $branch, $worktree === $top ? null : $worktree);
            }
        }

        return $this->stop($report, MergeFailure::Usage, \sprintf('%s has no commit that %s lacks, and no merge commit of lot %s.', $branch, $main, $lot));
    }

    private function isMergeCommit(string $top, string $commit, string $first, string $second, string $lot): bool
    {
        $result = $this->git(['log', '-1', '--format=%P%n%s', $commit], $top);
        $lines = explode("\n", $result->output);

        return $result->successful() && $first.' '.$second === $lines[0] && MergeMessage::subject($lot) === ($lines[1] ?? '');
    }

    /**
     * Removes what git worktree remove would trip on, once the merge commit is checked: the installed dependencies,
     * so that the Finder or Spotlight writes no file into a tree git is still deleting, and the `.DS_Store` files the
     * Finder leaves, which git counts as untracked files. A symbolic link is removed, never followed.
     */
    private function emptyForRemoval(string $worktree): void
    {
        $tools = glob($worktree.'/vendor-bin/*/vendor', \GLOB_ONLYDIR);

        foreach ([$worktree.'/vendor', ...(false === $tools ? [] : $tools)] as $directory) {
            if (is_link($directory)) {
                unlink($directory);
            } elseif (is_dir($directory)) {
                Files::removeDirectory($directory);
            }
        }

        $files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($worktree, FilesystemIterator::SKIP_DOTS),
            static fn (SplFileInfo $file): bool => '.git' !== $file->getFilename() && !$file->isLink(),
        ));

        /** @var SplFileInfo $file */
        foreach ($files as $file) {
            if ('.DS_Store' === $file->getFilename()) {
                unlink($file->getPathname());
            }
        }
    }

    private function cleanup(Report $report, MergeLock $lock, string $top, string $branch, ?string $worktree): ?MergeFailure
    {
        $lock->touch();

        if (null !== $worktree) {
            $this->emptyForRemoval($worktree);
        }

        if (null !== $worktree && !$this->runner->run(['git', 'worktree', 'remove', $worktree], $top)->successful()) {
            return $this->stop($report, MergeFailure::Cleanup, \sprintf('git worktree remove %s failed; the branch %s is kept.', $worktree, $branch));
        }

        if (null !== $worktree) {
            $this->removeRunDirectories($worktree);
            $runLock = $this->runDirectory($worktree).'.lock';

            if (is_file($runLock)) {
                unlink($runLock);
            }
        }

        if (!$this->runner->run(['git', 'branch', '-d', $branch], $top)->successful()) {
            return $this->stop($report, MergeFailure::Cleanup, \sprintf('git branch -d %s failed.', $branch));
        }

        $report->text->writeln(\sprintf('Merged %s as %s; %sthe branch removed.', $branch, substr((string) $this->revision('HEAD', $top), 0, 12), null === $worktree ? '' : 'its worktree and '));

        return null;
    }

    /**
     * @param non-empty-list<string> $arguments
     */
    private function git(array $arguments, string $directory): ProcessResult
    {
        return $this->runner->capture(['git', ...$arguments], $directory);
    }

    private function revision(string $reference, string $directory): ?string
    {
        $result = $this->git(['rev-parse', '--verify', '--quiet', $reference.'^{commit}'], $directory);
        $sha = trim($result->output);

        return $result->successful() && 1 === preg_match('/^[0-9a-f]{40,64}$/D', $sha) ? $sha : null;
    }

    private function isBranchName(string $name): bool
    {
        return 1 === preg_match('#^[A-Za-z0-9_][A-Za-z0-9._/-]*$#D', $name) && !str_contains($name, '..') && !str_ends_with($name, '/') && !str_ends_with($name, '.lock');
    }

    private function stop(Report $report, MergeFailure $failure, string $message): MergeFailure
    {
        $report->text->writeln($message);
        $report->text->writeln(\sprintf('Stopped: %s (exit code %d). Nothing was removed.', $failure->describe(), $failure->value));
        $report->add(Severity::Error, 'merge-'.strtolower($failure->name), $message.' Stopped: '.$failure->describe().'.');

        return $failure;
    }

    private function fail(Report $report, MergeFailure $failure, string $message): int
    {
        return $report->close($this->stop($report, $failure, $message)->value);
    }
}
