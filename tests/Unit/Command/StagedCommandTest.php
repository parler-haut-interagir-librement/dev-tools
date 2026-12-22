<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Command;

use Phil\DevTools\Command\StagedCommand;
use Phil\DevTools\Console\Application;
use Phil\DevTools\Exception\InvalidManifest;
use Phil\DevTools\Process\LocalProcessRunner;
use Phil\DevTools\Process\ProcessResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(StagedCommand::class)]
final class StagedCommandTest extends CommandTestCase
{
    public function testThePhpFilesStagedAreArgumentsOfTheirOwn(): void
    {
        $root = $this->package();
        $tester = $this->tester($root, 'staged', [new ProcessResult(0, "src/A.php\0a b; touch pwned.php\0README.md\0-x.php\0"), new ProcessResult(4)]);

        self::assertSame(4, $tester->execute(['tool' => 'php-cs-fixer']));
        self::assertSame(['git', 'diff', '--cached', '--name-only', '-z', '--diff-filter=ACMR'], $this->runner->runs[0]['command']);
        self::assertSame([$root.'/vendor-bin/php-cs-fixer/vendor/bin/php-cs-fixer', 'check', '--diff', '--path-mode=intersection', '--', 'src/A.php', 'a b; touch pwned.php', '-x.php'], $this->runner->runs[1]['command']);
        self::assertFalse($this->runner->runs[1]['capture']);
        self::assertSame($root, $this->runner->runs[1]['directory']);
    }

    /**
     * @return iterable<string, array{list<string>, string}>
     */
    public static function phpCsFixerConfigurations(): iterable
    {
        yield 'the local one first' => [['.php-cs-fixer.php', '.php-cs-fixer.dist.php'], '.php-cs-fixer.php'];
        yield 'the distributed one' => [['.php-cs-fixer.dist.php'], '.php-cs-fixer.dist.php'];
    }

    /**
     * PHP-CS-Fixer refuses several paths without its configuration.
     *
     * @param list<string> $files
     */
    #[DataProvider('phpCsFixerConfigurations')]
    public function testTheConfigurationOfPhpCsFixer(array $files, string $expected): void
    {
        $root = $this->package();

        foreach ($files as $file) {
            $this->put($root.'/'.$file, '<?php');
        }

        $this->tester($root, 'staged', [new ProcessResult(0, "src/A.php\0src/B.php\0")])->execute(['tool' => 'php-cs-fixer']);

        self::assertSame(['--path-mode=intersection', '--config='.$root.'/'.$expected, '--', 'src/A.php', 'src/B.php'], \array_slice($this->runner->runs[1]['command'], 3));
    }

    public function testTheTemplatesForTwigCsFixer(): void
    {
        $root = $this->package();
        $tester = $this->tester($root, 'staged', [new ProcessResult(0, "src/A.php\0templates/a.html.twig\0templates/notatwig\0")]);

        self::assertSame(0, $tester->execute(['tool' => 'twig-cs-fixer']));
        self::assertSame([$root.'/vendor-bin/twig/vendor/bin/twig-cs-fixer', 'lint', '--no-cache', '--', 'templates/a.html.twig'], $this->runner->runs[1]['command']);
    }

    public function testOnlyUnderTheDirectoriesGiven(): void
    {
        $root = $this->package();
        $tester = $this->tester($root, 'staged', [new ProcessResult(0, "rector.php\0packages/a/src/A.php\0packagesX/B.php\0lib/C.php\0")]);

        $tester->execute(['tool' => 'php-cs-fixer', '--in-dir' => ['packages', 'lib/']]);

        self::assertSame(['--', 'packages/a/src/A.php', 'lib/C.php'], \array_slice($this->runner->runs[1]['command'], 4));
    }

    public function testNothingStagedOfTheType(): void
    {
        $root = $this->package();
        $tester = $this->tester($root, 'staged', [new ProcessResult(0, "README.md\0")]);

        self::assertSame(0, $tester->execute(['tool' => 'phpstan']));
        self::assertSame("No staged .php file: nothing to check.\n", $tester->getDisplay());
        self::assertCount(1, $this->runner->runs);
    }

    public function testAnUnknownTool(): void
    {
        $tester = $this->tester($this->package(), 'staged');

        self::assertSame(Command::INVALID, $tester->execute(['tool' => 'rector']));
        self::assertStringContainsString('Unknown tool rector', $tester->getDisplay());
        self::assertSame([], $this->runner->runs);
    }

    public function testPhpStanIsCapturedWithItsErrors(): void
    {
        $root = $this->package();
        $tester = $this->tester($root, 'staged', [new ProcessResult(0, "src/A.php\0src/B.php\0"), new ProcessResult(1, " [ERROR] Found 1 error\n")]);

        self::assertSame(1, $tester->execute(['tool' => 'phpstan']));
        self::assertSame([$root.'/vendor-bin/phpstan/vendor/bin/phpstan', 'analyse', '--no-progress', '--memory-limit=1G', '--configuration='.$root.'/var/phil-dev/phpstan-staged.neon', '--no-ansi', '--', 'src/A.php', 'src/B.php'], $this->runner->runs[1]['command']);
        self::assertTrue($this->runner->runs[1]['capture']);
        self::assertTrue($this->runner->runs[1]['withErrors']);
        self::assertSame(" [ERROR] Found 1 error\n", $tester->getDisplay());
    }

    public function testPhpStanInColoursOnADecoratedOutput(): void
    {
        $tester = $this->tester($this->package(), 'staged', [new ProcessResult(0, "src/A.php\0")]);

        self::assertSame(0, $tester->execute(['tool' => 'phpstan'], ['decorated' => true]));
        self::assertSame(['--ansi', '--', 'src/A.php'], \array_slice($this->runner->runs[1]['command'], 5));
    }

    /**
     * @return iterable<string, array{list<string>, string}>
     */
    public static function phpStanConfigurations(): iterable
    {
        yield 'the local one first' => [['phpstan.neon', 'phpstan.neon.dist', 'phpstan.dist.neon'], 'phpstan.neon'];
        yield 'then the distributed one' => [['phpstan.neon.dist', 'phpstan.dist.neon'], 'phpstan.neon.dist'];
        yield 'then its other name' => [['phpstan.dist.neon'], 'phpstan.dist.neon'];
    }

    /**
     * Decision of round 110: on the staged files alone, an exception may match nothing — the type coverage, computed on
     * the files analysed, falls under its bar or does not — without being unneeded. The root's configuration is read
     * with the unmatched exceptions unreported; the full analysis reports them.
     *
     * @param list<string> $files
     */
    #[DataProvider('phpStanConfigurations')]
    public function testPhpStanReadsTheRootConfigurationWithoutReportingUnmatchedExceptions(array $files, string $expected): void
    {
        $root = $this->package();

        foreach ($files as $file) {
            $this->put($root.'/'.$file, "parameters:\n    level: max\n");
        }

        $this->tester($root, 'staged', [new ProcessResult(0, "src/A.php\0")])->execute(['tool' => 'phpstan']);

        self::assertSame('--configuration='.$root.'/var/phil-dev/phpstan-staged.neon', $this->runner->runs[1]['command'][4]);
        self::assertSame("# Generated by phil-dev staged for the pre-commit hook. Do not edit.\nincludes:\n    - \"".$root.'/'.$expected."\"\n\nparameters:\n    reportUnmatchedIgnoredErrors: false\n", file_get_contents($root.'/var/phil-dev/phpstan-staged.neon'));
    }

    public function testPhpStanWithoutARootConfiguration(): void
    {
        $root = $this->package();
        $this->tester($root, 'staged', [new ProcessResult(0, "src/A.php\0")])->execute(['tool' => 'phpstan']);

        self::assertSame("# Generated by phil-dev staged for the pre-commit hook. Do not edit.\nparameters:\n    reportUnmatchedIgnoredErrors: false\n", file_get_contents($root.'/var/phil-dev/phpstan-staged.neon'));
    }

    public function testPhpStanPassesWhenItExcludesEveryStagedFile(): void
    {
        $tester = $this->tester($this->package(), 'staged', [new ProcessResult(0, "tests/Fixtures/A.php\0"), new ProcessResult(1, "Note: Using configuration file phpstan.neon.\n\n [ERROR] No files found to analyse.\n")]);

        self::assertSame(0, $tester->execute(['tool' => 'phpstan']));
        self::assertSame("PHPStan excludes every staged PHP file: nothing to analyse.\n", $tester->getDisplay());
    }

    /**
     * Question 9 of round 103: a staged phil-dev.php names a rule of Rector by its class, which PHPStan, without the
     * vendor-bin of Rector, reported as not found. The configuration files of the root and of the members are left
     * out, as the full analysis leaves them out; a file of the same name elsewhere is analysed.
     */
    public function testPhpStanLeavesOutTheConfigurationFilesOfThePackages(): void
    {
        $root = $this->package();
        $this->package(composer: ['name' => 'phil/slug'], root: $root.'/packages/slug');
        $staged = "phil-dev.php\0rector.php\0src/A.php\0packages/slug/phil-dev.php\0packages/slug/arkitect.php\0packages/slug/src/phil-dev.php\0packages/slug/composer-dependency-analyser.php\0.php-cs-fixer.dist.php\0";

        foreach (['rector.php', '.php-cs-fixer.dist.php', 'packages/slug/arkitect.php', 'packages/slug/composer-dependency-analyser.php', 'packages/slug/src/phil-dev.php'] as $file) {
            $this->put($root.'/'.$file, '<?php return [];');
        }

        $tester = $this->tester($root, 'staged', [new ProcessResult(0, $staged)]);

        self::assertSame(0, $tester->execute(['tool' => 'phpstan']));
        self::assertSame(['--', 'src/A.php', 'packages/slug/src/phil-dev.php'], \array_slice($this->runner->runs[1]['command'], 6));
    }

    public function testPhpStanDoesNotRunOnConfigurationFilesAlone(): void
    {
        $root = $this->package();
        $this->put($root.'/rector.php', '<?php return [];');
        $tester = $this->tester($root, 'staged', [new ProcessResult(0, "phil-dev.php\0rector.php\0")]);

        self::assertSame(0, $tester->execute(['tool' => 'phpstan']));
        self::assertSame("PHPStan excludes every staged PHP file: nothing to analyse.\n", $tester->getDisplay());
        self::assertCount(1, $this->runner->runs);
    }

    public function testPhpCsFixerKeepsTheConfigurationFiles(): void
    {
        $root = $this->package();
        $this->tester($root, 'staged', [new ProcessResult(0, "phil-dev.php\0")])->execute(['tool' => 'php-cs-fixer']);

        self::assertSame(['--', 'phil-dev.php'], \array_slice($this->runner->runs[1]['command'], 4));
    }

    public function testThatMessageOnASuccessIsNoSpecialCase(): void
    {
        $tester = $this->tester($this->package(), 'staged', [new ProcessResult(0, "src/A.php\0"), new ProcessResult(0, "No files found to analyse.\n")]);

        self::assertSame(0, $tester->execute(['tool' => 'phpstan']));
        self::assertStringNotContainsString('PHPStan excludes', $tester->getDisplay());
    }

    /**
     * End to end, through git and without a shell: a staged file whose name holds spaces, a semicolon and a
     * command reaches the tool as one argument, and the command it names never runs.
     */
    public function testATrappedFileNameStaysOnePath(): void
    {
        $root = $this->package();
        $this->put($root.'/vendor-bin/php-cs-fixer/vendor/bin/php-cs-fixer', "#!/bin/sh\nfor a in \"\$@\"; do printf '%s\\n' \"\$a\"; done > arguments.txt\n");
        chmod($root.'/vendor-bin/php-cs-fixer/vendor/bin/php-cs-fixer', 0o755);
        $trap = 'a b; touch pwned; $(touch pwned2) `touch pwned3`.php';
        $this->put($root.'/'.$trap, '<?php');
        new LocalProcessRunner()->capture(['git', 'init', '--quiet'], $root);
        new LocalProcessRunner()->capture(['git', 'add', '--', $trap], $root);

        $tester = new CommandTester(new Application($root, new LocalProcessRunner())->find('staged'));

        self::assertSame(0, $tester->execute(['tool' => 'php-cs-fixer']));
        self::assertSame("check\n--diff\n--path-mode=intersection\n--\n".$trap."\n", file_get_contents($root.'/arguments.txt'));
        self::assertFileDoesNotExist($root.'/pwned');
        self::assertFileDoesNotExist($root.'/pwned2');
        self::assertFileDoesNotExist($root.'/pwned3');
    }

    public function testHygieneReadsThePatchOfTheIndex(): void
    {
        $root = $this->package();
        $patch = "diff --git a/src/A.php b/src/A.php\n--- a/src/A.php\n+++ b/src/A.php\n@@ -4,0 +5 @@\n+".str_repeat('<', 7)." <b>HEAD</b>\n";
        $tester = $this->tester($root, 'staged', [new ProcessResult(0, "src/A.php\0.env.local\0"), new ProcessResult(0, $patch), new ProcessResult(0, ".env.local\0")]);

        self::assertSame(Command::FAILURE, $tester->execute(['tool' => 'hygiene', '--in-dir' => ['lib']]));
        self::assertSame([
            'git diff --cached --name-only -z --diff-filter=ACMR',
            'git diff --cached --no-color --no-ext-diff --no-textconv --unified=0 --diff-filter=ACMR',
            'git diff --cached --name-only -z --diff-filter=A',
        ], $this->runner->commands());
        self::assertSame([$root, $root, $root], array_column($this->runner->runs, 'directory'));
        self::assertSame(
            "src/A.php:5: a conflict marker.\n.env.local: a file of secrets, refused outside tests/.\n"
            ."Take these out of the commit: a key that reached a commit is to be revoked, not only removed.\n",
            $tester->getDisplay(),
        );
    }

    public function testHygieneWithNothingStaged(): void
    {
        $tester = $this->tester($this->package(), 'staged', [new ProcessResult(0, '')]);

        self::assertSame(Command::SUCCESS, $tester->execute(['tool' => 'hygiene']));
        self::assertSame("Nothing staged: nothing to check.\n", $tester->getDisplay());
        self::assertCount(1, $this->runner->runs);
    }

    public function testHygieneOnCleanFiles(): void
    {
        $tester = $this->tester($this->package(), 'staged', [new ProcessResult(0, "src/A.php\0README.md\0"), new ProcessResult(0, "diff --git a/src/A.php b/src/A.php\n@@ -1 +1 @@\n+<?php\n")]);

        self::assertSame(Command::SUCCESS, $tester->execute(['tool' => 'hygiene']));
        self::assertSame("2 staged files: no conflict marker, file of secrets or key.\n", $tester->getDisplay());
    }

    public function testHygieneRefusesAFileOverTheSizeOfTheManifest(): void
    {
        $root = $this->package(['hygiene' => ['maxFileSize' => '1K']]);
        $git = static fn (string ...$arguments): ProcessResult => new LocalProcessRunner()->capture(['git', ...array_values($arguments)], $root);
        $git('init', '--quiet');
        $this->put($root.'/at.txt', str_repeat('a', 1024));
        $this->put($root.'/over [1].txt', str_repeat('a', 1025));
        $git('add', '--all');
        // The index counts, not the working tree.
        $this->put($root.'/at.txt', str_repeat('a', 2000));
        $tester = new CommandTester(new Application($root)->find('staged'));

        self::assertSame(Command::FAILURE, $tester->execute(['tool' => 'hygiene']));
        self::assertStringStartsWith("over [1].txt: 1025 bytes, over the 1K of hygiene.maxFileSize.\nTake these out", $tester->getDisplay());
    }

    public function testHygieneListsTheSizesInBatches(): void
    {
        $files = array_map(static fn (int $number): string => $number.'.txt', range(1, 501));
        $tester = $this->tester($this->package(['hygiene' => ['maxFileSize' => '10']]), 'staged', [new ProcessResult(0, implode("\0", $files)."\0"), new ProcessResult(0), new ProcessResult(0), new ProcessResult(0, "11 1.txt\0"), new ProcessResult(0, "12 501.txt\0")]);

        self::assertSame(Command::FAILURE, $tester->execute(['tool' => 'hygiene']));
        self::assertStringStartsWith("1.txt: 11 bytes, over the 10 of hygiene.maxFileSize.\n501.txt: 12 bytes, over the 10 of hygiene.maxFileSize.\n", $tester->getDisplay());
        self::assertStringEndsWith(' 499.txt 500.txt', $this->runner->commands()[3]);
        self::assertSame('git --literal-pathspecs ls-files -z --format=%(objectsize) %(path) -- 501.txt', $this->runner->commands()[4]);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function badSizes(): iterable
    {
        yield 'a number' => [1024];
        yield 'zero' => ['0'];
        yield 'another unit' => ['1T'];
        yield 'something before' => ['x1K'];
        yield 'a line feed' => ["1K\n"];
    }

    #[DataProvider('badSizes')]
    public function testABadMaximumSize(mixed $size): void
    {
        $tester = $this->tester($this->package(['hygiene' => ['maxFileSize' => $size]]), 'staged', [new ProcessResult(0, "a.txt\0")]);

        $this->expectException(InvalidManifest::class);
        $this->expectExceptionMessageIsOrContains('hygiene.maxFileSize is a size such as 500K, 2M or 1G.');
        $tester->execute(['tool' => 'hygiene']);
    }

    public function testAGitThatListsNoSizeStopsTheHygiene(): void
    {
        $tester = $this->tester($this->package(['hygiene' => ['maxFileSize' => '1K']]), 'staged', [new ProcessResult(0, "a.txt\0"), new ProcessResult(0), new ProcessResult(0), new ProcessResult(129)]);

        $this->expectException(InvalidManifest::class);
        $this->expectExceptionMessageIsOrContains('hygiene.maxFileSize needs git 2.38 or later');
        $tester->execute(['tool' => 'hygiene']);
    }

    /**
     * End to end, through git: each finding is the right file's, whatever the names, the renames and the binaries
     * staged beside it, and the secret itself is never printed.
     */
    public function testHygieneThroughGit(): void
    {
        $root = $this->package();
        $git = static fn (string ...$arguments): string => new LocalProcessRunner()->capture(['git', '-c', 'user.name=Test', '-c', 'user.email=test@example.com', '-c', 'commit.gpgsign=false', ...array_values($arguments)], $root)->output;
        $key = 'AKIAIOSFODNN7EXAMPLE';
        $git('init', '--quiet');
        $this->put($root.'/moved.txt', implode("\n", range(1, 20))."\n");
        $this->put($root.'/.env', "APP_ENV=dev\n");
        $git('add', '--all');
        $git('commit', '--quiet', '--no-verify', '-m', 'Départ');
        $git('mv', 'moved.txt', 'renamed.txt');
        $this->put($root.'/renamed.txt', implode("\n", range(1, 20))."\nKEY=".$key."\n");
        $this->put($root.'/.env', "APP_ENV=dev\nAPP_SECRET=changeme\n");
        $this->put($root.'/a b; c.md', "# Title\n\n".str_repeat('>', 7)." theirs\n");
        $this->put($root.'/image.bin', "\0\1\2".$key);
        $this->put($root.'/config/jwt/private.pem', 'x');
        $this->put($root.'/tests/Fixtures/sp.key', '-----BEGIN '."PRIVATE KEY-----\n");
        $git('add', '--all');

        $tester = new CommandTester(new Application($root, new LocalProcessRunner())->find('staged'));

        self::assertSame(Command::FAILURE, $tester->execute(['tool' => 'hygiene']));
        self::assertSame(
            "a b; c.md:3: a conflict marker.\nconfig/jwt/private.pem: a file of secrets, refused outside tests/.\nrenamed.txt:21: an AWS access key.\n"
            ."Take these out of the commit: a key that reached a commit is to be revoked, not only removed.\n",
            $tester->getDisplay(),
        );
        self::assertStringNotContainsString($key, $tester->getDisplay());
    }
}
