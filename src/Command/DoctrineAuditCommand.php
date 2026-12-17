<?php

declare(strict_types=1);

namespace Phil\DevTools\Command;

use Override;
use Phil\DevTools\DevTools;
use Phil\DevTools\Doctrine\DoctrineDoctorBaseline;
use Phil\DevTools\Exception\InvalidManifest;
use Phil\DevTools\Files;
use Phil\DevTools\Workspace\Package;
use Phil\DevTools\Workspace\TestKernels;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'doctrine:audit', description: 'Runs Doctrine Doctor in each functional test application of the packages that use Doctrine, against a baseline per package', help: <<<'TXT'
    Runs doctrine:doctor:analyze of ahmed-bhs/doctrine-doctor — the mapping, the configuration and the code that uses
    Doctrine — in each kernel under tests/Functional/ of each package that requires doctrine/orm or
    doctrine/doctrine-bundle, in a process of its own, with Doctrine Doctor added to the bundles the kernel registers.

    The first run of a package writes its baseline, tests/doctrine-doctor-baseline.json, with every finding of its
    kernels, and passes. The next runs fail on a finding the baseline does not hold, of the doctrine.fail_on severity
    of the root's phil-dev.php or above: info, the default, warning or critical. --generate-baseline writes the
    baselines again, after a finding is fixed or accepted.

    A package leaves a kernel out by its class name under doctrine.skip of its phil-dev.php. The root requires
    ahmed-bhs/doctrine-doctor in require-dev.
    TXT)]
final class DoctrineAuditCommand extends WorkspaceCommand
{
    public const string BASELINE = 'tests/doctrine-doctor-baseline.json';

    /**
     * The packages whose requirement makes a package one that uses Doctrine.
     *
     * @var list<string>
     */
    private const array DOCTRINE = ['doctrine/orm', 'doctrine/doctrine-bundle'];

    /** @var list<string> */
    private const array SEVERITIES = ['info', 'warning', 'critical'];

    #[Override]
    protected function configure(): void
    {
        $this
            ->addArgument('packages', InputArgument::IS_ARRAY, 'The packages, by directory or Composer name; all by default')
            ->addOption('generate-baseline', null, InputOption::VALUE_NONE, 'Write the baseline of each package again, with every current finding');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->gateIsOn('doctrine', $output)) {
            return self::SUCCESS;
        }

        $workspace = $this->workspace();
        $failOn = $workspace->root->manifest->get('doctrine', 'fail_on') ?? 'info';

        if (!\is_string($failOn) || !\in_array($failOn, self::SEVERITIES, true)) {
            throw new InvalidManifest('"doctrine.fail_on" must be info, warning or critical.');
        }

        /** @var list<string> $names */
        $names = $input->getArgument('packages');
        $regenerate = true === $input->getOption('generate-baseline');
        $status = self::SUCCESS;
        $audited = false;

        foreach ($workspace->targets($names) as $package) {
            $kernels = $this->kernels($package);

            if ([] === $kernels) {
                continue;
            }

            $audited = true;
            $baseline = $package->path(self::BASELINE);

            if (!$regenerate && is_file($baseline)) {
                $output->writeln(\sprintf('== %s: against %s', $package->name, self::BASELINE));

                foreach ($kernels as $class) {
                    if (!$this->analyze($package, $class, ['check', $baseline, $failOn])) {
                        $status = self::FAILURE;
                    }
                }

                continue;
            }

            $output->writeln(\sprintf('== %s: writing %s', $package->name, self::BASELINE));

            if (!$this->generateBaseline($package, $kernels, $baseline, $output)) {
                $status = self::FAILURE;
            }
        }

        if (!$audited) {
            $output->writeln('No package that uses Doctrine has a functional test application: nothing to audit.');
        }

        return $status;
    }

    /**
     * The kernels of a package that uses Doctrine, those `doctrine.skip` of its manifest leaves out removed.
     *
     * @return array<int, string>
     */
    private function kernels(Package $package): array
    {
        if ([] === array_intersect(self::DOCTRINE, [...$package->requires, ...$package->devRequires])) {
            return [];
        }

        $skipped = $package->manifest->strings('doctrine', 'skip');

        return array_diff(array_keys(TestKernels::of($package)), $skipped);
    }

    /**
     * Writes the findings of every kernel of the package into its baseline; a kernel the script skips adds none.
     *
     * @param array<int, string> $kernels
     */
    private function generateBaseline(Package $package, array $kernels, string $baseline, OutputInterface $output): bool
    {
        $found = $this->workspace()->root->path('var/phil-dev/doctrine/found.json');
        $merged = new DoctrineDoctorBaseline();
        $generated = false;

        if (!is_dir(\dirname($found))) {
            mkdir(\dirname($found), recursive: true);
        }

        foreach ($kernels as $class) {
            if (is_file($found)) {
                unlink($found);
            }

            if (!$this->analyze($package, $class, ['generate', $found, 'info'])) {
                return false;
            }

            if (is_file($found)) {
                $merged = $merged->merge(DoctrineDoctorBaseline::fromJson(Files::read($found)));
                $generated = true;
            }
        }

        if (!$generated) {
            $output->writeln('No kernel registers DoctrineBundle: no baseline.');

            return true;
        }

        // The kernels live under tests/, where the baseline goes.
        file_put_contents($baseline, $merged->toJson());
        $output->writeln(\sprintf('%d finding%s in the baseline.', $merged->count(), 1 === $merged->count() ? '' : 's'));

        return true;
    }

    /**
     * Runs the script in a process of its own, with a TMPDIR emptied for it: the test kernels build their cache
     * directories under it, and a container compiled without Doctrine Doctor must not be found there.
     *
     * @param array{string, string, string} $arguments the mode, the baseline and the severity that fails
     */
    private function analyze(Package $package, string $class, array $arguments): bool
    {
        $root = $this->workspace()->root;
        $temporary = $root->path('var/tmp/doctrine-audit');

        if (is_dir($temporary)) {
            Files::removeDirectory($temporary);
        }

        mkdir($temporary, recursive: true);
        $sources = $package->sourceDirectories();
        $command = [\PHP_BINARY, DevTools::resource('doctrine/audit.php'), $root->path('vendor/autoload.php'), $class, $root->dir, ...$arguments, ...([] === $sources ? [$package->path('src')] : $sources)];

        try {
            return $this->runner->run($command, $root->dir, ['TMPDIR' => $temporary])->successful();
        } finally {
            Files::removeDirectory($temporary);
        }
    }
}
