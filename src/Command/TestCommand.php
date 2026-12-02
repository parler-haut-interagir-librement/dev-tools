<?php

declare(strict_types=1);

namespace Phil\DevTools\Command;

use Override;
use Phil\DevTools\Config\PhpUnitConfig;
use Symfony\Component\Console\Attribute\AsCommand;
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
    TXT)]
final class TestCommand extends WorkspaceCommand
{
    /** The largest seed: PHPUnit seeds mt_srand(), which takes a 32-bit integer. */
    public const int MAX_SEED = 2_147_483_647;

    #[Override]
    protected function configure(): void
    {
        $this
            ->addOption('suite', null, InputOption::VALUE_REQUIRED, 'Only this test suite, such as Unit or Integration')
            ->addOption('random', null, InputOption::VALUE_OPTIONAL, 'Run the tests in random order, with this seed or a drawn one, printed for a replay', false)
            ->addArgument('arguments', InputArgument::IS_ARRAY, 'More arguments for ParaTest or PHPUnit, after --');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $workspace = $this->workspace();
        $root = $workspace->root;
        $paratest = $root->path('vendor/bin/paratest');
        $random = $input->getOption('random');
        // ParaTest shuffles the files, not the tests of a class: a random order runs in one PHPUnit process.
        $parallel = false === $random && is_file($paratest) && $root->manifest->flag('phpunit', 'parallel', true);
        $command = [$parallel ? $paratest : $root->path('vendor/bin/phpunit')];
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

        /** @var list<string> $arguments */
        $arguments = $input->getArgument('arguments');

        return $this->runner->run([...$command, ...$arguments], $root->dir, $this->testEnvironment())->exitCode;
    }
}
