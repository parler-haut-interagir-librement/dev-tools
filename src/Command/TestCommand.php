<?php

declare(strict_types=1);

namespace Phil\DevTools\Command;

use Override;
use Phil\DevTools\Config\PhpUnitConfig;
use Phil\DevTools\Matrix\Matrix;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'test', description: 'Runs the tests with ParaTest, or with PHPUnit when ParaTest is not installed', help: <<<'TXT'
    Runs the test suites of phpunit.dist.xml in parallel with ParaTest, one process per core, when
    vendor/bin/paratest exists; else with PHPUnit. The root's phpunit.parallel: false keeps PHPUnit, for
    tests that share a resource they cannot share at once. Infection always replays the Unit suite with PHPUnit.

    The tests run with TMPDIR under var/tmp of the root, unless it already points inside the root: the test
    kernels that keep their cache under the system's temporary directory get one per checkout.

    While the planned packages are skipped (--skip-planned, PHIL_DEV_SKIP_PLANNED=1), the tests run with
    var/phil-dev/phpunit/phpunit.xml: the root's configuration without them. While PHIL_DEV_PACKAGES names
    members, that configuration also leaves out the members it does not name, and the root's globs that match
    outside every member, such as the tests of data packages kept beside the members, unless it names the root.

    --random runs the tests in random order with PHPUnit, in one process, to find a test that depends on
    another: ParaTest would shuffle the files but keep the order of the tests inside each class. The seed,
    given or drawn, is printed first, and --random=<seed> replays that order. Without it, the order is
    PHPUnit's default.

    --timezone=<name> runs the tests with date.timezone set to that timezone, by ParaTest for each of its
    workers or by PHPUnit for itself, once for each
    --timezone given; --timezones adds the timezones of config/matrix.json (America/Toronto, Asia/Kathmandu),
    where a test that holds only in UTC fails. Each pass is announced, all of them run, and the command fails
    when one does. A configuration that sets date.timezone itself keeps its own.

    -q hides the progress of the tests, not their failures: ParaTest and PHPUnit run at the normal verbosity,
    with --no-progress.

    The process of ParaTest, or of PHPUnit, runs with a memory limit of 3G; ParaTest's workers keep php.ini's.

    PHIL_DEV_TEST_PROCESSES=<n> runs ParaTest with --processes=<n> instead of one process per core, to leave the
    machine to its user; merge-lot --processes sets it for its gates. A --processes among the arguments wins.
    TXT)]
final class TestCommand extends WorkspaceCommand
{
    /** The largest seed: PHPUnit seeds mt_srand(), which takes a 32-bit integer. */
    public const int MAX_SEED = 2_147_483_647;

    /**
     * The variable through which `phil-dev -q` passes its verbosity on: ParaTest, a Symfony console application, read
     * -1 and left with code 2 without a word. The tests run at the normal verbosity, and -q only hides the progress.
     */
    public const string VERBOSITY_VARIABLE = 'SHELL_VERBOSITY';

    /**
     * The number of ParaTest's processes, when it is set: merge-lot hands it down to the test script of the gates.
     */
    public const string PROCESSES_VARIABLE = 'PHIL_DEV_TEST_PROCESSES';

    /**
     * The memory limit of the process phil-dev starts: ParaTest's own holds the results of every test, over 1 GB on a
     * monorepo of 80,000 tests. ParaTest does not hand it to its workers, which keep the one of php.ini.
     */
    public const string MEMORY_LIMIT = '3G';

    #[Override]
    protected function configure(): void
    {
        $this
            ->addOption('suite', null, InputOption::VALUE_REQUIRED, 'Only this test suite, such as Unit or Integration')
            ->addOption('random', null, InputOption::VALUE_OPTIONAL, 'Run the tests in random order, with this seed or a drawn one, printed for a replay', false)
            ->addOption('timezone', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Run the tests once in this timezone, such as America/Toronto; repeatable')
            ->addOption('timezones', null, InputOption::VALUE_NONE, 'Run the tests once in each timezone of the version matrix')
            ->addArgument('arguments', InputArgument::IS_ARRAY, 'More arguments for ParaTest or PHPUnit, after --');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $workspace = $this->workspace();
        $root = $workspace->root;
        $paratest = $root->path('vendor/bin/paratest');
        $random = $input->getOption('random');
        $timezones = $this->timezones($input);

        foreach ($timezones as $timezone) {
            if (!\in_array($timezone, timezone_identifiers_list(), true)) {
                $output->writeln(\sprintf('<error>--timezone takes a timezone PHP knows, such as America/Toronto: "%s" is not one.</error>', $timezone));

                return self::INVALID;
            }
        }

        // ParaTest shuffles the files, not the tests of a class: a random order runs in one PHPUnit process.
        $parallel = false === $random && is_file($paratest) && $root->manifest->flag('phpunit', 'parallel', true);
        $processes = $parallel ? $this->processes($output) : [];

        if (null === $processes) {
            return self::INVALID;
        }

        $php = [\PHP_BINARY, '-d', 'memory_limit='.self::MEMORY_LIMIT];
        $command = [$parallel ? $paratest : $root->path('vendor/bin/phpunit'), ...$processes];
        $configuration = new PhpUnitConfig($workspace, narrowed: $workspace->isNarrowed())->generated();

        if (null !== $configuration) {
            $command[] = '--configuration='.$this->generate('phpunit/phpunit.xml', $configuration);
        }

        $suite = $input->getOption('suite');

        if (\is_string($suite) && '' !== $suite) {
            $command[] = '--testsuite='.$suite;
        }

        if (false !== $random) {
            $seed = null === $random ? random_int(1, self::MAX_SEED) : self::wholeNumber($random);
            if (null === $seed || $seed < 1 || $seed > self::MAX_SEED) {
                $output->writeln(\sprintf('<error>--random takes a seed from 1 to %d.</error>', self::MAX_SEED));

                return self::INVALID;
            }
            $output->writeln(\sprintf('Random order, seed %d: replay it with --random=%d.', $seed, $seed));
            $command[] = '--order-by=random';
            $command[] = '--random-order-seed='.$seed;
        }

        if ($output->isQuiet()) {
            $command[] = '--no-progress';
        }

        /** @var list<string> $arguments */
        $arguments = $input->getArgument('arguments');
        $environment = [...$this->testEnvironment(), self::VERBOSITY_VARIABLE => '0'];

        if ([] === $timezones) {
            return $this->runner->run([...$php, ...$command, ...$arguments], $root->dir, $environment)->exitCode;
        }

        $failed = [];

        foreach ($timezones as $timezone) {
            $output->writeln(\sprintf('Timezone %s', $timezone));

            // ParaTest hands the setting to the PHP of each of its workers; PHPUnit sets it for itself.
            $setting = $parallel ? ["--passthru-php='-d' 'date.timezone=".$timezone."'"] : ['-d', 'date.timezone='.$timezone];

            if (!$this->runner->run([...$php, $command[0], ...$setting, ...\array_slice($command, 1), ...$arguments], $root->dir, $environment)->successful()) {
                $failed[] = $timezone;
            }
        }

        if ([] === $failed) {
            return self::SUCCESS;
        }

        $output->writeln(\sprintf('<error>The tests fail in %s.</error>', implode(', ', $failed)));

        return self::FAILURE;
    }

    /**
     * ParaTest's `--processes` from the variable, none when it is unset or empty; null, the error written, when it is
     * not a whole number from 1.
     *
     * @return list<string>|null
     */
    private function processes(OutputInterface $output): ?array
    {
        $processes = getenv(self::PROCESSES_VARIABLE);

        if (!\is_string($processes) || '' === $processes) {
            return [];
        }

        $number = self::wholeNumber($processes);

        if (null === $number || $number < 1) {
            $output->writeln(\sprintf('<error>%s takes a whole number of processes from 1: "%s" is not one.</error>', self::PROCESSES_VARIABLE, OutputFormatter::escape($processes)));

            return null;
        }

        return ['--processes='.$processes];
    }

    /**
     * The timezones of the passes asked for, each once, in the order given, then those of the matrix.
     *
     * @return list<string>
     */
    private function timezones(InputInterface $input): array
    {
        /** @var list<string> $timezones */
        $timezones = $input->getOption('timezone');

        if (true === $input->getOption('timezones')) {
            $timezones = [...$timezones, ...Matrix::load()->timezones()];
        }

        return array_values(array_unique($timezones));
    }
}
