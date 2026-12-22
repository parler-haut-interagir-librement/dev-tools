<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Command;

use Phil\DevTools\Command\InfectionCommand;
use Phil\DevTools\Exception\InvalidGitRef;
use Phil\DevTools\Process\ProcessResult;
use Phil\DevTools\Workspace\Workspace;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(InfectionCommand::class)]
final class InfectionCommandTest extends CommandTestCase
{
    /**
     * The variables the command reads, as the shell that runs the suite set them: each test starts without them, so
     * that a base ref or a narrowing exported for a batch never changes what the tests expect, and gets them back.
     *
     * @var array<string, string|false>
     */
    private array $environment = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([InfectionCommand::BASE_VARIABLE, Workspace::PACKAGES_VARIABLE] as $name) {
            $this->environment[$name] = getenv($name);
            putenv($name);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->environment as $name => $value) {
            putenv(false === $value ? $name : $name.'='.$value);
        }
        parent::tearDown();
    }

    public function testTheWholeCode(): void
    {
        $root = $this->fixture('monorepo');
        $tester = $this->tester($root, 'infection', [new ProcessResult(3)]);

        self::assertSame(3, $tester->execute(['arguments' => ['--filter=X']]));
        self::assertSame([\PHP_BINARY.' -d memory_limit=4G '.$root.'/vendor-bin/infection/vendor/bin/infection --configuration='.$root.'/var/phil-dev/infection.json --no-progress --show-mutations=0 --threads=max --filter=X'], $this->runner->commands());
        self::assertSame($root, $this->runner->runs[0]['directory']);
        self::assertSame(['TMPDIR' => realpath($root).'/var/tmp', 'XDEBUG_MODE' => 'coverage'], $this->runner->runs[0]['environment']);
        self::assertStringContainsString('"minCoveredMsi": 100', (string) file_get_contents($root.'/var/phil-dev/infection.json'));
    }

    public function testFromTheDirectoryOfAMemberItRunsFromTheMonorepoOnThatMemberAlone(): void
    {
        $root = (string) realpath($this->fixture('monorepo'));
        $tester = $this->tester($root.'/packages/slug', 'infection', [new ProcessResult(0)]);

        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('Running from the monorepo at '.$root.', on ', $tester->getDisplay());
        self::assertSame([\PHP_BINARY.' -d memory_limit=4G '.$root.'/vendor-bin/infection/vendor/bin/infection --configuration='.$root.'/var/phil-dev/infection.json --no-progress --show-mutations=0 --threads=max'], $this->runner->commands());
        self::assertSame($root, $this->runner->runs[0]['directory']);
        $config = (string) file_get_contents($root.'/var/phil-dev/infection.json');
        self::assertStringContainsString($root.'/packages/slug/src', $config);
        self::assertStringNotContainsString($root.'/packages/slug-bundle/src', $config);
        self::assertFileDoesNotExist($root.'/packages/slug/var/phil-dev/infection.json');
    }

    public function testAMemberWithItsOwnInfectionStaysWhereItIs(): void
    {
        $root = (string) realpath($this->fixture('monorepo'));
        $this->put($root.'/packages/slug/vendor-bin/infection/vendor/bin/infection', '');
        $tester = $this->tester($root.'/packages/slug', 'infection', [new ProcessResult(0)]);

        self::assertSame(0, $tester->execute([]));
        self::assertSame($root.'/packages/slug', $this->runner->runs[0]['directory']);
    }

    public function testAPackageOutsideAnyMonorepoStaysWhereItIs(): void
    {
        $root = $this->package();
        $tester = $this->tester($root, 'infection', [new ProcessResult(0)]);

        self::assertSame(0, $tester->execute([]));
        self::assertStringNotContainsString('Running from the monorepo', $tester->getDisplay());
        self::assertSame($root, $this->runner->runs[0]['directory']);
    }

    public function testAPackageOfDataHasNothingToMutate(): void
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', '{"name": "phil/data"}');
        $tester = $this->tester($root, 'infection');

        self::assertSame(0, $tester->execute([]));
        self::assertSame("No source directory to mutate: nothing to mutate.\n", $tester->getDisplay());
        self::assertSame([], $this->runner->runs);
        self::assertFileDoesNotExist($root.'/var/phil-dev/infection.json');
    }

    public function testAFailedRunPrintsTheLogOfItsMutantsAsItIs(): void
    {
        $root = $this->package();
        $log = $root.'/var/infection/infection.log';
        $this->put($log, 'An earlier run');
        $tester = $this->tester($root, 'infection', [new ProcessResult(1)]);
        $this->runner->onRun = function () use ($log): void {
            self::assertFileDoesNotExist($log);
            $this->put($log, "Escaped mutants:\n\n-  \$o->writeln('« é »<error>x</error>' . \$a);\n+  \$o->writeln('« é »<error>x</error>');\n\n");
        };

        self::assertSame(1, $tester->execute([]));
        self::assertSame("\nThe mutants Infection logged in var/infection/infection.log:\n\nEscaped mutants:\n\n-  \$o->writeln('« é »<error>x</error>' . \$a);\n+  \$o->writeln('« é »<error>x</error>');\n", $tester->getDisplay());
    }

    public function testAPassingRunPrintsNoLog(): void
    {
        $root = $this->package();
        $log = $root.'/var/infection/infection.log';
        $tester = $this->tester($root, 'infection', [new ProcessResult(0)]);
        $this->runner->onRun = function () use ($log): void {
            $this->put($log, "Not Covered mutants:\n");
        };

        self::assertSame(0, $tester->execute([]));
        self::assertSame('', $tester->getDisplay());
    }

    public function testAFailureBeforeAnyLogPrintsNothingMore(): void
    {
        $root = $this->package();
        $tester = $this->tester($root, 'infection', [new ProcessResult(2)]);

        self::assertSame(2, $tester->execute([]));
        self::assertSame('', $tester->getDisplay());
    }

    public function testAnEmptyLogIsNotPrinted(): void
    {
        $root = $this->package();
        $tester = $this->tester($root, 'infection', [new ProcessResult(1)]);
        $this->runner->onRun = function () use ($root): void {
            $this->put($root.'/var/infection/infection.log', "\n\n");
        };

        self::assertSame(1, $tester->execute([]));
        self::assertSame('', $tester->getDisplay());
    }

    public function testTheTimeoutOfAPackage(): void
    {
        $root = $this->fixture('monorepo');
        $this->put($root.'/packages/slug/phil-dev.php', "<?php return ['infection' => ['timeout' => 60]];");
        $tester = $this->tester($root, 'infection', [new ProcessResult(0)]);

        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('"timeout": 60,', (string) file_get_contents($root.'/var/phil-dev/infection.json'));
    }

    public function testThePhpUnitConfigurationWithoutTheSkippedPlannedPackages(): void
    {
        $root = $this->fixture('monorepo');
        $this->put($root.'/phpunit.dist.xml', '<phpunit/>');
        $this->put($root.'/packages/slug/phil-dev.php', "<?php return ['status' => 'planned'];");
        $tester = $this->tester($root, 'infection');

        $this->withEnvironment('PHIL_DEV_SKIP_PLANNED', null, static fn (): int => $tester->execute(['--skip-planned' => true]));

        self::assertStringContainsString('"configDir": "'.$root.'/var/phil-dev/phpunit"', (string) file_get_contents($root.'/var/phil-dev/infection.json'));
        self::assertStringNotContainsString($root.'/packages/slug/src', (string) file_get_contents($root.'/var/phil-dev/infection.json'));
        self::assertFileExists($root.'/var/phil-dev/phpunit/phpunit.xml');
    }

    public function testTheRootPhpUnitConfigurationWhenNothingIsSkipped(): void
    {
        $root = $this->fixture('monorepo');
        $this->put($root.'/phpunit.dist.xml', '<phpunit/>');
        $tester = $this->tester($root, 'infection');

        $this->withEnvironment('PHIL_DEV_SKIP_PLANNED', null, static fn (): int => $tester->execute([]));

        self::assertStringContainsString('"configDir": "'.$root.'"', (string) file_get_contents($root.'/var/phil-dev/infection.json'));
        self::assertFileDoesNotExist($root.'/var/phil-dev/phpunit/phpunit.xml');
    }

    public function testThePhpUnitConfigurationWithTheGlobsListedDirectoryByDirectory(): void
    {
        $root = $this->fixture('monorepo');
        $this->put($root.'/phpunit.dist.xml', '<phpunit><source><include><directory>packages/*/src</directory></include></source></phpunit>');
        $tester = $this->tester($root, 'infection');

        $this->withEnvironment('PHIL_DEV_SKIP_PLANNED', null, static fn (): int => $tester->execute([]));

        self::assertStringContainsString('"configDir": "'.$root.'/var/phil-dev/phpunit"', (string) file_get_contents($root.'/var/phil-dev/infection.json'));
        self::assertStringContainsString('<include><directory>'.$root.'/packages/slug-bundle/src</directory><directory>'.$root.'/packages/slug/src</directory><directory>'.$root.'/packages/tilttek-dice/src</directory></include></source>', (string) file_get_contents($root.'/var/phil-dev/phpunit/phpunit.xml'));
    }

    public function testTheFilesChangedSinceAGivenRef(): void
    {
        $root = $this->fixture('monorepo');
        $directories = $root.'/src '.$root.'/packages/slug/src '.$root.'/packages/slug-bundle/src '.$root.'/packages/tilttek-dice/src';
        $tester = $this->tester($root, 'infection', [
            new ProcessResult(0, "abc123\n"),
            new ProcessResult(0, "src/A.php\npackages/slug/src/C.php\npackages/slug/README.md\n"),
            new ProcessResult(0, "packages/slug/src/B.php\nsrc/A.php\n"),
            new ProcessResult(0),
        ]);

        self::assertSame(0, $tester->execute(['--changed' => 'release/1.0']));
        self::assertSame("Mutating the 3 source files changed since release/1.0.\nWith the tests of phil/example-monorepo, phil/slug.\n", $tester->getDisplay());
        self::assertSame([
            'git merge-base release/1.0 HEAD',
            'git diff --name-only --diff-filter=AMR abc123 -- '.$directories,
            'git ls-files --others --exclude-standard -- '.$directories,
            \PHP_BINARY.' -d memory_limit=4G '.$root.'/vendor-bin/infection/vendor/bin/infection --configuration='.$root.'/var/phil-dev/infection.json --no-progress --show-mutations=0 --threads=max --ignore-msi-with-no-mutations -- '.$root.'/packages/slug/src/B.php '.$root.'/packages/slug/src/C.php '.$root.'/src/A.php',
        ], $this->runner->commands());
        self::assertSame([true, true, true, false], array_column($this->runner->runs, 'capture'));
        self::assertSame([$root, $root, $root, $root], array_column($this->runner->runs, 'directory'));
    }

    /**
     * @return iterable<string, array{list<string>, non-empty-string}>
     */
    public static function narrowingPaths(): iterable
    {
        yield 'a member, the options kept' => [['--mutators=Plus', 'packages/slug'], ' --ignore-msi-with-no-mutations --mutators=Plus -- {root}/packages/slug/src/B.php'];
        yield 'an absolute source directory' => [['{root}/packages/slug/src'], ' --ignore-msi-with-no-mutations -- {root}/packages/slug/src/B.php'];
        yield 'two paths' => [['src', 'packages/slug/src'], ' --ignore-msi-with-no-mutations -- {root}/packages/slug/src/B.php {root}/src/A.php'];
        yield 'a directory of tests stays an argument of Infection' => [['packages/slug/tests'], ' --ignore-msi-with-no-mutations packages/slug/tests -- {root}/packages/slug/src/B.php {root}/src/A.php'];
        yield 'a directory beside the sources, of the same prefix, too' => [['packages/slug/src-other'], ' --ignore-msi-with-no-mutations packages/slug/src-other -- {root}/packages/slug/src/B.php {root}/src/A.php'];
        yield 'a directory whose name starts that of a member, too' => [['packages/slu'], ' --ignore-msi-with-no-mutations packages/slu -- {root}/packages/slug/src/B.php {root}/src/A.php'];
        yield 'a source symbol stays one too' => [['Differ::diff'], ' --ignore-msi-with-no-mutations Differ::diff -- {root}/packages/slug/src/B.php {root}/src/A.php'];
    }

    /**
     * @param list<string>     $arguments
     * @param non-empty-string $expected
     */
    #[DataProvider('narrowingPaths')]
    public function testAPathNarrowsTheChangedFiles(array $arguments, string $expected): void
    {
        $root = $this->fixture('monorepo');
        $this->put($root.'/packages/slug/src-other/a.txt', '');
        $this->put($root.'/packages/slu/a.txt', '');
        $tester = $this->tester($root, 'infection', [new ProcessResult(0, "abc123\n"), new ProcessResult(0, "src/A.php\npackages/slug/src/B.php\n"), new ProcessResult(0), new ProcessResult(0)]);

        self::assertSame(0, $tester->execute(['--changed' => 'main', 'arguments' => str_replace('{root}', $root, $arguments)]));
        self::assertStringEndsWith($expected, str_replace($root, '{root}', $this->runner->commands()[3]));
    }

    public function testAPathOfOneFileKeepsThatFileOnly(): void
    {
        $root = $this->fixture('monorepo');
        $this->put($root.'/src/A.php', '<?php');
        $tester = $this->tester($root, 'infection', [new ProcessResult(0, "abc123\n"), new ProcessResult(0, "src/A.php\nsrc/A.phpt.php\n"), new ProcessResult(0), new ProcessResult(0)]);

        self::assertSame(0, $tester->execute(['--changed' => 'main', 'arguments' => ['src/A.php']]));
        self::assertStringEndsWith(' -- '.$root.'/src/A.php', $this->runner->commands()[3]);
    }

    public function testAPathWithoutAChangeMutatesNothing(): void
    {
        $root = $this->fixture('monorepo');
        $tester = $this->tester($root, 'infection', [new ProcessResult(0, "abc123\n"), new ProcessResult(0, "src/A.php\n"), new ProcessResult(0)]);

        self::assertSame(0, $tester->execute(['--changed' => 'main', 'arguments' => ['packages/slug']]));
        self::assertSame("No source file changed since main: nothing to mutate.\n", $tester->getDisplay());
    }

    public function testAnUntrackedFileAlone(): void
    {
        $root = $this->fixture('monorepo');
        $tester = $this->tester($root, 'infection', [new ProcessResult(0, "abc123\n"), new ProcessResult(0), new ProcessResult(0, "src/New.php\n")]);

        self::assertSame(0, $tester->execute(['--changed' => 'main', 'arguments' => ['--mutators=Plus']]));
        self::assertStringEndsWith(' --threads=max --ignore-msi-with-no-mutations --mutators=Plus -- '.$root.'/src/New.php', $this->runner->commands()[3]);
    }

    public function testTheChangedAndTheNewFilesAreSplitOnTheirOwnLines(): void
    {
        $root = $this->fixture('monorepo');
        $tester = $this->tester($root, 'infection', [new ProcessResult(0, "abc123\n"), new ProcessResult(0, 'src/A.php'), new ProcessResult(0, 'src/B.php')]);

        self::assertSame(0, $tester->execute(['--changed' => 'main']));
        self::assertSame("Mutating the 2 source files changed since main.\nWith the tests of phil/example-monorepo.\n", $tester->getDisplay());
    }

    public function testNothingChanged(): void
    {
        $root = $this->fixture('monorepo');
        $tester = $this->tester($root, 'infection', [new ProcessResult(128), new ProcessResult(0, "\n"), new ProcessResult(0, "README.md\n")]);

        self::assertSame(0, $tester->execute(['--changed' => 'nowhere']));
        self::assertSame("No source file changed since nowhere: nothing to mutate.\n", $tester->getDisplay());
        self::assertStringContainsString(' --diff-filter=AMR nowhere -- ', $this->runner->commands()[1]);
        self::assertCount(3, $this->runner->runs);
    }

    public function testTheBaseRefFromTheVariable(): void
    {
        $root = $this->fixture('monorepo');
        $tester = $this->tester($root, 'infection', [new ProcessResult(0, "def456\n"), new ProcessResult(0, "src/A.php\n")]);
        $this->withEnvironment('PHIL_DEV_BASE_REF', 'develop', static fn (): int => $tester->execute(['--changed' => null]));

        self::assertSame('git merge-base develop HEAD', $this->runner->commands()[0]);
        self::assertStringContainsString(' --diff-filter=AMR def456 -- ', $this->runner->commands()[1]);
        self::assertSame("Mutating the 1 source files changed since develop.\nWith the tests of phil/example-monorepo.\n", $tester->getDisplay());
    }

    public function testABaseRefThatGitWouldReadAsAnOptionIsRefused(): void
    {
        $tester = $this->tester($this->fixture('monorepo'), 'infection');

        try {
            $tester->execute(['--changed' => '--output=/tmp/x']);
            self::fail('The ref was passed to git.');
        } catch (InvalidGitRef $invalidGitRef) {
            self::assertSame('The base ref "--output=/tmp/x" starts with a dash, which git would read as an option.', $invalidGitRef->getMessage());
        }

        self::assertSame([], $this->runner->runs);
    }

    public function testABaseRefFromTheVariableThatGitWouldReadAsAnOptionIsRefused(): void
    {
        $tester = $this->tester($this->fixture('monorepo'), 'infection');

        $this->expectException(InvalidGitRef::class);
        $this->expectExceptionMessageIsOrContains('The base ref "-p" starts with a dash');

        $this->withEnvironment('PHIL_DEV_BASE_REF', '-p', static fn (): int => $tester->execute(['--changed' => null]));
    }

    public function testTheBaseIsTheMainTheBranchLeftLast(): void
    {
        $root = $this->fixture('monorepo');
        $tester = $this->tester($root, 'infection', [
            new ProcessResult(0),
            new ProcessResult(0, "old111\n"),
            new ProcessResult(0),
            new ProcessResult(0, "new222\n"),
            new ProcessResult(0),
            new ProcessResult(0, "src/A.php\n"),
        ]);

        $tester->execute(['--changed' => null]);

        self::assertSame([
            'git rev-parse --verify --quiet origin/main',
            'git merge-base origin/main HEAD',
            'git rev-parse --verify --quiet main',
            'git merge-base main HEAD',
            'git merge-base --is-ancestor old111 new222',
        ], \array_slice($this->runner->commands(), 0, 5));
        self::assertStringContainsString(' --diff-filter=AMR new222 -- ', $this->runner->commands()[5]);
        self::assertSame("Mutating the 1 source files changed since main.\nWith the tests of phil/example-monorepo.\n", $tester->getDisplay());
    }

    public function testTheRemoteMainWhenTheLocalOneIsBehind(): void
    {
        $root = $this->fixture('monorepo');
        $tester = $this->tester($root, 'infection', [
            new ProcessResult(0),
            new ProcessResult(0, "new222\n"),
            new ProcessResult(0),
            new ProcessResult(0, "old111\n"),
            new ProcessResult(1),
            new ProcessResult(0, "src/A.php\n"),
        ]);

        $tester->execute(['--changed' => null]);

        self::assertStringContainsString(' --diff-filter=AMR new222 -- ', $this->runner->commands()[5]);
        self::assertSame("Mutating the 1 source files changed since origin/main.\nWith the tests of phil/example-monorepo.\n", $tester->getDisplay());
    }

    public function testTheLocalMainWithoutARemote(): void
    {
        $root = $this->fixture('monorepo');
        $tester = $this->tester($root, 'infection', [new ProcessResult(1), new ProcessResult(0), new ProcessResult(0, "abc123\n")]);

        $tester->execute(['--changed' => '']);

        self::assertSame(['git rev-parse --verify --quiet origin/main', 'git rev-parse --verify --quiet main', 'git merge-base main HEAD'], \array_slice($this->runner->commands(), 0, 3));
        self::assertStringContainsString(' --diff-filter=AMR abc123 -- ', $this->runner->commands()[3]);
    }

    public function testMainWhenNoRefExists(): void
    {
        $root = $this->fixture('monorepo');
        $tester = $this->tester($root, 'infection', [new ProcessResult(1), new ProcessResult(1)]);

        self::assertSame(0, $tester->execute(['--changed' => null]));
        self::assertStringContainsString(' --diff-filter=AMR main -- ', $this->runner->commands()[2]);
        self::assertSame("No source file changed since main: nothing to mutate.\n", $tester->getDisplay());
    }

    public function testTheChangedFilesNarrowTheTestsToTheirPackages(): void
    {
        $root = (string) realpath($this->fixture('monorepo'));
        $this->put($root.'/phpunit.dist.xml', '<phpunit><testsuites><testsuite name="Unit"><directory>packages/*/tests</directory></testsuite></testsuites><source><include><directory>packages/*/src</directory></include></source></phpunit>');
        $this->put($root.'/phil-dev.php', "<?php return ['infection' => ['memoryLimit' => '6G']];");
        $tester = $this->tester($root, 'infection', [new ProcessResult(0, "abc123\n"), new ProcessResult(0, "packages/slug/src/C.php\n"), new ProcessResult(0)]);

        $this->withEnvironment('PHIL_DEV_SKIP_PLANNED', null, static fn (): int => $tester->execute(['--changed' => 'main']));

        self::assertSame("Mutating the 1 source files changed since main.\nWith the tests of phil/slug.\n", $tester->getDisplay());
        self::assertSame(\PHP_BINARY.' -d memory_limit=6G '.$root.'/vendor-bin/infection/vendor/bin/infection --configuration='.$root.'/var/phil-dev/infection.json --no-progress --show-mutations=0 --threads=max --ignore-msi-with-no-mutations -- '.$root.'/packages/slug/src/C.php', $this->runner->commands()[3]);
        $config = json_decode((string) file_get_contents($root.'/var/phil-dev/infection.json'), true);
        self::assertIsArray($config);
        self::assertSame(['directories' => [$root.'/packages/slug/src']], $config['source']);
        self::assertSame(['configDir' => $root.'/var/phil-dev/phpunit'], $config['phpUnit']);
        self::assertIsString($config['initialTestsPhpOptions']);
        self::assertStringStartsWith('-d memory_limit=6G', $config['initialTestsPhpOptions']);
        $phpUnit = (string) file_get_contents($root.'/var/phil-dev/phpunit/phpunit.xml');
        self::assertStringContainsString('<directory>'.$root.'/packages/slug/tests</directory>', $phpUnit);
        self::assertStringNotContainsString($root.'/packages/slug-bundle/tests', $phpUnit);
        self::assertStringContainsString('<exclude>'.$root.'/packages/slug-bundle</exclude>', $phpUnit);
        self::assertStringContainsString('<exclude>'.$root.'/packages/tilttek-dice</exclude>', $phpUnit);
        self::assertStringNotContainsString('<exclude>'.$root.'/packages/slug</exclude>', $phpUnit);
    }

    public function testTheChangedFilesOfAMemberLeaveOutTheTestsOfTheDataDirectories(): void
    {
        $root = (string) realpath($this->fixture('monorepo'));
        $this->put($root.'/data/rules/tests/Unit/RulesTest.php', '<?php');
        $this->put($root.'/phpunit.dist.xml', '<phpunit><testsuites><testsuite name="Unit"><directory>packages/*/tests</directory><directory>data/*/tests/Unit</directory></testsuite></testsuites></phpunit>');
        $tester = $this->tester($root, 'infection', [new ProcessResult(0, "abc123\n"), new ProcessResult(0, "packages/slug/src/C.php\n"), new ProcessResult(0)]);

        $this->withEnvironment('PHIL_DEV_SKIP_PLANNED', null, static fn (): int => $tester->execute(['--changed' => 'main']));

        $phpUnit = (string) file_get_contents($root.'/var/phil-dev/phpunit/phpunit.xml');
        self::assertStringContainsString('<directory>'.$root.'/packages/slug/tests</directory>', $phpUnit);
        self::assertStringNotContainsString($root.'/data/rules', $phpUnit);
    }

    public function testTheChangedFilesOfTheRootKeepTheTestsOfTheDataDirectories(): void
    {
        $root = (string) realpath($this->fixture('monorepo'));
        $this->put($root.'/data/rules/tests/Unit/RulesTest.php', '<?php');
        $this->put($root.'/phpunit.dist.xml', '<phpunit><testsuites><testsuite name="Unit"><directory>packages/*/tests</directory><directory>data/*/tests/Unit</directory></testsuite></testsuites></phpunit>');
        $tester = $this->tester($root, 'infection', [new ProcessResult(0, "abc123\n"), new ProcessResult(0, "src/A.php\n"), new ProcessResult(0)]);

        $this->withEnvironment('PHIL_DEV_SKIP_PLANNED', null, static fn (): int => $tester->execute(['--changed' => 'main']));

        self::assertStringContainsString('<directory>'.$root.'/data/rules/tests/Unit</directory>', (string) file_get_contents($root.'/var/phil-dev/phpunit/phpunit.xml'));
    }

    public function testAFileOfAMemberWhoseNameStartsLikeAnotherBelongsToItsOwnMember(): void
    {
        $root = (string) realpath($this->fixture('monorepo'));
        $tester = $this->tester($root, 'infection', [new ProcessResult(0, "abc123\n"), new ProcessResult(0, "packages/slug-bundle/src/D.php\n"), new ProcessResult(0)]);

        self::assertSame(0, $tester->execute(['--changed' => 'main']));
        self::assertSame("Mutating the 1 source files changed since main.\nWith the tests of phil/slug-bundle.\n", $tester->getDisplay());
    }

    public function testAPackageOnItsOwnKeepsItsWholeSuite(): void
    {
        $root = $this->package();
        $tester = $this->tester($root, 'infection', [new ProcessResult(0, "abc123\n"), new ProcessResult(0, "src/A.php\n"), new ProcessResult(0)]);

        self::assertSame(0, $tester->execute(['--changed' => 'main']));
        self::assertSame("Mutating the 1 source files changed since main.\n", $tester->getDisplay());
        self::assertStringStartsWith(\PHP_BINARY.' -d memory_limit=4G ', $this->runner->commands()[3]);
    }

    public function testEachChangedFileIsAnAbsoluteArgumentOfItsOwn(): void
    {
        $root = (string) realpath($this->fixture('monorepo'));
        $tester = $this->tester($root, 'infection', [new ProcessResult(0, "abc123\n"), new ProcessResult(0, "packages/slug/src/C.php\npackages/slug/src/B.php\n"), new ProcessResult(0)]);

        self::assertSame(0, $tester->execute(['--changed' => 'main']));
        // The paths follow --, so that no option whose value is optional takes the first one.
        self::assertSame(['--', $root.'/packages/slug/src/B.php', $root.'/packages/slug/src/C.php'], \array_slice($this->runner->runs[3]['command'], -3));
        self::assertSame('--ignore-msi-with-no-mutations', $this->runner->runs[3]['command'][8]);
    }

    public function testAChangedFileOutsideTheDeclaredDirectoriesIsNotPassed(): void
    {
        $root = (string) realpath($this->fixture('monorepo'));
        $this->put($root.'/packages/slug/src/Kept/.gitkeep', '');
        $this->put($root.'/packages/slug/phil-dev.php', "<?php return ['infection' => ['directories' => ['src/Kept/']]];");
        $tester = $this->tester($root, 'infection', [new ProcessResult(0, "abc123\n"), new ProcessResult(0, "packages/slug/src/Kept/A.php\npackages/slug/src/Left.php\npackages/slug/src/KeptToo.php\n"), new ProcessResult(0)]);

        self::assertSame(0, $tester->execute(['--changed' => 'main']));
        self::assertSame("Mutating the 1 source files changed since main.\nWith the tests of phil/slug.\n", $tester->getDisplay());
        self::assertSame($root.'/packages/slug/src/Kept/A.php', array_last($this->runner->runs[3]['command']));
        self::assertSame('--ignore-msi-with-no-mutations', $this->runner->runs[3]['command'][8]);
    }

    public function testOnlyFilesOfASkippedPlannedPackageLeaveNothingToMutate(): void
    {
        $root = (string) realpath($this->fixture('monorepo'));
        $this->put($root.'/packages/slug/phil-dev.php', "<?php return ['status' => 'planned'];");
        $tester = $this->tester($root, 'infection', [new ProcessResult(0, "abc123\n"), new ProcessResult(0, "packages/slug/src/C.php\n"), new ProcessResult(0)]);

        $this->withEnvironment('PHIL_DEV_SKIP_PLANNED', '1', static fn (): int => $tester->execute(['--changed' => 'main']));

        self::assertSame(0, $tester->getStatusCode());
        self::assertSame("Skipped 1 planned package: phil/slug.\nNo file changed since main is in a source directory Infection mutates: nothing to mutate.\n", $tester->getDisplay());
        self::assertCount(3, $this->runner->runs);
    }

    /**
     * @return iterable<string, array{ProcessResult, ProcessResult}>
     */
    public static function provideAGitFailureFailsInsteadOfPassingCases(): iterable
    {
        yield 'the diff' => [new ProcessResult(128), new ProcessResult(0, "src/A.php\n")];
        yield 'the untracked files' => [new ProcessResult(0, "src/A.php\n"), new ProcessResult(128)];
    }

    #[DataProvider('provideAGitFailureFailsInsteadOfPassingCases')]
    public function testAGitFailureFailsInsteadOfPassing(ProcessResult $diff, ProcessResult $untracked): void
    {
        $root = (string) realpath($this->fixture('monorepo'));
        $tester = $this->tester($root, 'infection', [new ProcessResult(0, "abc123\n"), $diff, $untracked]);

        self::assertSame(1, $tester->execute(['--changed' => 'main']));
        self::assertSame('git could not list the files changed since main in '.$root.": nothing was mutated.\n", $tester->getDisplay());
        self::assertCount(3, $this->runner->runs);
    }
}
