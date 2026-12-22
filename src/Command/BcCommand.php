<?php

declare(strict_types=1);

namespace Phil\DevTools\Command;

use Override;
use Phil\DevTools\Exception\InvalidManifest;
use Phil\DevTools\Files;
use Phil\DevTools\Report\Report;
use Phil\DevTools\Report\Severity;
use Phil\DevTools\Workspace\Package;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'bc', description: 'Checks the public API against the latest tag for backward-compatibility breaks', help: <<<'TXT'
    Runs roave/backward-compatibility-check, installed in vendor-bin/bc, from the highest version tagged to HEAD: a
    removed class or method, a narrowed parameter, a widened return type. The tags matched are those of the root's
    bc.tags glob, every tag by default. A package without a tag passes: it has no API to keep until its first release.

    The root must be the top level of its git repository, a worktree as well as a clone. A package on its own is
    compared with the highest tag reachable from HEAD.

    In a monorepo, each member is compared with the highest tag of its split repository: its split.repository, else
    the root's bc.repository, where {package} stands for the directory of the member. A scratch repository under
    var/phil-dev/bc/ fetches that tag and commits the member's directory at HEAD on top of it, reading the objects of
    the monorepo, and the checker runs there. --package narrows the members; a member without a split repository is
    left out. The checker checks out and installs two revisions of each package, so it runs as its own script, before
    each release.

    With --format=json, each break the checker reports ([BC] REMOVED: …) is an error whose rule is its kind
    (bc-removed), and a package left out or without a tag a notice.
    TXT)]
final class BcCommand extends WorkspaceCommand
{
    /** The identity of the commit of a member at HEAD, which never leaves its scratch repository. */
    private const array IDENTITY = ['-c', 'user.name=phil-dev', '-c', 'user.email=phil-dev@localhost'];

    #[Override]
    protected function configure(): void
    {
        $this
            ->addArgument('arguments', InputArgument::IS_ARRAY, 'More arguments for the checker, after --')
            ->addOption('package', 'p', InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'In a monorepo: a member to check, by directory or Composer name; all by default')
            ->addFormatOption();
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $report = $this->report($input, $output);
        $output = $report->text;
        $workspace = $this->workspace();
        $root = $workspace->root;
        $pattern = $root->manifest->get('bc', 'tags') ?? '*';

        if (!\is_string($pattern)) {
            throw new InvalidManifest('bc.tags must be a glob of tags, such as v*.');
        }

        $toplevel = $this->runner->capture(['git', 'rev-parse', '--show-toplevel'], $root->dir);

        // A worktree's .git is a file: git itself says where the top level is.
        if (!$toplevel->successful() || realpath(trim($toplevel->output)) !== realpath($root->dir)) {
            $output->writeln('Not the root of a git repository: nothing to compare.');
            $report->add(Severity::Notice, 'bc-no-repository', 'Not the root of a git repository: nothing to compare.');

            return $report->close(self::SUCCESS);
        }

        /** @var list<string> $arguments */
        $arguments = $input->getArgument('arguments');

        if (!$workspace->isMonorepo()) {
            return $report->close($this->checkPackage($report, $pattern, $arguments));
        }

        /** @var list<string> $names */
        $names = $input->getOption('package');
        $status = self::SUCCESS;

        foreach ($workspace->targets($names) as $member) {
            if (self::SUCCESS !== $this->checkMember($report, $member, $pattern, $arguments)) {
                $status = self::FAILURE;
            }
        }

        return $report->close($status);
    }

    /**
     * @param list<string> $arguments
     */
    private function checkPackage(Report $report, string $pattern, array $arguments): int
    {
        $package = $this->workspace()->root->name;
        $root = $this->workspace()->root->dir;
        // The tags reachable from HEAD, the highest version first.
        $tags = $this->runner->capture(['git', 'tag', '--list', $pattern, '--merged', 'HEAD', '--sort=-v:refname'], $root)->output;
        $tag = trim(explode("\n", $tags)[0]);

        if ('' === $tag) {
            $report->text->writeln('No tag yet: no released API to compare with.');
            $report->add(Severity::Notice, 'bc-no-tag', 'No tag yet: no released API to compare with.', $package);

            return self::SUCCESS;
        }

        $report->text->writeln('Comparing with '.$tag.'.');

        return $this->compare($report, $package, [$this->tool('bc', 'roave-backward-compatibility-check'), '--from='.$tag, ...$arguments], $root);
    }

    /**
     * @param list<string> $arguments
     */
    private function checkMember(Report $report, Package $member, string $pattern, array $arguments): int
    {
        $repository = $this->splitRepository($member);

        if (null === $repository) {
            $this->notice($report, $member->name, 'bc-no-repository', 'No split repository (split.repository, or bc.repository at the root): left out.');

            return self::SUCCESS;
        }

        $root = $this->workspace()->root;
        $remote = $this->runner->capture(['git', 'ls-remote', '--tags', '--refs', $repository], $root->dir);

        if (!$remote->successful()) {
            $report->text->writeln(\sprintf('%s: cannot read the tags of %s.', $member->name, $repository));
            $report->add(Severity::Error, 'bc-tags-unreadable', \sprintf('Cannot read the tags of %s.', $repository), $member->name);

            return self::FAILURE;
        }

        $tag = $this->highestTag($remote->output, $pattern);

        if (null === $tag) {
            $this->notice($report, $member->name, 'bc-no-tag', \sprintf('No tag yet in %s: no released API to compare with.', $repository));

            return self::SUCCESS;
        }

        $report->text->writeln(\sprintf('%s: comparing with %s of %s.', $member->name, $tag, $repository));
        $scratch = $root->path('var/phil-dev/bc/'.str_replace('/', '-', $member->name));

        try {
            if (!$this->prepareScratch($member, $repository, $tag, $scratch)) {
                $report->text->writeln(\sprintf('%s: the scratch repository could not be prepared.', $member->name));
                $report->add(Severity::Error, 'bc-scratch', 'The scratch repository could not be prepared.', $member->name);

                return self::FAILURE;
            }

            return $this->compare($report, $member->name, [$this->tool('bc', 'roave-backward-compatibility-check'), '--from='.$tag, ...$arguments], $scratch);
        } finally {
            Files::removeDirectory($scratch);
        }
    }

    /**
     * Runs the checker, its output on the terminal, or in JSON read into one finding per break.
     *
     * @param non-empty-list<string> $command
     */
    private function compare(Report $report, string $package, array $command, string $directory): int
    {
        if (!$report->isJson()) {
            return $this->runner->run($command, $directory)->exitCode;
        }

        $result = $this->runner->capture($command, $directory, withErrors: true);
        $broken = false;

        foreach (explode("\n", $result->output) as $line) {
            if (1 === preg_match('{^\[BC\] ([A-Z]+): (.+)$}D', trim($line), $match)) {
                $report->add(Severity::Error, 'bc-'.strtolower($match[1]), $match[2], $package);
                $broken = true;
            }
        }

        if (!$result->successful() && !$broken) {
            $report->add(Severity::Error, 'bc-failed', \sprintf('The checker failed with exit code %d.', $result->exitCode), $package);
        }

        return $result->exitCode;
    }

    private function notice(Report $report, string $package, string $rule, string $message): void
    {
        $report->text->writeln(\sprintf('%s: %s', $package, lcfirst($message)));
        $report->add(Severity::Notice, $rule, $message, $package);
    }

    /**
     * A repository holding the tag, fetched, and on top of it a commit whose tree is the member's directory at HEAD,
     * read from the objects of the monorepo: HEAD points at that commit.
     */
    private function prepareScratch(Package $member, string $repository, string $tag, string $scratch): bool
    {
        $root = $this->workspace()->root->dir;

        if (is_dir($scratch)) {
            Files::removeDirectory($scratch);
        }

        mkdir($scratch, recursive: true);
        // The objects of a worktree are those of the repository it belongs to.
        $common = $this->runner->capture(['git', 'rev-parse', '--path-format=absolute', '--git-common-dir'], $root);
        $tree = $this->runner->capture(['git', 'rev-parse', 'HEAD:./'.$member->relative], $root);

        if (!$common->successful() || !$tree->successful() || !$this->runner->run(['git', 'init', '--quiet'], $scratch)->successful()) {
            return false;
        }

        file_put_contents($scratch.'/.git/objects/info/alternates', trim($common->output)."/objects\n");

        if (!$this->runner->run(['git', 'fetch', '--quiet', '--no-tags', $repository, 'refs/tags/'.$tag.':refs/tags/'.$tag], $scratch)->successful()) {
            return false;
        }

        $commit = $this->runner->capture(['git', ...self::IDENTITY, 'commit-tree', trim($tree->output), '-p', 'refs/tags/'.$tag.'^{commit}', '-m', $member->name.' at HEAD of the monorepo'], $scratch);

        return $commit->successful() && $this->runner->run(['git', 'update-ref', 'HEAD', trim($commit->output)], $scratch)->successful();
    }

    /**
     * The member's own split.repository, unless it goes under the prefix of another monorepo, else the root's
     * bc.repository with {package} replaced by the member's directory.
     */
    private function splitRepository(Package $member): ?string
    {
        $own = $member->manifest->get('split', 'repository');

        if (\is_string($own) && '' !== $own && null === $member->manifest->get('split', 'prefix')) {
            return $own;
        }

        $template = $this->workspace()->root->manifest->get('bc', 'repository');

        if (null === $template) {
            return null;
        }

        if (!\is_string($template) || !str_contains($template, '{package}')) {
            throw new InvalidManifest('bc.repository must be the URL of the split repositories, with {package} for the directory of a member.');
        }

        return str_replace('{package}', basename($member->relative), $template);
    }

    /**
     * The highest version among the tags `git ls-remote --tags --refs` lists that match the glob: `0.2.0` above
     * `0.2.0-alpha`, `0.10.0` above `0.9.0`.
     */
    private function highestTag(string $listing, string $pattern): ?string
    {
        $highest = null;

        foreach (explode("\n", $listing) as $line) {
            if (1 !== preg_match('{^[0-9a-f]+\trefs/tags/(.+)$}D', $line, $match) || !fnmatch($pattern, $match[1])) {
                continue;
            }

            if (null === $highest || version_compare(ltrim($match[1], 'v'), ltrim($highest, 'v'), '>')) {
                $highest = $match[1];
            }
        }

        return $highest;
    }
}
