<?php

declare(strict_types=1);

namespace Phil\DevTools\Command;

use FilesystemIterator;
use Override;
use Phil\DevTools\Conventions\ConfigurationConventions;
use Phil\DevTools\Conventions\DoctrineMapping;
use Phil\DevTools\Files;
use Phil\DevTools\Matrix\Matrix;
use Phil\DevTools\Process\WorkingCopy;
use Phil\DevTools\Report\Report;
use Phil\DevTools\Report\Severity;
use Phil\DevTools\Services\TestDatabases;
use Phil\DevTools\Services\TestServices;
use Phil\DevTools\Split\ArchiveRules;
use Phil\DevTools\Split\SecurityFiles;
use Phil\DevTools\Testing\FreePort;
use Phil\DevTools\Workspace\BranchAlias;
use Phil\DevTools\Workspace\Package;
use Phil\DevTools\Workspace\Workspace;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'check-packages', description: 'Installs each package on its own, then checks its dependencies and runs its tests', help: <<<'TXT'
    The quality checks of a monorepo cover the code of its packages, not their composer.json: the root
    installs its own dependencies, which hide a require a package forgot. This command copies each package
    to a new directory, installs it on its own, then runs composer-dependency-analyser with the package's
    configuration and its tests without the root's configuration — what the first project that installs it
    will see.

    The packages of the monorepo are found on no public repository until they are published: the copy
    gets a path repository on each glob of the root's packages, copied rather than linked, as a vcs
    repository would once the package has moved, each at the branch its branch alias names (dev-main), whatever
    branch the checkout is on. The root's other path repositories — a neighbouring monorepo, a package beside the
    root — are given to the copy too, with their URL made absolute, copied as well. It needs the network for
    everything else. The tests of each copy run with TMPDIR
    inside the copy, and with PHIL_DEV_BROWSER_PORT and PHIL_DEV_DRIVER_PORT set to ports found free, which
    a browser suite reads through FreePort for its web server and its driver. COMPOSER_ROOT_VERSION is the
    package's branch alias, so that a sibling it requires for its tests may require it back.

    A permanent PHIL_TEST_MYSQL_URL or PHIL_TEST_POSTGRESQL_URL, one that names phil_test itself, gives each copy
    a database of its own on that server, phil_test_ followed by the package's name and a hash, created on the
    servers of phil-dev services before its tests: two packages never drop each other's tables. A URL that names
    another database is passed on as set.

    In a monorepo, each constraint the root's require or require-dev puts on a member must accept the member's
    branch alias (^0.9@dev for 0.9.x-dev): a root left at ^0.8@dev after the alias moved fails the member. A
    constraint the command cannot read (dev-main, a hyphen range) is left to Composer.

    The polyfills of the running PHP version and of the earlier ones, symfony/polyfill-php86 on PHP 8.6,
    polyfill nothing there, so composer-dependency-analyser would find them unused, though the package requires
    them for the versions before: a configuration written in the copy wraps the package's own and ignores that
    error for them.

    The archive Composer would make of each package must keep what it needs: the paths its autoload and
    autoload-dev name — the tests autoload-dev points to ship with the code — and its LICENSE and README.md. A
    path its .gitattributes marks export-ignore, or its archive.exclude names, fails the package.

    It also warns, without failing, about a package without a SECURITY.md, or whose README shows no security badge
    (phil-dev split --security-files adds both), and about a bundle configuration that strays from the conventions
    check-config reports.

    A Doctrine mapping shipped as a file (*.orm.xml, *.orm.yml, *.orm.yaml, *.dcm.xml) is a warning too: entities
    and embeddable classes are mapped by PHP attributes. --strict-mapping makes each one a failure.

    With --format=json, each failure is an error and each warning a warning; the output of Composer, of the analyser
    and of the tests goes to the error output.
    TXT)]
final class CheckPackagesCommand extends WorkspaceCommand
{
    /** @var list<string> */
    private const array LEFT_OUT = ['vendor', 'var', 'composer.lock', '.phpunit.cache', '.php-cs-fixer.cache'];

    #[Override]
    protected function configure(): void
    {
        $this
            ->addArgument('packages', InputArgument::IS_ARRAY, 'The packages to check, by directory or Composer name; all by default')
            ->addOption('keep', null, InputOption::VALUE_NONE, 'Keep each temporary copy, to look into a failure')
            ->addOption('symfony', null, InputOption::VALUE_REQUIRED, 'Install each package with a Symfony version of the matrix, "floor" or "next"')
            ->addOption('strict-mapping', null, InputOption::VALUE_NONE, 'Fail a package that ships a Doctrine mapping as XML or YAML, instead of warning')
            ->addFormatOption();
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $report = $this->report($input, $output);
        $output = $report->text;
        $workspace = $this->workspace();
        /** @var list<string> $names */
        $names = $input->getArgument('packages');
        $analyser = $workspace->root->path('vendor/bin/composer-dependency-analyser');
        /** @var list<array{string, string, string}> $failures the rule, the package and what failed */
        $failures = [];
        $symfony = $input->getOption('symfony');
        $matrix = Matrix::load();
        $target = \is_string($symfony) ? $matrix->find('symfony', $symfony)->version : null;
        $floor = $matrix->floor('symfony')->version;
        $repositories = $this->repositorySteps($workspace);
        $conventions = new ConfigurationConventions();
        $mapping = new DoctrineMapping();
        $strictMapping = true === $input->getOption('strict-mapping');
        // The workspace has read it as an object. A package on its own is its root, and never requires itself.
        /** @var array<mixed> $root */
        $root = json_decode(Files::read($workspace->root->path('composer.json')), true);

        foreach ($workspace->targets($names) as $package) {
            $output->writeln('== '.$package->name);

            array_push($failures, ...$this->warn($package, $report, $conventions, $mapping, $strictMapping));

            $composer = json_decode(Files::read($package->path('composer.json')), true);
            $composer = \is_array($composer) ? $composer : [];

            array_push($failures, ...$this->manifestFailures($package, $composer, $root));

            $copy = WorkingCopy::reserve();
            $work = $copy->directory;
            $keep = true === $input->getOption('keep');

            try {
                $this->copy($package, $work);

                if (null !== $target) {
                    $this->requireSymfony($work.'/composer.json', $floor, $target);
                }

                $steps = $repositories;
                $steps[] = ['composer', 'install', '--no-interaction', '--no-progress', '--quiet'];
                $steps[] = [\PHP_BINARY, $analyser, ...$this->analyserOptions($composer, $work)];
                // A package's own PHPUnit configuration when it has one, else every test under tests/.
                $steps[] = [] === array_filter(['phpunit.xml', 'phpunit.dist.xml', 'phpunit.xml.dist'], static fn (string $file): bool => is_file($work.'/'.$file))
                    ? ['vendor/bin/phpunit', '--no-configuration', 'tests']
                    : ['vendor/bin/phpunit'];
                // The test kernels of the copy keep their cache in it, never beside those of another checkout; a browser suite
                // starts its servers on ports found free, never on those of a suite running beside it.
                [$serverPort, $driverPort] = FreePort::several(2);
                $environment = [
                    'TMPDIR' => $work.'/var/tmp',
                    FreePort::SERVER_VARIABLE => (string) $serverPort,
                    FreePort::DRIVER_VARIABLE => (string) $driverPort,
                    ...$this->rootVersion($composer),
                ];
                mkdir($environment['TMPDIR'], recursive: true);
                [$databases, $created] = $this->packageDatabases($workspace, $package);
                $environment = [...$environment, ...$databases];
                array_push($failures, ...array_map(static fn (string $failure): array => ['test-database', $package->name, $failure], $created));
                $failed = [] === $created ? $this->firstFailedStep($steps, $work, $environment) : null;

                if (null !== $failed) {
                    $failures[] = ['step-failed', $package->name, $failed.' failed'];
                }
            } finally {
                $keep ? $copy->keep() : $copy->remove();
            }

            if ($keep) {
                $output->writeln('   kept in '.$work);
            }
        }

        if ([] === $failures) {
            $output->writeln('Every package installs and passes on its own.');

            return $report->close(self::SUCCESS);
        }

        foreach ($failures as [$rule, $name, $failure]) {
            $output->writeln($name.': '.$failure);
            $report->add(Severity::Error, $rule, $failure, $name);
        }

        return $report->close(self::FAILURE);
    }

    /**
     * Runs the steps in the copy up to the first that fails, named by its first two words; null when all pass.
     *
     * @param list<non-empty-list<string>> $steps
     * @param array<string, string>        $environment
     */
    private function firstFailedStep(array $steps, string $work, array $environment): ?string
    {
        foreach ($steps as $step) {
            if (!$this->runner->run($step, $work, $environment)->successful()) {
                return implode(' ', \array_slice($step, 0, 2));
            }
        }

        return null;
    }

    /**
     * What fails the package before it is installed: its archive, and the root's constraints on it.
     *
     * @param array<mixed> $composer
     * @param array<mixed> $root
     *
     * @return list<array{string, string, string}> rule, package, problem
     */
    private function manifestFailures(Package $package, array $composer, array $root): array
    {
        $failures = [];

        foreach (ArchiveRules::of($package->dir, $composer)->missing($package->dir, $composer) as $missing) {
            $failures[] = ['archive', $package->name, $missing];
        }

        foreach ($this->rootConstraintsRefusingTheAlias($root, $package->name, $composer) as $refusal) {
            $failures[] = ['root-constraint', $package->name, $refusal];
        }

        return $failures;
    }

    /**
     * The URLs of the package's own databases, for each permanent URL of the environment, and what failed when they
     * were created.
     *
     * @return array{array<string, string>, list<string>}
     */
    private function packageDatabases(Workspace $workspace, Package $package): array
    {
        $database = TestServices::packageDatabase((string) realpath($workspace->root->dir), $package->name);
        $urls = [];
        $servers = [];

        foreach (TestServices::SQL_SERVERS as $variable => $server) {
            $url = getenv($variable);

            if (\is_string($url) && TestServices::isPermanent($url)) {
                $urls[$variable] = TestServices::withDatabase($url, $database);
                $servers[] = $server;
            }
        }

        $failures = new TestDatabases($this->runner, $workspace->root->dir)->create($database, $servers);

        return [$urls, $failures];
    }

    /**
     * The `composer config` commands that give a copy the path repositories of a monorepo: one on each glob of its
     * members, each member at its `dev-main` branch, then one on each other path repository of the root.
     *
     * @return list<non-empty-list<string>>
     */
    private function repositorySteps(Workspace $workspace): array
    {
        if (!$workspace->isMonorepo()) {
            return [];
        }

        $steps = [];
        $versions = $this->siblingVersions($workspace);

        foreach ($workspace->packageGlobs() as $index => $glob) {
            $repository = json_encode(['type' => 'path', 'url' => $workspace->root->path($glob), 'options' => ['symlink' => false, 'versions' => $versions]], \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR);
            $steps[] = ['composer', 'config', 'repositories.siblings'.$index, $repository];
        }

        foreach ($workspace->neighbourRepositories() as $index => $url) {
            $repository = json_encode(['type' => 'path', 'url' => $url, 'options' => ['symlink' => false]], \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR);
            $steps[] = ['composer', 'config', 'repositories.neighbours'.$index, $repository];
        }

        return $steps;
    }

    /**
     * The version each member is installed at from the path repositories: its `dev-main` branch, which its branch
     * alias (`0.1.x-dev`) applies to. Composer would otherwise read the branch the checkout is on — `dev-b/topic` in a
     * worktree — which no alias covers, and no `^0.1@dev` of a sibling accepts.
     *
     * @return array<string, string>
     */
    private function siblingVersions(Workspace $workspace): array
    {
        $versions = [];

        foreach ($workspace->members as $member) {
            $composer = json_decode(Files::read($member->path('composer.json')), true);
            $extra = \is_array($composer) ? $composer['extra'] ?? null : null;
            $aliases = \is_array($extra) ? $extra['branch-alias'] ?? null : null;
            $branch = \is_array($aliases) ? array_key_first($aliases) : null;
            $versions[$member->name] = \is_string($branch) && str_starts_with($branch, 'dev-') ? $branch : 'dev-main';
        }

        return $versions;
    }

    /**
     * The copy has no git to tell its version, so Composer would take it for 1.0.0: a sibling it requires for its tests,
     * which requires it back (`^0.1@dev`), would find no version of it. Its branch alias (`0.1.x-dev`) is its version.
     *
     * @param array<mixed> $composer
     *
     * @return array<string, string>
     */
    private function rootVersion(array $composer): array
    {
        $alias = $this->branchAlias($composer);

        return null === $alias ? [] : ['COMPOSER_ROOT_VERSION' => $alias];
    }

    /**
     * @param array<mixed> $composer
     */
    private function branchAlias(array $composer): ?string
    {
        $extra = $composer['extra'] ?? null;
        $aliases = \is_array($extra) ? $extra['branch-alias'] ?? null : null;
        $alias = \is_array($aliases) ? reset($aliases) : null;

        return \is_string($alias) ? $alias : null;
    }

    /**
     * The constraints of the root's require and require-dev on a member that refuse its branch alias. The root's
     * require-dev counts as much as its require: the sibling packages the root installs for the tests sit there.
     *
     * @param array<mixed> $root
     * @param array<mixed> $composer the member's
     *
     * @return list<string>
     */
    private function rootConstraintsRefusingTheAlias(array $root, string $name, array $composer): array
    {
        $alias = BranchAlias::parse($this->branchAlias($composer) ?? '');

        if (!$alias instanceof BranchAlias) {
            return [];
        }

        $failures = [];

        foreach (['require', 'require-dev'] as $section) {
            $constraint = \is_array($root[$section] ?? null) ? $root[$section][$name] ?? null : null;

            if (\is_string($constraint) && false === $alias->satisfies($constraint)) {
                $failures[] = \sprintf("the root's %s asks for %s, which its branch alias %s does not satisfy", $section, $constraint, $alias->alias);
            }
        }

        return $failures;
    }

    /**
     * Pins the Symfony packages a package requires at the floor (`^8.2`) to the version given (`8.3.*`), in the copy,
     * and lets the release candidates of that version in.
     */
    private function requireSymfony(string $file, string $floor, string $target): void
    {
        $composer = json_decode(Files::read($file), true, flags: \JSON_THROW_ON_ERROR);

        if (!\is_array($composer)) {
            return;
        }

        foreach (['require', 'require-dev'] as $section) {
            $requires = $composer[$section] ?? null;

            if (!\is_array($requires)) {
                continue;
            }

            foreach ($requires as $name => $constraint) {
                if (\is_string($name) && \is_string($constraint) && str_starts_with($name, 'symfony/') && str_contains($constraint, $floor)) {
                    $requires[$name] = $target.'.*';
                }
            }

            $composer[$section] = $requires;
        }

        $composer['minimum-stability'] = 'dev';
        $composer['prefer-stable'] = true;
        file_put_contents($file, json_encode($composer, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR));
    }

    /**
     * The `require` of a package that names a polyfill of PHP `$versionId` or earlier: on that version, its functions
     * and classes are PHP's own, and composer-dependency-analyser finds it unused.
     *
     * @return list<string>
     */
    private function idlePolyfills(mixed $requires, int $versionId): array
    {
        $idle = [];

        foreach (\is_array($requires) ? array_keys($requires) : [] as $name) {
            if (\is_string($name) && 1 === preg_match('{^symfony/polyfill-php([1-9])(\d)$}D', $name, $match) && $match[1] * 10000 + $match[2] * 100 <= $versionId) {
                $idle[] = $name;
            }
        }

        sort($idle);

        return $idle;
    }

    /**
     * The options of composer-dependency-analyser for a copy: none, or a configuration that loads the package's own
     * (or the default one) and ignores the polyfills that polyfill nothing on the running PHP.
     *
     * @param array<mixed> $composer
     *
     * @return list<string>
     */
    private function analyserOptions(array $composer, string $work): array
    {
        $polyfills = $this->idlePolyfills($composer['require'] ?? null, \PHP_VERSION_ID);

        if ([] === $polyfills) {
            return [];
        }

        $directory = $work.'/var/phil-dev';

        if (!is_dir($directory)) {
            mkdir($directory, recursive: true);
        }

        $file = $directory.'/composer-dependency-analyser.php';
        file_put_contents($file, \sprintf(<<<'PHP_WRAP'
            <?php

            declare(strict_types=1);

            use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
            use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

            // Written by phil-dev check-packages: these polyfills polyfill nothing on PHP %s, which runs the analysis.
            $own = __DIR__.'/../../composer-dependency-analyser.php';
            $configuration = is_file($own) ? require $own : new Configuration();

            return $configuration->ignoreErrorsOnPackages(%s, [ErrorType::UNUSED_DEPENDENCY]);

            PHP_WRAP, \PHP_MAJOR_VERSION.'.'.\PHP_MINOR_VERSION, "['".implode("', '", $polyfills)."']"));

        return ['--config='.$file];
    }

    /**
     * Writes the warnings of a package: what its split repository would lack, its configuration's conventions, and its
     * Doctrine mapping files, which fail it instead under `--strict-mapping`.
     *
     * @return list<array{string, string, string}> the failures: rule, package, problem
     */
    private function warn(Package $package, Report $report, ConfigurationConventions $conventions, DoctrineMapping $mapping, bool $strictMapping): array
    {
        $failures = [];

        foreach ($this->securityWarnings($package) as $warning) {
            $this->warning($report, 'security-files', $package, $warning);
        }

        foreach ($conventions->check($package) as $warning) {
            $this->warning($report, 'config-convention', $package, $warning);
        }

        foreach ($mapping->files($package) as $file) {
            $problem = $file.' maps entities in a file: map them by PHP attributes (#[ORM\\Entity], #[ORM\\Embeddable]).';

            if ($strictMapping) {
                $failures[] = ['doctrine-mapping-file', $package->name, $problem];
            } else {
                $this->warning($report, 'doctrine-mapping-file', $package, $problem, $file);
            }
        }

        return $failures;
    }

    private function warning(Report $report, string $rule, Package $package, string $warning, ?string $file = null): void
    {
        $report->text->writeln('   warning: '.$warning);
        $report->add(Severity::Warning, $rule, $warning, $package->name, $file);
    }

    /**
     * What the package misses of what a split repository shows of its security: its policy, and the badge of its README.
     *
     * @return list<string>
     */
    private function securityWarnings(Package $package): array
    {
        $warnings = [];

        if (!is_file($package->path('SECURITY.md'))) {
            $warnings[] = 'no SECURITY.md (phil-dev split --security-files adds it).';
        }

        $readme = $package->path('README.md');

        if (is_file($readme) && !SecurityFiles::hasBadge(Files::read($readme))) {
            $warnings[] = 'README.md shows no security badge (phil-dev split --security-files adds it).';
        }

        return $warnings;
    }

    /**
     * Copies the package, leaving out what an installation writes at its root.
     */
    private function copy(Package $package, string $target): void
    {
        mkdir($target);
        $filter = new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($package->dir, FilesystemIterator::SKIP_DOTS),
            static fn (SplFileInfo $item): bool => $item->getPath() !== $package->dir || !\in_array($item->getFilename(), self::LEFT_OUT, true),
        );
        $iterator = new RecursiveIteratorIterator($filter, RecursiveIteratorIterator::SELF_FIRST);

        /** @var SplFileInfo $item */
        foreach ($iterator as $item) {
            $path = $target.substr($item->getPathname(), \strlen($package->dir));
            $item->isDir() ? mkdir($path) : copy($item->getPathname(), $path);
        }
    }
}
