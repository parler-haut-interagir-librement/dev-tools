<?php

declare(strict_types=1);

namespace Phil\DevTools\Command;

use Override;
use Phil\DevTools\Files;
use Phil\DevTools\Process\Executables;
use Phil\DevTools\Process\ProcessResult;
use Phil\DevTools\Workspace\LspBundleCopy;
use Phil\DevTools\Workspace\Package;
use Phil\DevTools\Workspace\TestKernels;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'lsp', description: 'Checks each Symfony application and each bundle with the diagnostics of Symfony Language Tools', help: <<<'TXT'
    Runs symfony lsp:check, the diagnostics of Symfony Language Tools through the Symfony CLI, on each Symfony
    application of the workspace — the root and each member whose composer.json type is project and that has a
    bin/console — and on each package with a functional test kernel, tests/Functional/App/TestKernel.php.

    The tool analyses only an application. A bundle is checked from a copy outside the repository, under the system's
    temporary directory: its composer.json requires FrameworkBundle, its vendor/ links to the workspace's, and a
    generated .symfony-lsp.json names the test kernel, in the test environment, under the bundle's path. The copy is
    removed once checked. A kernel that does not boot is checked again from the sources alone (--source-only), with a
    note. A package with a bin/console that is neither an application nor has a test kernel is skipped with a note.

    Every diagnostic code blocks: the codes the tool lists are all given to --fail-on, and no baseline is read. A
    workspace without an application or a test kernel passes. Under GitHub Actions the report uses the github format,
    which annotates the files.

    The tool boots the applications and the test kernels to index what they register at runtime: it runs their code.
    Arguments after -- go to it, such as --source-only.

    A gate, turned off by the root's gates.lsp: false. The Symfony CLI must be on the PATH.
    TXT)]
final class LspCommand extends WorkspaceCommand
{
    /**
     * The exit code of symfony lsp:check when the check is incomplete, such as when the kernel does not boot.
     */
    private const int INCOMPLETE = 12;

    private const string SOURCE_ONLY = '--source-only';

    #[Override]
    protected function configure(): void
    {
        $this->addArgument('arguments', InputArgument::IS_ARRAY, 'More arguments for symfony lsp:check, after --');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->gateIsOn('lsp', $output)) {
            return self::SUCCESS;
        }

        $workspace = $this->workspace();
        $applications = [];
        $bundles = [];

        foreach ($workspace->analysed() as $package) {
            $console = is_file($package->path('bin/console'));

            if ($console && 'project' === $package->type) {
                $applications[] = $package;

                continue;
            }

            if (is_file($package->path(LspBundleCopy::KERNEL))) {
                $kernel = TestKernels::declared(Files::read($package->path(LspBundleCopy::KERNEL)));

                if (null !== $kernel) {
                    $bundles[] = [$package, $kernel];

                    continue;
                }

                $output->writeln(\sprintf('%s: %s declares no kernel: skipped.', $this->name($package), LspBundleCopy::KERNEL));

                continue;
            }

            if ($console) {
                $output->writeln(\sprintf('%s: a %s, not an application: skipped.', $this->name($package), $package->type));
            }
        }

        if ([] === $applications && [] === $bundles) {
            $output->writeln(\sprintf('No Symfony application (bin/console) nor test kernel (%s): nothing to check.', LspBundleCopy::KERNEL));

            return self::SUCCESS;
        }

        $symfony = Executables::fromEnvironment()->find('symfony');

        if (null === $symfony) {
            $output->writeln('<error>The Symfony CLI (symfony) is not on the PATH: install it from https://symfony.com/download.</error>');

            return self::FAILURE;
        }

        $codes = $this->runner->capture([$symfony, 'lsp:check', '--list-codes'], $workspace->root->dir);
        $list = array_filter(array_map(trim(...), explode("\n", $codes->output)), static fn (string $code): bool => 1 === preg_match('/^[a-z_]+\.[a-z_]+\z/', $code));

        if (!$codes->successful() || [] === $list) {
            $output->writeln('<error>symfony lsp:check --list-codes listed no diagnostic code.</error>');

            return self::FAILURE;
        }

        /** @var list<string> $arguments */
        $arguments = $input->getArgument('arguments');
        $format = false !== getenv('GITHUB_ACTIONS') ? 'github' : 'human';
        $check = [$symfony, 'lsp:check', '--format='.$format, '--fail-on='.implode(',', $list)];
        $status = self::SUCCESS;

        foreach ($applications as $application) {
            $output->writeln(\sprintf('== %s', $this->name($application)));

            if (!$this->runner->run([...$check, ...$arguments], $application->dir)->successful()) {
                $status = self::FAILURE;
            }
        }

        // One copy at a time, at the same place: a run interrupted before its removal leaves nothing the next keeps.
        $copies = sys_get_temp_dir().'/phil-dev-lsp-'.hash('xxh128', $workspace->root->dir);

        foreach ($bundles as [$bundle, $kernel]) {
            $output->writeln(\sprintf('== %s, booted by %s', $this->name($bundle), $kernel));

            if (!$this->checkBundle($bundle, $kernel, $copies, [...$check, ...$arguments], $output)->successful()) {
                $status = self::FAILURE;
            }
        }

        return $status;
    }

    /**
     * @param non-empty-list<string> $check
     */
    private function checkBundle(Package $bundle, string $kernel, string $copies, array $check, OutputInterface $output): ProcessResult
    {
        if (is_dir($copies)) {
            Files::removeDirectory($copies);
        }

        $copy = LspBundleCopy::create($bundle, $kernel, $copies, $this->workspace()->root->path('vendor'));
        $command = [...$check, '--workspace='.$copy->workspace, '--config='.$copy->configuration];
        $environment = $this->testEnvironment();

        try {
            $run = $this->runner->run($command, $copy->directory, $environment);

            if (self::INCOMPLETE !== $run->exitCode || \in_array(self::SOURCE_ONLY, $check, true)) {
                return $run;
            }

            $output->writeln(\sprintf('<comment>%s: the test kernel did not boot; checked again from the sources alone (%s).</comment>', $this->name($bundle), self::SOURCE_ONLY));

            return $this->runner->run([...$command, self::SOURCE_ONLY], $copy->directory, $environment);
        } finally {
            $copy->remove();
        }
    }

    private function name(Package $package): string
    {
        return $package->isRoot() ? 'the root' : $package->relative;
    }
}
