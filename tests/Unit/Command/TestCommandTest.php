<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Command;

use Override;
use Phil\DevTools\Command\TestCommand;
use Phil\DevTools\Process\ProcessResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Output\OutputInterface;

#[CoversClass(TestCommand::class)]
final class TestCommandTest extends CommandTestCase
{
    /**
     * Written out: the limit is a decision, 3 GB, not whatever the constant holds.
     */
    private const string PHP = \PHP_BINARY.' -d memory_limit=3G ';

    /**
     * The number of processes the tests run with, when merge-lot --processes runs this suite.
     */
    private string|false $processes = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->processes = getenv(TestCommand::PROCESSES_VARIABLE);
        putenv(TestCommand::PROCESSES_VARIABLE);
    }

    #[Override]
    protected function tearDown(): void
    {
        putenv(false === $this->processes ? TestCommand::PROCESSES_VARIABLE : TestCommand::PROCESSES_VARIABLE.'='.$this->processes);
    }

    public function testTheProcessesOfParaTestFromTheVariable(): void
    {
        $root = $this->package();
        $this->put($root.'/vendor/bin/paratest', '');
        $tester = $this->tester($root, 'test');

        self::assertSame(0, $this->withEnvironment(TestCommand::PROCESSES_VARIABLE, '1', static fn (): int => $tester->execute(['--suite' => 'Unit', 'arguments' => ['--processes=3']])));
        self::assertSame([self::PHP.$root.'/vendor/bin/paratest --processes=1 --testsuite=Unit --processes=3'], $this->runner->commands());
    }

    public function testAnEmptyVariableKeepsOneProcessPerCore(): void
    {
        $root = $this->package();
        $this->put($root.'/vendor/bin/paratest', '');
        $tester = $this->tester($root, 'test');

        self::assertSame(0, $this->withEnvironment(TestCommand::PROCESSES_VARIABLE, '', static fn (): int => $tester->execute([])));
        self::assertSame([self::PHP.$root.'/vendor/bin/paratest'], $this->runner->commands());
    }

    public function testPhpUnitIgnoresTheVariable(): void
    {
        $root = $this->package();
        $tester = $this->tester($root, 'test');

        self::assertSame(0, $this->withEnvironment(TestCommand::PROCESSES_VARIABLE, 'none', static fn (): int => $tester->execute([])));
        self::assertSame([self::PHP.$root.'/vendor/bin/phpunit'], $this->runner->commands());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badProcesses(): iterable
    {
        yield 'zero' => ['0'];
        yield 'a word' => ['<two>'];
        yield 'negative' => ['-2'];
    }

    #[DataProvider('badProcesses')]
    public function testABadNumberOfProcessesIsRefused(string $processes): void
    {
        $root = $this->package();
        $this->put($root.'/vendor/bin/paratest', '');
        $tester = $this->tester($root, 'test');

        self::assertSame(2, $this->withEnvironment(TestCommand::PROCESSES_VARIABLE, $processes, static fn (): int => $tester->execute([])));
        self::assertSame(\sprintf("PHIL_DEV_TEST_PROCESSES takes a whole number of processes from 1: \"%s\" is not one.\n", $processes), $tester->getDisplay());
        self::assertSame([], $this->runner->runs);
    }

    /**
     * Round 99: composer -q test left with code 2 and nothing on screen, ParaTest having read SHELL_VERBOSITY=-1.
     */
    public function testQuietHidesTheProgressAndKeepsTheTestsAtTheNormalVerbosity(): void
    {
        $root = $this->package();
        $this->put($root.'/vendor/bin/paratest', '');
        $tester = $this->tester($root, 'test');

        $this->withEnvironment('SHELL_VERBOSITY', '-1', static fn (): int => $tester->execute(['arguments' => ['--filter=X']], ['verbosity' => OutputInterface::VERBOSITY_QUIET]));

        self::assertSame([self::PHP.$root.'/vendor/bin/paratest --no-progress --filter=X'], $this->runner->commands());
        self::assertSame('0', $this->runner->runs[0]['environment']['SHELL_VERBOSITY']);
    }

    public function testParaTestWhenItIsInstalled(): void
    {
        $root = $this->package();
        $this->put($root.'/vendor/bin/paratest', '');
        $tester = $this->tester($root, 'test', [new ProcessResult(2)]);

        self::assertSame(2, $tester->execute(['--suite' => 'Unit', 'arguments' => ['--filter=X']]));
        self::assertSame([self::PHP.$root.'/vendor/bin/paratest --testsuite=Unit --filter=X'], $this->runner->commands());
        self::assertSame($root, $this->runner->runs[0]['directory']);
        self::assertSame(['TMPDIR' => realpath($root).'/var/tmp', 'SHELL_VERBOSITY' => '0'], $this->runner->runs[0]['environment']);
        self::assertDirectoryExists($root.'/var/tmp');
    }

    public function testATemporaryDirectoryInsideTheRootIsKept(): void
    {
        $root = $this->package();
        mkdir($root.'/var/tmp/mine', recursive: true);
        $before = getenv('TMPDIR');
        putenv('TMPDIR='.$root.'/var/tmp/mine/');

        try {
            $this->tester($root, 'test')->execute([]);
        } finally {
            putenv(false === $before ? 'TMPDIR' : 'TMPDIR='.$before);
        }

        self::assertSame(['SHELL_VERBOSITY' => '0'], $this->runner->runs[0]['environment']);
    }

    public function testTheRootItselfAsTheTemporaryDirectoryIsKept(): void
    {
        $root = $this->package();
        $before = getenv('TMPDIR');
        putenv('TMPDIR='.$root);

        try {
            $this->tester($root, 'test')->execute([]);
        } finally {
            putenv(false === $before ? 'TMPDIR' : 'TMPDIR='.$before);
        }

        self::assertSame(['SHELL_VERBOSITY' => '0'], $this->runner->runs[0]['environment']);
    }

    public function testAnEmptyOrMissingTemporaryDirectoryIsReplaced(): void
    {
        $root = $this->package();
        $before = getenv('TMPDIR');
        $directory = getcwd();
        chdir($root);

        try {
            putenv('TMPDIR=');
            $this->tester($root, 'test')->execute([]);
            $empty = $this->runner->runs[0]['environment'];
            putenv('TMPDIR');
            $this->tester($root, 'test')->execute([]);
        } finally {
            putenv(false === $before ? 'TMPDIR' : 'TMPDIR='.$before);
            chdir((string) $directory);
        }

        self::assertSame(['TMPDIR' => realpath($root).'/var/tmp', 'SHELL_VERBOSITY' => '0'], $empty);
        self::assertSame(['TMPDIR' => realpath($root).'/var/tmp', 'SHELL_VERBOSITY' => '0'], $this->runner->runs[0]['environment']);
    }

    public function testATemporaryDirectoryBesideTheRootIsReplaced(): void
    {
        $root = $this->package();
        mkdir($root.'-other', recursive: true);
        mkdir($root.'/var/tmp', recursive: true);
        $before = getenv('TMPDIR');
        putenv('TMPDIR='.$root.'-other');

        try {
            $this->tester($root, 'test')->execute([]);
        } finally {
            putenv(false === $before ? 'TMPDIR' : 'TMPDIR='.$before);
            rmdir($root.'-other');
        }

        self::assertSame(['TMPDIR' => realpath($root).'/var/tmp', 'SHELL_VERBOSITY' => '0'], $this->runner->runs[0]['environment']);
    }

    public function testPhpUnitWithoutParaTest(): void
    {
        $root = $this->package();

        self::assertSame(0, $this->tester($root, 'test')->execute(['--suite' => '']));
        self::assertSame([self::PHP.$root.'/vendor/bin/phpunit'], $this->runner->commands());
    }

    public function testPhpUnitWhenTheManifestTurnsParallelismOff(): void
    {
        $root = $this->package(['phpunit' => ['parallel' => false]]);
        $this->put($root.'/vendor/bin/paratest', '');

        $this->tester($root, 'test')->execute([]);

        self::assertSame([self::PHP.$root.'/vendor/bin/phpunit'], $this->runner->commands());
    }

    public function testTheSkippedPlannedPackagesAreLeftOutOfTheSuites(): void
    {
        $root = $this->package(['packages' => ['packages/*']]);
        $this->put($root.'/phpunit.dist.xml', '<phpunit><testsuites><testsuite name="Unit"><directory>packages/*/tests</directory></testsuite></testsuites></phpunit>');
        $this->put($root.'/packages/later/composer.json', '{"name": "phil/later"}');
        $this->put($root.'/packages/later/phil-dev.php', "<?php return ['status' => 'planned'];");
        $tester = $this->tester($root, 'test');

        $this->withEnvironment('PHIL_DEV_SKIP_PLANNED', '1', static fn (): int => $tester->execute([]));

        self::assertSame([self::PHP.$root.'/vendor/bin/phpunit --configuration='.$root.'/var/phil-dev/phpunit/phpunit.xml'], $this->runner->commands());
        self::assertStringContainsString('<exclude>'.$root.'/packages/later</exclude>', (string) file_get_contents($root.'/var/phil-dev/phpunit/phpunit.xml'));
    }

    public function testTheRootConfigurationWhenNothingIsSkipped(): void
    {
        $root = $this->package(['packages' => ['packages/*']]);
        $this->put($root.'/phpunit.dist.xml', '<phpunit/>');
        $this->put($root.'/packages/later/composer.json', '{"name": "phil/later"}');
        $this->put($root.'/packages/later/phil-dev.php', "<?php return ['status' => 'planned'];");

        $this->withEnvironment('PHIL_DEV_SKIP_PLANNED', null, fn (): int => $this->tester($root, 'test')->execute([]));

        self::assertSame([self::PHP.$root.'/vendor/bin/phpunit'], $this->runner->commands());
        self::assertFileDoesNotExist($root.'/var/phil-dev/phpunit/phpunit.xml');
    }

    public function testTheGlobsOfTheSuitesAreListedDirectoryByDirectory(): void
    {
        $root = $this->package(['packages' => ['packages/*']]);
        $this->put($root.'/phpunit.dist.xml', '<phpunit><testsuites><testsuite name="Unit"><directory>packages/*/tests</directory></testsuite></testsuites></phpunit>');
        $this->put($root.'/packages/a/composer.json', '{"name": "phil/a"}');
        $this->put($root.'/packages/a/tests/ATest.php', '<?php');

        $this->withEnvironment('PHIL_DEV_SKIP_PLANNED', null, fn (): int => $this->tester($root, 'test')->execute([]));

        self::assertSame([self::PHP.$root.'/vendor/bin/phpunit --configuration='.$root.'/var/phil-dev/phpunit/phpunit.xml'], $this->runner->commands());
        self::assertStringContainsString('<directory>'.$root.'/packages/a/tests</directory>', (string) file_get_contents($root.'/var/phil-dev/phpunit/phpunit.xml'));
    }

    public function testThePackagesTheVariableNamesNarrowEverySuite(): void
    {
        $root = $this->package(['packages' => ['packages/*']], ['name' => 'phil/root']);
        $this->put($root.'/phpunit.dist.xml', '<phpunit><testsuites><testsuite name="Unit"><directory>packages/*/tests</directory><directory>data/*/tests</directory></testsuite></testsuites></phpunit>');
        $this->put($root.'/packages/a/composer.json', '{"name": "phil/a"}');
        $this->put($root.'/packages/a/tests/ATest.php', '<?php');
        $this->put($root.'/packages/b/composer.json', '{"name": "phil/b"}');
        $this->put($root.'/packages/b/tests/BTest.php', '<?php');
        $this->put($root.'/data/rules/tests/RulesTest.php', '<?php');

        $this->withEnvironment('PHIL_DEV_PACKAGES', 'phil-a', fn (): int => $this->tester($root, 'test')->execute([]));

        $configuration = (string) file_get_contents($root.'/var/phil-dev/phpunit/phpunit.xml');
        self::assertStringContainsString('<directory>'.$root.'/packages/a/tests</directory>', $configuration);
        self::assertStringNotContainsString('<directory>'.$root.'/packages/b/tests</directory>', $configuration);
        self::assertStringContainsString('<exclude>'.$root.'/packages/b</exclude>', $configuration);
        self::assertStringNotContainsString('data/rules', $configuration);
    }

    public function testWithoutTheVariableNoMemberIsLeftOut(): void
    {
        $root = $this->package(['packages' => ['packages/*']], ['name' => 'phil/root']);
        $this->put($root.'/phpunit.dist.xml', '<phpunit><testsuites><testsuite name="Unit"><directory>packages/*/tests</directory><directory>data/*/tests</directory></testsuite></testsuites></phpunit>');
        $this->put($root.'/packages/b/composer.json', '{"name": "phil/b"}');
        $this->put($root.'/packages/b/tests/BTest.php', '<?php');
        $this->put($root.'/data/rules/tests/RulesTest.php', '<?php');

        $this->withEnvironment('PHIL_DEV_PACKAGES', null, fn (): int => $this->tester($root, 'test')->execute([]));

        $configuration = (string) file_get_contents($root.'/var/phil-dev/phpunit/phpunit.xml');
        self::assertStringContainsString('<directory>'.$root.'/packages/b/tests</directory>', $configuration);
        self::assertStringContainsString('<directory>'.$root.'/data/rules/tests</directory>', $configuration);
        self::assertStringNotContainsString('<exclude>', $configuration);
    }

    public function testARandomOrderWithTheSeedGiven(): void
    {
        $root = $this->package();
        $this->put($root.'/vendor/bin/paratest', '');
        $tester = $this->tester($root, 'test', [new ProcessResult(0)]);

        self::assertSame(0, $tester->execute(['--suite' => 'Unit', '--random' => '42', 'arguments' => ['--filter=X']]));
        self::assertSame([self::PHP.$root.'/vendor/bin/phpunit --testsuite=Unit --order-by=random --random-order-seed=42 --filter=X'], $this->runner->commands());
        self::assertSame("Random order, seed 42: replay it with --random=42.\n", $tester->getDisplay());
    }

    public function testARandomOrderWithADrawnSeedPrintsIt(): void
    {
        $root = $this->package();
        $tester = $this->tester($root, 'test', [new ProcessResult(1)]);

        self::assertSame(1, $tester->execute(['--random' => null]));
        self::assertMatchesRegularExpression('/^Random order, seed (\d+): replay it with --random=\1\.\n$/', $tester->getDisplay());
        if (1 !== preg_match('/seed (\d+)/', $tester->getDisplay(), $seed)) {
            self::fail('No seed printed.');
        }

        self::assertGreaterThanOrEqual(1, (int) $seed[1]);
        self::assertLessThanOrEqual(TestCommand::MAX_SEED, (int) $seed[1]);
        self::assertSame([self::PHP.$root.'/vendor/bin/phpunit --order-by=random --random-order-seed='.$seed[1]], $this->runner->commands());
    }

    public function testTheSmallestSeedIsAccepted(): void
    {
        $root = $this->package();
        $tester = $this->tester($root, 'test', [new ProcessResult(0)]);

        self::assertSame(0, $tester->execute(['--random' => '1']));
        self::assertSame([self::PHP.$root.'/vendor/bin/phpunit --order-by=random --random-order-seed=1'], $this->runner->commands());
    }

    public function testTheLargestSeedIsAccepted(): void
    {
        $root = $this->package();
        $tester = $this->tester($root, 'test', [new ProcessResult(0)]);

        self::assertSame(0, $tester->execute(['--random' => '2147483647']));
        self::assertSame([self::PHP.$root.'/vendor/bin/phpunit --order-by=random --random-order-seed=2147483647'], $this->runner->commands());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badSeeds(): iterable
    {
        yield 'zero' => ['0'];
        yield 'too large' => ['2147483648'];
        yield 'not a number' => ['abc'];
        yield 'negative' => ['-3'];
    }

    #[DataProvider('badSeeds')]
    public function testABadSeedIsRefused(string $seed): void
    {
        $root = $this->package();
        $tester = $this->tester($root, 'test');

        self::assertSame(2, $tester->execute(['--random' => $seed]));
        self::assertSame("--random takes a seed from 1 to 2147483647.\n", $tester->getDisplay());
        self::assertSame([], $this->runner->runs);
    }

    public function testTheDefaultOrderIsKept(): void
    {
        $root = $this->package();
        $tester = $this->tester($root, 'test', [new ProcessResult(0)]);

        $tester->execute([]);

        self::assertStringNotContainsString('random', $this->runner->commands()[0]);
        self::assertSame('', $tester->getDisplay());
    }

    public function testOnePassInEachTimezoneOfTheMatrix(): void
    {
        $root = $this->package();
        $this->put($root.'/vendor/bin/paratest', '');
        $tester = $this->tester($root, 'test', [new ProcessResult(0), new ProcessResult(0), new ProcessResult(0), new ProcessResult(0)]);

        self::assertSame(0, $tester->execute(['--suite' => 'Unit', '--timezone' => ['UTC', 'Pacific/Chatham'], '--timezones' => true, 'arguments' => ['--filter=X']]));
        self::assertSame([
            self::PHP.$root."/vendor/bin/paratest --passthru-php='-d' 'date.timezone=UTC' --testsuite=Unit --filter=X",
            self::PHP.$root."/vendor/bin/paratest --passthru-php='-d' 'date.timezone=Pacific/Chatham' --testsuite=Unit --filter=X",
            self::PHP.$root."/vendor/bin/paratest --passthru-php='-d' 'date.timezone=America/Toronto' --testsuite=Unit --filter=X",
            self::PHP.$root."/vendor/bin/paratest --passthru-php='-d' 'date.timezone=Asia/Kathmandu' --testsuite=Unit --filter=X",
        ], $this->runner->commands());
        self::assertSame(['TMPDIR' => realpath($root).'/var/tmp', 'SHELL_VERBOSITY' => '0'], $this->runner->runs[3]['environment']);
        self::assertSame("Timezone UTC\nTimezone Pacific/Chatham\nTimezone America/Toronto\nTimezone Asia/Kathmandu\n", $tester->getDisplay());
    }

    public function testEveryPassRunsAndTheFailedOnesAreNamed(): void
    {
        $root = $this->package();
        $tester = $this->tester($root, 'test', [new ProcessResult(1), new ProcessResult(0), new ProcessResult(2)]);

        self::assertSame(1, $tester->execute(['--timezone' => ['Asia/Kathmandu', 'UTC', 'America/Toronto', 'UTC']]));
        self::assertSame([
            self::PHP.$root.'/vendor/bin/phpunit -d date.timezone=Asia/Kathmandu',
            self::PHP.$root.'/vendor/bin/phpunit -d date.timezone=UTC',
            self::PHP.$root.'/vendor/bin/phpunit -d date.timezone=America/Toronto',
        ], $this->runner->commands());
        self::assertSame("Timezone Asia/Kathmandu\nTimezone UTC\nTimezone America/Toronto\nThe tests fail in Asia/Kathmandu, America/Toronto.\n", $tester->getDisplay());
    }

    public function testATimezoneWithARandomOrder(): void
    {
        $root = $this->package();
        $tester = $this->tester($root, 'test', [new ProcessResult(0)]);

        self::assertSame(0, $tester->execute(['--timezone' => ['Pacific/Chatham'], '--random' => '7']));
        self::assertSame([self::PHP.$root.'/vendor/bin/phpunit -d date.timezone=Pacific/Chatham --order-by=random --random-order-seed=7'], $this->runner->commands());
    }

    public function testAnUnknownTimezoneIsRefused(): void
    {
        $root = $this->package();
        $tester = $this->tester($root, 'test');

        self::assertSame(2, $tester->execute(['--timezone' => ['UTC', 'Mars/Olympus']]));
        self::assertSame("--timezone takes a timezone PHP knows, such as America/Toronto: \"Mars/Olympus\" is not one.\n", $tester->getDisplay());
        self::assertSame([], $this->runner->runs);
    }
}
