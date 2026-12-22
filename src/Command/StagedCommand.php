<?php

declare(strict_types=1);

namespace Phil\DevTools\Command;

use Override;
use Phil\DevTools\Config\Tooling;
use Phil\DevTools\Exception\InvalidManifest;
use Phil\DevTools\Hygiene\StagedHygiene;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'staged', description: 'Runs a fast gate on the staged files, for the pre-commit hook', help: <<<'TXT'
    Runs PHP-CS-Fixer (php-cs-fixer), PHPStan (phpstan) or Twig-CS-Fixer (twig-cs-fixer), installed under
    vendor-bin/, on the files added, copied, modified or renamed in the index: the PHP files for the first two, the
    Twig templates for the third, those under one of the --in-dir directories when any is given. Nothing staged of
    that type passes.

    The names are read from git separated by NUL bytes and handed to the tool as arguments of their own, after --,
    never through a shell: a staged file named with spaces, quotes, a semicolon or a leading dash stays one path.

    PHPStan runs with --memory-limit=1G, its workers too: under the 128 MB a php.ini often sets, a worker crashes.
    The configuration files at the root of a package — phil-dev.php, rector.php, arkitect.php, .php-cs-fixer.dist.php,
    composer-dependency-analyser.php — load the tools' own classes, which PHPStan does not have: like the full
    analysis, it leaves them out. Given only files it leaves out or its configuration excludes (excludePaths), it
    finds nothing to analyse and passes.

    PHPStan reads var/phil-dev/phpstan-staged.neon, which includes the root's configuration — phpstan.neon,
    phpstan.neon.dist or phpstan.dist.neon, the first found — with reportUnmatchedIgnoredErrors off: on part of the
    files, an exception that matches elsewhere, or a type coverage computed on the files analysed, would be reported
    as unneeded. The full analysis still reports them.

    hygiene reads what the index adds to every staged file, whatever its type, and fails on what must never be
    committed: a conflict marker (<<<<<<< or >>>>>>> at the start of a line), anywhere; outside tests/, a file of
    secrets by its name (.env.local, .env.<env>.local, .env.local.php, *.pem, *.key, *.p12, *.pfx, id_rsa and its
    kin), a new .env, and a line holding a private key or a token in one of ten published formats (AWS, GitHub,
    GitLab, Slack, Stripe, Google, npm, OpenAI, Anthropic). A finding names the file, the line and the kind of
    secret, never the secret. --in-dir does not narrow it: a secret is refused wherever it is.

        phil-dev staged php-cs-fixer
        phil-dev staged phpstan --in-dir=packages/
        phil-dev staged hygiene
    TXT)]
final class StagedCommand extends WorkspaceCommand
{
    /**
     * Each tool: its directory under `vendor-bin/`, its binary, its arguments before the files, the extension of the
     * files it reads. PHPStan's memory limit holds for its parallel workers too: under the 128 MB a php.ini often
     * sets, a worker crashes.
     *
     * @var array<string, array{string, string, list<string>, string}>
     */
    public const array TOOLS = [
        'php-cs-fixer' => ['php-cs-fixer', 'php-cs-fixer', ['check', '--diff', '--path-mode=intersection'], 'php'],
        'phpstan' => ['phpstan', 'phpstan', ['analyse', '--no-progress', '--memory-limit=1G'], 'php'],
        'twig-cs-fixer' => ['twig', 'twig-cs-fixer', ['lint', '--no-cache'], 'twig'],
    ];

    /**
     * The configurations PHP-CS-Fixer looks for in the root, in its order.
     *
     * @var list<string>
     */
    private const array PHP_CS_FIXER_CONFIGURATIONS = ['.php-cs-fixer.php', '.php-cs-fixer.dist.php'];

    /**
     * What PHPStan writes, and fails on, when each file it was given is excluded from the analysis.
     */
    private const string NOTHING_TO_ANALYSE = 'No files found to analyse.';

    private const string NOTHING_STAGED_TO_ANALYSE = 'PHPStan excludes every staged PHP file: nothing to analyse.';

    /**
     * The configurations PHPStan looks for in the root when it is given none, in its order.
     *
     * @var list<string>
     */
    private const array PHPSTAN_CONFIGURATIONS = ['phpstan.neon', 'phpstan.neon.dist', 'phpstan.dist.neon'];

    public const string HYGIENE = 'hygiene';

    #[Override]
    protected function configure(): void
    {
        $this
            ->addArgument('tool', InputArgument::REQUIRED, 'php-cs-fixer, phpstan, twig-cs-fixer or hygiene')
            ->addOption('in-dir', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Only the staged files under this directory, relative to the root; repeatable');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $name = $input->getArgument('tool');

        if (self::HYGIENE === $name) {
            return $this->hygiene($output);
        }

        if (!\is_string($name) || !\array_key_exists($name, self::TOOLS)) {
            $output->writeln(\sprintf('<error>Unknown tool %s: php-cs-fixer, phpstan, twig-cs-fixer or hygiene.</error>', \is_string($name) ? OutputFormatter::escape($name) : ''));

            return self::INVALID;
        }

        [$directory, $binary, $arguments, $extension] = self::TOOLS[$name];
        /** @var list<string> $directories */
        $directories = $input->getOption('in-dir');
        $files = $this->stagedFiles($extension, $directories);

        if ([] === $files) {
            $output->writeln(\sprintf('No staged .%s file: nothing to check.', $extension));

            return self::SUCCESS;
        }

        $root = $this->workspace()->root->dir;
        $command = [$this->tool($directory, $binary), ...$arguments];

        if ('php-cs-fixer' === $name) {
            $command = [...$command, ...$this->phpCsFixerOptions($root)];
        }

        if ('phpstan' !== $name) {
            return $this->runner->run([...$command, '--', ...$files], $root)->exitCode;
        }

        // The configuration files of the packages load the tools' own classes, which PHPStan does not have: the full
        // analysis leaves them out, and so does this one, as PHPStan would analyse every file it is given.
        $tooling = new Tooling($this->workspace());
        $files = array_filter($files, fn (string $file): bool => !$tooling->isConfigurationFile($this->workspace()->root->path($file)));

        if ([] === $files) {
            $output->writeln(self::NOTHING_STAGED_TO_ANALYSE);

            return self::SUCCESS;
        }

        $command = [...$command, '--configuration='.$this->partialAnalysisConfiguration($root), $output->isDecorated() ? '--ansi' : '--no-ansi', '--', ...$files];

        // PHPStan's error output is read, to tell an empty analysis from a failed one.
        $result = $this->runner->capture($command, $root, withErrors: true);

        if (!$result->successful() && str_contains($result->output, self::NOTHING_TO_ANALYSE)) {
            $output->writeln(self::NOTHING_STAGED_TO_ANALYSE);

            return self::SUCCESS;
        }

        $output->write($result->output, false, OutputInterface::OUTPUT_RAW);

        return $result->exitCode;
    }

    /**
     * PHP-CS-Fixer requires its configuration when it is given several paths.
     *
     * @return list<string>
     */
    private function phpCsFixerOptions(string $root): array
    {
        foreach (self::PHP_CS_FIXER_CONFIGURATIONS as $file) {
            if (is_file($root.'/'.$file)) {
                return ['--config='.$root.'/'.$file];
            }
        }

        return [];
    }

    /**
     * The root's PHPStan configuration with `reportUnmatchedIgnoredErrors` off, which the including file sets over
     * the included one. An exception that sets `reportUnmatched` itself keeps its own setting.
     */
    private function partialAnalysisConfiguration(string $root): string
    {
        $includes = '';

        foreach (self::PHPSTAN_CONFIGURATIONS as $file) {
            if (is_file($root.'/'.$file)) {
                // A NEON string in double quotes reads the escapes of JSON.
                $includes = "includes:\n    - ".json_encode($root.'/'.$file, \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR)."\n\n";

                break;
            }
        }

        return $this->generate('phpstan-staged.neon', "# Generated by phil-dev staged for the pre-commit hook. Do not edit.\n"
            .$includes."parameters:\n    reportUnmatchedIgnoredErrors: false\n");
    }

    /**
     * Fails on the conflict markers, the files of secrets and the keys the index adds; see {@see StagedHygiene}.
     */
    private function hygiene(OutputInterface $output): int
    {
        $files = $this->staged('ACMR');

        if ([] === $files) {
            $output->writeln('Nothing staged: nothing to check.');

            return self::SUCCESS;
        }

        // Without context, colour, external diff or text conversion, the patch holds the index's own added lines, one
        // block per file in the order of the list above.
        $patch = $this->runner->capture(['git', 'diff', '--cached', '--no-color', '--no-ext-diff', '--no-textconv', '--unified=0', '--diff-filter=ACMR'], $this->workspace()->root->dir);
        $findings = StagedHygiene::findings($files, $this->staged('A'), $patch->output);

        $findings = [...$findings, ...$this->oversized($files)];

        if ([] === $findings) {
            $output->writeln(\sprintf('%d staged files: no conflict marker, file of secrets or key.', \count($files)));

            return self::SUCCESS;
        }

        foreach ($findings as $finding) {
            $output->writeln(OutputFormatter::escape($finding));
        }

        $output->writeln('<error>Take these out of the commit: a key that reached a commit is to be revoked, not only removed.</error>');

        return self::FAILURE;
    }

    /**
     * The staged files heavier in the index than the root's `hygiene.maxFileSize`; none without it.
     *
     * @param non-empty-list<string> $files
     *
     * @return list<string>
     */
    private function oversized(array $files): array
    {
        $root = $this->workspace()->root;
        $limit = $root->manifest->get('hygiene', 'maxFileSize');

        if (null === $limit) {
            return [];
        }

        if (!\is_string($limit) || 1 !== preg_match('/^[1-9]\d{0,8}[KMG]?$/D', $limit)) {
            throw new InvalidManifest('hygiene.maxFileSize is a size such as 500K, 2M or 1G.');
        }

        $bytes = ini_parse_quantity($limit);
        $findings = [];

        // In batches: the names of a large commit would outgrow the command line.
        foreach (array_chunk($files, 500) as $batch) {
            $listed = $this->runner->capture(['git', '--literal-pathspecs', 'ls-files', '-z', '--format=%(objectsize) %(path)', '--', ...$batch], $root->dir);

            if (!$listed->successful()) {
                throw new InvalidManifest('hygiene.maxFileSize needs git 2.38 or later, which lists the size of the staged files.');
            }

            foreach (explode("\0", $listed->output, -1) as $line) {
                [$size, $file] = explode(' ', $line, 2);

                if ($size > $bytes) {
                    $findings[] = \sprintf('%s: %s bytes, over the %s of hygiene.maxFileSize.', $file, $size, $limit);
                }
            }
        }

        return $findings;
    }

    /**
     * The staged files with the extension, under one of the directories when any is given.
     *
     * @param list<string> $directories
     *
     * @return list<string>
     */
    private function stagedFiles(string $extension, array $directories): array
    {
        $prefixes = array_map(static fn (string $directory): string => rtrim($directory, '/').'/', $directories);
        $files = [];

        foreach ($this->staged('ACMR') as $file) {
            if (!str_ends_with($file, '.'.$extension)) {
                continue;
            }

            if ([] === $prefixes || array_any($prefixes, static fn (string $prefix): bool => str_starts_with($file, $prefix))) {
                $files[] = $file;
            }
        }

        return $files;
    }

    /**
     * The staged files of the statuses of git's --diff-filter, such as ACMR for added, copied, modified or renamed,
     * as git names them relative to the root, in its order: read separated by NUL bytes, whatever their names hold.
     *
     * @return list<string>
     */
    private function staged(string $statuses): array
    {
        $listed = $this->runner->capture(['git', 'diff', '--cached', '--name-only', '-z', '--diff-filter='.$statuses], $this->workspace()->root->dir);

        // Each name ends with its NUL byte: the negative limit drops what follows the last one, nothing.
        return explode("\0", $listed->output, -1);
    }
}
