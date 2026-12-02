<?php

declare(strict_types=1);

namespace Phil\DevTools\Command;

use Override;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'unused', description: 'Finds the required packages the code never uses', help: <<<'TXT'
    Runs composer-unused, installed in vendor-bin/composer-unused, on the root's composer.json: a package of
    require whose symbols no file of the autoloaded directories uses. It complements composer-dependency-
    analyser, which also finds the symbols used without being required. A package used only through
    configuration is named in the unused.ignore of a manifest. A root whose autoload declares no code, such as
    a monorepo that only develops its members, uses no symbol of PHP, and composer-unused would report the php
    it requires: php is then left out. The members of a monorepo are checked on their own by check-packages.
    A gate, turned off by the root's gates.unused: false.
    TXT)]
final class UnusedCommand extends WorkspaceCommand
{
    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->gateIsOn('unused', $output)) {
            return self::SUCCESS;
        }

        $root = $this->workspace()->root;
        // composer-unused fails on an exclusion that matches no package: php is left out only where it is reported.
        $ignored = $root->autoloads ? [] : ['php' => 'php'];

        foreach ($this->workspace()->analysed() as $package) {
            foreach ($package->manifest->strings('unused', 'ignore') as $name) {
                $ignored[$name] = $name;
            }
        }

        $command = [$this->tool('composer-unused', 'composer-unused'), $root->path('composer.json'), '--no-progress'];

        foreach ($ignored as $name) {
            $command[] = '--excludePackage='.$name;
        }

        return $this->runner->run($command, $root->dir)->exitCode;
    }
}
