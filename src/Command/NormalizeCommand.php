<?php

declare(strict_types=1);

namespace Phil\DevTools\Command;

use Override;
use Phil\DevTools\DevTools;
use Phil\DevTools\Workspace\Package;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'normalize', description: 'Checks, or fixes, that every composer.json is normalized', help: <<<'TXT'
    Runs the normalizer of ergebnis/composer-normalize, installed in vendor-bin/composer-normalize, on the
    composer.json of the root and of each member analysed: the order of the keys and of the packages, the
    indentation. Without --fix it only shows the difference and fails on it. The lock files are left alone.
    Every file goes through a single PHP process when vendor-bin/composer-normalize also requires
    composer/semver; otherwise Composer runs the plugin once per file, without interaction, so it never waits on
    its standard input.
    A gate, turned off by the root's gates.normalize: false.
    TXT)]
final class NormalizeCommand extends WorkspaceCommand
{
    /**
     * Run under the autoloader of vendor-bin/composer-normalize, it normalizes every file it is given.
     */
    public const string SCRIPT = 'resources/normalize/composer-json.php';

    #[Override]
    protected function configure(): void
    {
        $this->addOption('fix', null, InputOption::VALUE_NONE, 'Normalize the files instead of checking them');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->gateIsOn('normalize', $output)) {
            return self::SUCCESS;
        }

        $root = $this->workspace()->root;
        $fix = true === $input->getOption('fix');
        $tool = $root->path('vendor-bin/composer-normalize');
        $files = array_map(static fn (Package $package): string => $package->path('composer.json'), $this->workspace()->analysed());

        // The normalizer of the Composer schema needs composer/semver, which the plugin borrows from Composer itself.
        if (is_dir($tool.'/vendor/composer/semver')) {
            $command = [\PHP_BINARY, DevTools::directory().'/'.self::SCRIPT, $tool.'/vendor/autoload.php', $fix ? '--fix' : '--check', ...$files];

            return $this->runner->run($command, $root->dir)->successful() ? self::SUCCESS : self::FAILURE;
        }

        $status = self::SUCCESS;

        foreach ($files as $file) {
            $command = [
                ...$this->composer(),
                '--working-dir='.$tool,
                'normalize',
                // Composer reads its questions from stdin, which a script or an agent may hold open and never close.
                '--no-interaction',
                '--no-check-lock',
                '--no-update-lock',
                '--indent-size=4',
                '--indent-style=space',
                ...($fix ? [] : ['--dry-run', '--diff']),
                $file,
            ];

            if (!$this->runner->run($command, $root->dir)->successful()) {
                $status = self::FAILURE;
            }
        }

        return $status;
    }
}
