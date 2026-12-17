<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Command;

use Phil\DevTools\Command\BcCommand;
use Phil\DevTools\Exception\InvalidManifest;
use Phil\DevTools\Process\ProcessResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(BcCommand::class)]
final class BcCommandTest extends CommandTestCase
{
    private const string TEMPLATE = 'https://example.test/phil/{package}.git';

    public function testOutsideARepository(): void
    {
        $root = $this->package();
        $tester = $this->tester($root, 'bc', [new ProcessResult(128, '')]);

        self::assertSame(0, $tester->execute([]));
        self::assertSame("Not the root of a git repository: nothing to compare.\n", $tester->getDisplay());
        self::assertSame(['git rev-parse --show-toplevel'], $this->runner->commands());
        self::assertTrue($this->runner->runs[0]['capture']);
        self::assertSame($root, $this->runner->runs[0]['directory']);
    }

    public function testInsideARepositoryWhoseTopLevelIsAbove(): void
    {
        $root = $this->package();
        $tester = $this->tester($root, 'bc', [new ProcessResult(0, \dirname($root)."\n")]);

        self::assertSame(0, $tester->execute([]));
        self::assertSame("Not the root of a git repository: nothing to compare.\n", $tester->getDisplay());
        self::assertCount(1, $this->runner->runs);
    }

    public function testNoTagYetInAWorktree(): void
    {
        $root = $this->package();
        // A worktree: .git is a file, and git names the root as the top level.
        $this->put($root.'/.git', "gitdir: /elsewhere/.git/worktrees/topic\n");
        $tester = $this->tester($root, 'bc', [new ProcessResult(0, $root."\n"), new ProcessResult(0, '')]);

        self::assertSame(0, $tester->execute([]));
        self::assertSame("No tag yet: no released API to compare with.\n", $tester->getDisplay());
        self::assertSame(['git rev-parse --show-toplevel', 'git tag --list * --merged HEAD --sort=-v:refname'], $this->runner->commands());
        self::assertTrue($this->runner->runs[1]['capture']);
        self::assertSame($root, $this->runner->runs[1]['directory']);
    }

    public function testTheLatestTagOfThePattern(): void
    {
        $root = $this->package(['bc' => ['tags' => 'v*']]);
        $tester = $this->tester($root, 'bc', [new ProcessResult(0, $root), new ProcessResult(0, " v1.2.0 \nv1.10.0\nv1.1.0\n"), new ProcessResult(1)]);

        self::assertSame(1, $tester->execute(['arguments' => ['--format=markdown', '--install-development-dependencies']]));
        self::assertSame("Comparing with v1.2.0.\n", $tester->getDisplay());
        self::assertSame([
            'git rev-parse --show-toplevel',
            'git tag --list v* --merged HEAD --sort=-v:refname',
            $root.'/vendor-bin/bc/vendor/bin/roave-backward-compatibility-check --from=v1.2.0 --format=markdown --install-development-dependencies',
        ], $this->runner->commands());
        self::assertSame($root, $this->runner->runs[2]['directory']);
    }

    public function testAnInvalidPattern(): void
    {
        $root = $this->package(['bc' => ['tags' => ['v*']]]);

        $this->expectException(InvalidManifest::class);
        $this->expectExceptionMessageIsOrContains('bc.tags must be a glob of tags, such as v*.');

        $this->tester($root, 'bc')->execute([]);
    }

    public function testAMemberWithoutASplitRepositoryIsLeftOut(): void
    {
        $root = $this->monorepo([]);
        $tester = $this->tester($root, 'bc', [new ProcessResult(0, $root)]);

        self::assertSame(0, $tester->execute(['--package' => ['slug']]));
        self::assertSame("phil/slug: no split repository (split.repository, or bc.repository at the root): left out.\n", $tester->getDisplay());
        self::assertSame(['git rev-parse --show-toplevel'], $this->runner->commands());
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidTemplates(): iterable
    {
        yield 'not a string' => [['https://example.test/{package}.git']];
        yield 'without the placeholder' => ['https://example.test/phil/slug.git'];
    }

    #[DataProvider('invalidTemplates')]
    public function testAnInvalidRepositoryTemplate(mixed $template): void
    {
        $root = $this->monorepo(['repository' => $template]);

        $this->expectException(InvalidManifest::class);
        $this->expectExceptionMessageIsOrContains('bc.repository must be the URL of the split repositories, with {package} for the directory of a member.');

        $this->tester($root, 'bc', [new ProcessResult(0, $root)])->execute(['--package' => ['slug']]);
    }

    public function testTheTagsOfTheSplitRepositoryCannotBeRead(): void
    {
        $root = $this->monorepo(['repository' => self::TEMPLATE]);
        $tester = $this->tester($root, 'bc', [new ProcessResult(0, $root), new ProcessResult(128, ''), new ProcessResult(0, '')]);

        self::assertSame(1, $tester->execute([]));
        self::assertSame(
            "phil/slug: cannot read the tags of https://example.test/phil/slug.git.\n"
            ."phil/slug-bundle: no tag yet in https://example.test/phil/slug-bundle.git: no released API to compare with.\n",
            $tester->getDisplay(),
        );
        self::assertSame([
            'git rev-parse --show-toplevel',
            'git ls-remote --tags --refs https://example.test/phil/slug.git',
            'git ls-remote --tags --refs https://example.test/phil/slug-bundle.git',
        ], $this->runner->commands());
        self::assertTrue($this->runner->runs[1]['capture']);
        self::assertSame($root, $this->runner->runs[1]['directory']);
    }

    public function testNoTagOfThePatternYet(): void
    {
        $root = $this->monorepo(['tags' => 'v*', 'repository' => self::TEMPLATE]);
        $tester = $this->tester($root, 'bc', [new ProcessResult(0, $root), new ProcessResult(0, "abc123\trefs/tags/0.1.0\n")]);

        self::assertSame(0, $tester->execute(['--package' => ['phil/slug']]));
        self::assertSame("phil/slug: no tag yet in https://example.test/phil/slug.git: no released API to compare with.\n", $tester->getDisplay());
    }

    public function testAMemberIsComparedWithTheHighestTagOfItsSplitRepository(): void
    {
        $root = $this->monorepo(['repository' => self::TEMPLATE]);
        $scratch = $root.'/var/phil-dev/bc/phil-slug';
        // What a former run left behind is cleared first.
        $this->put($scratch.'/leftover', '');
        $tags = implode("\n", [
            "aaa1\trefs/tags/0.2.0-alpha",
            "aaa2\trefs/tags/0.10.0-alpha",
            "aaa3\trefs/tags/0.9.0",
            'not a tag line',
            "aaa4\trefs/tags/0.10.0",
            "aaa5\trefs/tags/0.3.0",
            '',
        ]);
        $tester = $this->tester($root, 'bc', [
            new ProcessResult(0, $root."\n"),
            new ProcessResult(0, $tags),
            new ProcessResult(0, "/repository/.git\n"),
            new ProcessResult(0, "tree123\n"),
            new ProcessResult(0),
            new ProcessResult(0),
            new ProcessResult(0, "commit456\n"),
            new ProcessResult(0),
            new ProcessResult(3),
        ]);
        $alternates = null;
        $leftover = null;
        $this->runner->onRun = static function (array $command) use ($scratch, &$alternates, &$leftover): void {
            if (['git', 'init', '--quiet'] === $command) {
                $leftover = is_file($scratch.'/leftover');
                mkdir($scratch.'/.git/objects/info', recursive: true);
            }

            if ('git' !== $command[0] && is_file($scratch.'/.git/objects/info/alternates')) {
                $alternates = file_get_contents($scratch.'/.git/objects/info/alternates');
            }
        };

        self::assertSame(1, $tester->execute(['--package' => ['slug'], 'arguments' => ['--format=markdown', '--install-development-dependencies']]));
        self::assertSame("phil/slug: comparing with 0.10.0 of https://example.test/phil/slug.git.\n", $tester->getDisplay());
        self::assertSame([
            'git rev-parse --show-toplevel',
            'git ls-remote --tags --refs https://example.test/phil/slug.git',
            'git rev-parse --path-format=absolute --git-common-dir',
            'git rev-parse HEAD:./packages/slug',
            'git init --quiet',
            'git fetch --quiet --no-tags https://example.test/phil/slug.git refs/tags/0.10.0:refs/tags/0.10.0',
            'git -c user.name=phil-dev -c user.email=phil-dev@localhost commit-tree tree123 -p refs/tags/0.10.0^{commit} -m phil/slug at HEAD of the monorepo',
            'git update-ref HEAD commit456',
            $root.'/vendor-bin/bc/vendor/bin/roave-backward-compatibility-check --from=0.10.0 --format=markdown --install-development-dependencies',
        ], $this->runner->commands());
        self::assertSame([$root, $root, $root, $root, $scratch, $scratch, $scratch, $scratch, $scratch], array_column($this->runner->runs, 'directory'));
        self::assertSame([true, true, true, true, false, false, true, false, false], array_column($this->runner->runs, 'capture'));
        self::assertFalse($leftover);
        self::assertSame("/repository/.git/objects\n", $alternates);
        self::assertDirectoryDoesNotExist($scratch);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function tagListings(): iterable
    {
        // Each version is compared without its v, whichever of the two holds it.
        yield 'v before the highest' => ['v*', "aaa1\trefs/tags/v0.9.0\naaa2\trefs/tags/v0.10.0\naaa3\trefs/tags/v0.9.5\n", 'v0.10.0'];
        // The glob reads the name of the tag, not the line.
        yield 'a glob on the name' => ['0.*', "aaa1\trefs/tags/0.1.0\naaa2\trefs/tags/v9.0.0\n", '0.1.0'];
    }

    #[DataProvider('tagListings')]
    public function testTheHighestTagOfTheGlob(string $pattern, string $listing, string $tag): void
    {
        $root = $this->monorepo(['tags' => $pattern, 'repository' => self::TEMPLATE]);
        $tester = $this->tester($root, 'bc', [new ProcessResult(0, $root), new ProcessResult(0, $listing), new ProcessResult(128)]);

        self::assertSame(1, $tester->execute(['--package' => ['slug']]));
        self::assertStringStartsWith('phil/slug: comparing with '.$tag.' of ', $tester->getDisplay());
    }

    public function testTheOwnSplitRepositoryOfAMemberComesFirst(): void
    {
        $root = $this->monorepo(['repository' => self::TEMPLATE]);
        $this->put($root.'/packages/slug/phil-dev.php', "<?php return ['split' => ['repository' => 'git@example.test:phil/own.git']];");
        $this->put($root.'/packages/slug-bundle/phil-dev.php', "<?php return ['split' => ['repository' => 'git@example.test:phil/public.git', 'prefix' => 'packages/slug-bundle']];");
        $tester = $this->tester($root, 'bc', [new ProcessResult(0, $root), new ProcessResult(0, ''), new ProcessResult(0, '')]);

        self::assertSame(0, $tester->execute([]));
        self::assertSame([
            'git rev-parse --show-toplevel',
            'git ls-remote --tags --refs git@example.test:phil/own.git',
            'git ls-remote --tags --refs https://example.test/phil/slug-bundle.git',
        ], $this->runner->commands());
    }

    /**
     * @return iterable<string, array{list<ProcessResult>, int}>
     */
    public static function preparationFailures(): iterable
    {
        yield 'the common directory' => [[new ProcessResult(128), new ProcessResult(0, 'tree')], 4];
        yield 'the tree of the member' => [[new ProcessResult(0, '/repository/.git'), new ProcessResult(128)], 4];
        yield 'git init' => [[new ProcessResult(0, '/repository/.git'), new ProcessResult(0, 'tree'), new ProcessResult(1)], 5];
        yield 'the fetch of the tag' => [[new ProcessResult(0, '/repository/.git'), new ProcessResult(0, 'tree'), new ProcessResult(0), new ProcessResult(128)], 6];
        yield 'the commit' => [[new ProcessResult(0, '/repository/.git'), new ProcessResult(0, 'tree'), new ProcessResult(0), new ProcessResult(0), new ProcessResult(128)], 7];
        yield 'HEAD' => [[new ProcessResult(0, '/repository/.git'), new ProcessResult(0, 'tree'), new ProcessResult(0), new ProcessResult(0), new ProcessResult(0, 'commit'), new ProcessResult(1)], 8];
    }

    /**
     * @param list<ProcessResult> $results
     */
    #[DataProvider('preparationFailures')]
    public function testTheScratchRepositoryCannotBePrepared(array $results, int $commands): void
    {
        $root = $this->monorepo(['repository' => self::TEMPLATE]);
        $scratch = $root.'/var/phil-dev/bc/phil-slug';
        $tester = $this->tester($root, 'bc', [new ProcessResult(0, $root), new ProcessResult(0, "aaa1\trefs/tags/0.1.0\n"), ...$results]);
        $this->runner->onRun = static function (array $command) use ($scratch): void {
            if (['git', 'init', '--quiet'] === $command) {
                mkdir($scratch.'/.git/objects/info', recursive: true);
            }
        };

        self::assertSame(1, $tester->execute(['--package' => ['slug']]));
        self::assertSame("phil/slug: comparing with 0.1.0 of https://example.test/phil/slug.git.\nphil/slug: the scratch repository could not be prepared.\n", $tester->getDisplay());
        self::assertCount($commands, $this->runner->runs);
        self::assertDirectoryDoesNotExist($scratch);
    }

    public function testTheScratchRepositoryCannotBePreparedAsJson(): void
    {
        $root = $this->monorepo(['repository' => self::TEMPLATE]);
        $tester = $this->tester($root, 'bc', [new ProcessResult(0, $root), new ProcessResult(0, "aaa1\trefs/tags/0.1.0\n"), new ProcessResult(128), new ProcessResult(0, 'tree')]);

        self::assertSame(1, $tester->execute(['--package' => ['slug'], '--format' => 'json']));
        self::assertSame([['package' => 'phil/slug', 'file' => null, 'line' => null, 'rule' => 'bc-scratch', 'severity' => 'error', 'message' => 'The scratch repository could not be prepared.']], self::document($tester->getDisplay())['findings']);
    }

    /**
     * A monorepo of two members, slug and slug-bundle, whose root's phil-dev.php holds the bc section given; git is
     * not run, so no repository is made.
     *
     * @param array<string, mixed> $bc
     */
    private function monorepo(array $bc): string
    {
        $root = $this->package(['packages' => ['packages/*'], ...([] === $bc ? [] : ['bc' => $bc])], ['name' => 'phil/root']);
        $this->package([], ['name' => 'phil/slug', 'autoload' => ['psr-4' => ['Phil\\Slug\\' => 'src/']]], $root.'/packages/slug');
        $this->package([], ['name' => 'phil/slug-bundle', 'autoload' => ['psr-4' => ['Phil\\SlugBundle\\' => 'src/']]], $root.'/packages/slug-bundle');

        return $root;
    }

    public function testTheBreaksAsJson(): void
    {
        $root = $this->package(['bc' => ['tags' => 'v*']]);
        $breaks = "Comparing from v1.2.0 to HEAD\n[BC] REMOVED: Class Phil\\Example\\Card has been deleted\n  [BC] CHANGED: The return type of Phil\\Example\\Dice#roll() changed\n2 backwards-incompatible changes detected\n";
        $tester = $this->tester($root, 'bc', [new ProcessResult(0, $root), new ProcessResult(0, "v1.2.0\n"), new ProcessResult(3, $breaks)]);

        self::assertSame(3, $tester->execute(['--format' => 'json']));
        self::assertTrue($this->runner->runs[2]['withErrors']);
        $document = self::document($tester->getDisplay());
        self::assertSame([
            ['package' => 'phil/example', 'file' => null, 'line' => null, 'rule' => 'bc-removed', 'severity' => 'error', 'message' => 'Class Phil\\Example\\Card has been deleted'],
            ['package' => 'phil/example', 'file' => null, 'line' => null, 'rule' => 'bc-changed', 'severity' => 'error', 'message' => 'The return type of Phil\\Example\\Dice#roll() changed'],
        ], $document['findings']);
        self::assertSame(3, $document['exit_code']);
    }

    public function testAFailureWithoutABreakAsJson(): void
    {
        $root = $this->package();
        $tester = $this->tester($root, 'bc', [new ProcessResult(0, $root), new ProcessResult(0, "1.0.0\n"), new ProcessResult(255, "Fatal\n")]);

        self::assertSame(255, $tester->execute(['--format' => 'json']));
        self::assertSame([['package' => 'phil/example', 'file' => null, 'line' => null, 'rule' => 'bc-failed', 'severity' => 'error', 'message' => 'The checker failed with exit code 255.']], self::document($tester->getDisplay())['findings']);
    }

    public function testNoBreakAsJson(): void
    {
        $root = $this->package();
        $tester = $this->tester($root, 'bc', [new ProcessResult(0, $root), new ProcessResult(0, "1.0.0\n"), new ProcessResult(0, "No backwards-incompatible changes detected\n")]);

        self::assertSame(0, $tester->execute(['--format' => 'json']));
        self::assertSame([], self::document($tester->getDisplay())['findings']);
    }

    public function testTheNoticesAndTheUnreadableTagsAsJson(): void
    {
        $root = $this->monorepo(['repository' => self::TEMPLATE]);
        $tester = $this->tester($root, 'bc', [new ProcessResult(0, $root), new ProcessResult(128, ''), new ProcessResult(0, '')]);

        self::assertSame(1, $tester->execute(['--format' => 'json']));
        self::assertSame([
            ['package' => 'phil/slug', 'file' => null, 'line' => null, 'rule' => 'bc-tags-unreadable', 'severity' => 'error', 'message' => 'Cannot read the tags of https://example.test/phil/slug.git.'],
            ['package' => 'phil/slug-bundle', 'file' => null, 'line' => null, 'rule' => 'bc-no-tag', 'severity' => 'notice', 'message' => 'No tag yet in https://example.test/phil/slug-bundle.git: no released API to compare with.'],
        ], self::document($tester->getDisplay())['findings']);
    }

    public function testOutsideARepositoryAndWithoutATagAsJson(): void
    {
        $root = $this->package();
        $tester = $this->tester($root, 'bc', [new ProcessResult(128, '')]);

        self::assertSame(0, $tester->execute(['--format' => 'json']));
        self::assertSame('bc-no-repository', self::document($tester->getDisplay())['findings'][0]['rule']);

        $tester = $this->tester($root, 'bc', [new ProcessResult(0, $root."\n"), new ProcessResult(0, '')]);

        self::assertSame(0, $tester->execute(['--format' => 'json']));
        self::assertSame(['package' => 'phil/example', 'file' => null, 'line' => null, 'rule' => 'bc-no-tag', 'severity' => 'notice', 'message' => 'No tag yet: no released API to compare with.'], self::document($tester->getDisplay())['findings'][0]);
    }

    public function testAMemberLeftOutAsJson(): void
    {
        $root = $this->monorepo([]);
        $tester = $this->tester($root, 'bc', [new ProcessResult(0, $root)]);

        self::assertSame(0, $tester->execute(['--package' => ['slug'], '--format' => 'json']));
        self::assertSame(['package' => 'phil/slug', 'file' => null, 'line' => null, 'rule' => 'bc-no-repository', 'severity' => 'notice', 'message' => 'No split repository (split.repository, or bc.repository at the root): left out.'], self::document($tester->getDisplay())['findings'][0]);
    }
}
