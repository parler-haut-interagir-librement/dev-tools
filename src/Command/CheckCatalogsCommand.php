<?php

declare(strict_types=1);

namespace Phil\DevTools\Command;

use Override;
use Phil\DevTools\Translation\CatalogChecker;
use Phil\DevTools\Workspace\MemberAutoloader;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'check-catalogs', description: 'Checks the translation catalogs of each package as a translator uses them', help: <<<'TXT'
    Reads the catalogs under translations/ of each package — <domain>[+intl-icu].<locale>.php, .yaml, .yml or
    .json — and fails on:

      catalog-unreadable   a catalog that does not load
      catalog-icu          an ICU message that does not compile with the MessageFormatter of intl
      catalog-plural       a plural argument without a category the locale needs for whole numbers, as ICU
                           applies them: one and other in English and in French; =0 is welcome, never required
      catalog-icu-outside  an ICU plural or select in a catalog whose domain is not +intl-icu, printed as it is
      catalog-choice       a message with a pipe, outside ICU, that trans() cannot format with %count% set to 0,
                           1, 2, 1.5 or 1000000: {1}One|]1,Inf[Many has no form for 0
      catalog-keys         a key of a domain the English catalogs hold and the French ones do not, or the reverse,
                           or a domain without its English or its French catalogs

    In a monorepo, the members are checked; PHIL_DEV_PACKAGES, or the packages named, narrow them.
    TXT)]
final class CheckCatalogsCommand extends WorkspaceCommand
{
    #[Override]
    protected function configure(): void
    {
        $this
            ->addArgument('packages', InputArgument::IS_ARRAY, 'The packages to check, by directory or Composer name; all by default')
            ->addFormatOption();
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $report = $this->report($input, $output);
        $output = $report->text;
        $checker = new CatalogChecker();
        /** @var list<string> $names */
        $names = $input->getArgument('packages');
        $workspace = $this->workspace();
        $read = 0;
        $failed = 0;
        // A PHP catalog may name the constants of a class of its package or of another member: their classes load
        // after every other autoloader has had its turn, and only while the catalogs are read.
        $members = MemberAutoloader::forWorkspace($workspace);
        spl_autoload_register($members->loader);

        try {
            foreach ($workspace->targets($names) as $package) {
                [$catalogs, $findings] = $checker->check($package);
                $read += $catalogs;
                $failed += \count($findings);

                if ([] !== $findings) {
                    $output->writeln('== '.('' === $package->relative ? $package->name : $package->relative));
                }

                foreach ($findings as $finding) {
                    $output->writeln((string) $finding);
                    $report->addFinding($package->name, $finding);
                }
            }
        } finally {
            spl_autoload_unregister($members->loader);
        }

        $output->writeln(\sprintf('%d catalog%s checked: %d finding%s.', $read, 1 === $read ? '' : 's', $failed, 1 === $failed ? '' : 's'));

        $report->summarize('catalogs', $read);

        return $report->close(0 === $failed ? self::SUCCESS : self::FAILURE);
    }
}
