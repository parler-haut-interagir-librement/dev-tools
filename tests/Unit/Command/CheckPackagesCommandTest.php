<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Command;

use Phil\DevTools\Command\CheckPackagesCommand;
use Phil\DevTools\Exception\InvalidManifest;
use Phil\DevTools\Matrix\Matrix;
use Phil\DevTools\Process\ProcessResult;
use Phil\DevTools\Services\TestServices;
use Phil\DevTools\Split\SecurityFiles;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use RuntimeException;
use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;

#[CoversClass(CheckPackagesCommand::class)]
final class CheckPackagesCommandTest extends CommandTestCase
{
    public function testEachMemberIsInstalledOnItsOwn(): void
    {
        $root = $this->fixture('monorepo');
        $this->put($root.'/packages/slug/vendor/autoload.php', '');
        $this->put($root.'/packages/slug/composer.lock', '{}');
        $this->put($root.'/packages/slug-bundle/composer.json', '{"name": "phil/slug-bundle", "extra": {"branch-alias": {"dev-trunk": "1.0.x-dev"}}}');
        $this->put($root.'/packages/tilttek-dice/composer.json', '{"name": "tilttek/dice", "extra": {"branch-alias": {"0.1": "0.1.x-dev"}}}');
        $this->put($root.'/packages/slug/SECURITY.md', '# Security Policy');
        $tester = $this->tester($root, 'check-packages');

        self::assertSame(0, $tester->execute(['packages' => ['slug']]));
        self::assertSame("== phil/slug\nEvery package installs and passes on its own.\n", $tester->getDisplay());

        $versions = ['phil/slug' => 'dev-main', 'phil/slug-bundle' => 'dev-trunk', 'tilttek/dice' => 'dev-main'];
        $repository = json_encode(['type' => 'path', 'url' => $root.'/packages/*', 'options' => ['symlink' => false, 'versions' => $versions]], \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR);
        self::assertSame([
            'composer config repositories.siblings0 '.$repository,
            'composer install --no-interaction --no-progress --quiet',
            \PHP_BINARY.' '.$root.'/vendor/bin/composer-dependency-analyser',
            'vendor/bin/phpunit --no-configuration tests',
        ], $this->runner->commands());

        $work = $this->runner->runs[0]['directory'];
        self::assertStringStartsWith('phil-dev-copy-', basename($work));
        $environment = $this->runner->runs[3]['environment'];
        self::assertSame(['TMPDIR', 'PHIL_DEV_BROWSER_PORT', 'PHIL_DEV_DRIVER_PORT'], array_keys($environment));
        self::assertSame($work.'/var/tmp', $environment['TMPDIR']);
        self::assertMatchesRegularExpression('/^[1-9]\d*$/', $environment['PHIL_DEV_BROWSER_PORT']);
        self::assertMatchesRegularExpression('/^[1-9]\d*$/', $environment['PHIL_DEV_DRIVER_PORT']);
        self::assertNotSame($environment['PHIL_DEV_BROWSER_PORT'], $environment['PHIL_DEV_DRIVER_PORT']);
        self::assertNotSame('9191', $environment['PHIL_DEV_BROWSER_PORT']);
        self::assertSame($this->runner->runs[0]['environment'], $this->runner->runs[3]['environment']);
        self::assertDirectoryDoesNotExist($work);
    }

    /**
     * @return iterable<string, array{string, array<string, string>}>
     */
    public static function rootVersions(): iterable
    {
        yield 'the branch alias' => ['{"name": "phil/slug", "extra": {"branch-alias": {"dev-main": "0.3.x-dev", "dev-next": "1.0.x-dev"}}}', ['COMPOSER_ROOT_VERSION' => '0.3.x-dev']];
        yield 'no branch alias' => ['{"name": "phil/slug", "extra": {"symfony": {"require": "8.2.*"}}}', []];
        yield 'an alias that is no version' => ['{"name": "phil/slug", "extra": {"branch-alias": {"dev-main": ["0.3.x-dev"]}}}', []];
        yield 'extra that is no object' => ['{"name": "phil/slug", "extra": "none"}', []];
    }

    /**
     * @param array<string, string> $expected
     */
    #[DataProvider('rootVersions')]
    public function testTheCopyIsInstalledAtItsBranchAlias(string $composer, array $expected): void
    {
        $root = $this->fixture('monorepo');
        $this->put($root.'/packages/slug/composer.json', $composer);

        self::assertSame(0, $this->tester($root, 'check-packages')->execute(['packages' => ['slug']]));

        $environment = $this->runner->runs[1]['environment'];
        self::assertSame($expected, array_diff_key($environment, array_flip(['TMPDIR', 'PHIL_DEV_BROWSER_PORT', 'PHIL_DEV_DRIVER_PORT'])));
    }

    public function testThePolyfillsOfTheRunningPhpAreExpectedUnused(): void
    {
        $root = $this->fixture('monorepo');
        $current = 'symfony/polyfill-php'.\PHP_MAJOR_VERSION.\PHP_MINOR_VERSION;
        $this->put($root.'/packages/slug/composer.json', json_encode(['name' => 'phil/slug', 'require' => [
            'php' => '>=8.5',
            'symfony/polyfill-php99' => '^1.33',
            $current => '^1.33',
            'symfony/polyfill-php80' => '^1.33',
            'symfony/polyfill-mbstring' => '^1.33',
        ]], \JSON_THROW_ON_ERROR));
        $this->put($root.'/packages/slug/composer-dependency-analyser.php', "<?php\n\nreturn new ShipMonk\\ComposerDependencyAnalyser\\Config\\Configuration();\n");

        self::assertSame(0, $this->tester($root, 'check-packages')->execute(['packages' => ['slug'], '--keep' => true]));

        $work = $this->runner->runs[0]['directory'];
        $configuration = $work.'/var/phil-dev/composer-dependency-analyser.php';
        self::assertSame(\PHP_BINARY.' '.$root.'/vendor/bin/composer-dependency-analyser --config='.$configuration, $this->runner->commands()[2]);
        $written = (string) file_get_contents($configuration);
        self::assertStringContainsString("ignoreErrorsOnPackages(['symfony/polyfill-php80', '".$current."'], [ErrorType::UNUSED_DEPENDENCY])", $written);
        self::assertStringContainsString('polyfill nothing on PHP '.\PHP_MAJOR_VERSION.'.'.\PHP_MINOR_VERSION.',', $written);
        self::assertStringContainsString("__DIR__.'/../../composer-dependency-analyser.php'", $written);
        self::assertFileExists($work.'/composer-dependency-analyser.php');
        self::assertInstanceOf(Configuration::class, require $configuration);

        $this->adopt($work);
    }

    /**
     * @return iterable<string, array{array<mixed>, int, list<string>}>
     */
    public static function idlePolyfills(): iterable
    {
        $all = ['symfony/polyfill-php86' => '^1.33', 'symfony/polyfill-php85' => '^1.33', 'symfony/polyfill-php90' => '^1.33', 'symfony/polyfill-mbstring' => '^1.33', 3 => 'x'];

        yield 'the last release before a version' => [$all, 80599, ['symfony/polyfill-php85']];
        yield 'the first release of a version' => [$all, 80600, ['symfony/polyfill-php85', 'symfony/polyfill-php86']];
        yield 'an earlier major version' => [$all, 79999, []];
        yield 'nothing required' => [[], 80600, []];
    }

    /**
     * @param array<mixed> $requires
     * @param list<string> $expected
     */
    #[DataProvider('idlePolyfills')]
    public function testAPolyfillIsIdleFromTheFirstReleaseOfItsVersion(array $requires, int $versionId, array $expected): void
    {
        $idle = new ReflectionMethod(CheckPackagesCommand::class, 'idlePolyfills')->invoke(new CheckPackagesCommand($this->temporaryDirectory()), $requires, $versionId);

        self::assertSame($expected, $idle);
    }

    public function testWithoutAnIdlePolyfillTheAnalyserReadsThePackagesOwnConfiguration(): void
    {
        $root = $this->fixture('monorepo');
        $this->put($root.'/packages/slug/composer.json', '{"name": "phil/slug", "require": {"symfony/polyfill-php99": "^1.33", "symfony/polyfill-php8": "^1.0"}}');

        self::assertSame(0, $this->tester($root, 'check-packages')->execute(['packages' => ['slug']]));
        self::assertSame(\PHP_BINARY.' '.$root.'/vendor/bin/composer-dependency-analyser', $this->runner->commands()[2]);
    }

    public function testWhatASplitRepositoryWouldMissIsAWarning(): void
    {
        $root = $this->fixture('monorepo');
        $this->put($root.'/packages/slug/README.md', "# phil/slug\n");
        $this->put($root.'/packages/slug-bundle/README.md', "# phil/slug-bundle\n\n".SecurityFiles::badge('o', 'slug-bundle')."\n");
        $this->put($root.'/packages/slug-bundle/SECURITY.md', '# Security Policy');
        $tester = $this->tester($root, 'check-packages');

        self::assertSame(0, $tester->execute(['packages' => ['slug', 'slug-bundle']]));
        self::assertSame(
            "== phil/slug\n"
            ."   warning: no SECURITY.md (phil-dev split --security-files adds it).\n"
            ."   warning: README.md shows no security badge (phil-dev split --security-files adds it).\n"
            ."== phil/slug-bundle\n"
            ."Every package installs and passes on its own.\n",
            $tester->getDisplay(),
        );
    }

    public function testABundleConfigurationThatStraysIsAWarning(): void
    {
        $root = $this->fixture('monorepo');
        $this->put($root.'/packages/slug-bundle/README.md', "# phil/slug-bundle\n\n".SecurityFiles::badge('o', 'slug-bundle')."\n");
        $this->put($root.'/packages/slug-bundle/SECURITY.md', '# Security Policy');
        $this->put($root.'/packages/slug-bundle/src/PhilSlugBundle.php', "<?php\n// DefinitionConfigurator\n\$root->children()->scalarNode('separator')->end();\n");
        $tester = $this->tester($root, 'check-packages');

        self::assertSame(0, $tester->execute(['packages' => ['slug-bundle']]));
        self::assertSame(
            "== phil/slug-bundle\n"
            ."   warning: option \"separator\" has no default: give it one, or declare it isRequired().\n"
            ."   warning: option \"separator\" is not named in doc/ nor in README.md: document it with its default.\n"
            ."Every package installs and passes on its own.\n",
            $tester->getDisplay(),
        );
    }

    public function testADoctrineMappingFileIsAWarning(): void
    {
        $root = $this->fixture('monorepo');
        $this->put($root.'/packages/slug-bundle/README.md', "# phil/slug-bundle\n\n".SecurityFiles::badge('o', 'slug-bundle')."\n");
        $this->put($root.'/packages/slug-bundle/SECURITY.md', '# Security Policy');
        $this->put($root.'/packages/slug-bundle/config/doctrine/Slug.orm.xml', '<doctrine-mapping/>');
        $tester = $this->tester($root, 'check-packages');

        self::assertSame(0, $tester->execute(['packages' => ['slug-bundle']]));
        self::assertSame(
            "== phil/slug-bundle\n"
            ."   warning: config/doctrine/Slug.orm.xml maps entities in a file: map them by PHP attributes (#[ORM\\Entity], #[ORM\\Embeddable]).\n"
            ."Every package installs and passes on its own.\n",
            $tester->getDisplay(),
        );
    }

    public function testStrictMappingFailsThePackageThatShipsAMappingFile(): void
    {
        $root = $this->fixture('monorepo');
        $this->put($root.'/packages/slug/SECURITY.md', '# Security Policy');
        $this->put($root.'/packages/slug/config/doctrine/Slug.orm.yaml', 'Slug: {}');
        $this->put($root.'/packages/slug/config/doctrine/Old.dcm.xml', '<doctrine-mapping/>');
        $tester = $this->tester($root, 'check-packages');

        self::assertSame(1, $tester->execute(['packages' => ['slug'], '--strict-mapping' => true]));
        self::assertSame(
            "== phil/slug\n"
            ."phil/slug: config/doctrine/Old.dcm.xml maps entities in a file: map them by PHP attributes (#[ORM\\Entity], #[ORM\\Embeddable]).\n"
            ."phil/slug: config/doctrine/Slug.orm.yaml maps entities in a file: map them by PHP attributes (#[ORM\\Entity], #[ORM\\Embeddable]).\n",
            $tester->getDisplay(),
        );
    }

    public function testAnArchiveThatLeavesOutTheTestsFailsThePackage(): void
    {
        $root = $this->fixture('monorepo');
        $this->put($root.'/packages/slug/composer.json', '{"name": "phil/slug", "autoload": {"psr-4": {"Phil\\\\Slug\\\\": "src/"}}, "autoload-dev": {"psr-4": {"Phil\\\\Slug\\\\Tests\\\\": "tests/"}}}');
        $this->put($root.'/packages/slug/tests/SlugTest.php', '<?php');
        $this->put($root.'/packages/slug/.gitattributes', "/tests export-ignore\n");
        $this->put($root.'/packages/slug/SECURITY.md', '# Security Policy');
        $tester = $this->tester($root, 'check-packages');

        self::assertSame(1, $tester->execute(['packages' => ['slug']]));
        self::assertSame(
            "== phil/slug\n"
            ."phil/slug: the archive leaves out tests/ (autoload-dev psr-4), through \"/tests\" in .gitattributes\n",
            $tester->getDisplay(),
        );
        self::assertCount(4, $this->runner->runs);
    }

    public function testAPermanentUrlGivesEachPackageItsOwnDatabase(): void
    {
        $root = $this->fixture('monorepo');
        $this->put($root.'/packages/slug/SECURITY.md', '# Security Policy');
        $tester = $this->tester($root, 'check-packages');

        $status = $this->withEnvironment('PHIL_TEST_MYSQL_URL', 'mysql://phil:phil@127.0.0.1:13306/phil_test?serverVersion=8.4', fn (): int => $this->withEnvironment('PHIL_TEST_POSTGRESQL_URL', 'postgresql://elsewhere/db', static fn (): int => $tester->execute(['packages' => ['slug']])));

        self::assertSame(0, $status);
        $database = TestServices::packageDatabase((string) realpath($root), 'phil/slug');
        self::assertSame('docker compose --file '.TestServices::composeFile().' --project-name phil-dev-tools exec -T mysql mysql -uroot -pphil -e CREATE DATABASE IF NOT EXISTS `'.$database.'`; '.TestServices::MYSQL_GRANT, $this->runner->commands()[0]);
        self::assertSame($root, $this->runner->runs[0]['directory']);
        self::assertSame('vendor/bin/phpunit --no-configuration tests', $this->runner->commands()[4]);
        self::assertSame('mysql://phil:phil@127.0.0.1:13306/'.$database.'?serverVersion=8.4', $this->runner->runs[4]['environment']['PHIL_TEST_MYSQL_URL']);
        self::assertArrayNotHasKey('PHIL_TEST_POSTGRESQL_URL', $this->runner->runs[4]['environment']);
    }

    public function testADatabaseThatCannotBeCreatedFailsThePackage(): void
    {
        $root = $this->fixture('monorepo');
        $tester = $this->tester($root, 'check-packages', [new ProcessResult(1, 'service "postgresql" is not running')]);

        $status = $this->withEnvironment('PHIL_TEST_POSTGRESQL_URL', 'postgresql://phil:phil@127.0.0.1:15432/phil_test', static fn (): int => $tester->execute(['packages' => ['slug']]));

        self::assertSame(1, $status);
        self::assertStringContainsString('phil/slug: The database '.TestServices::packageDatabase((string) realpath($root), 'phil/slug').' could not be created on postgresql (phil-dev services up starts the servers): service "postgresql" is not running', $tester->getDisplay());
        self::assertCount(1, $this->runner->runs);
    }

    public function testAFailureStopsThatPackageAndIsReported(): void
    {
        $root = $this->fixture('monorepo');
        $this->put($root.'/packages/slug/vendor/autoload.php', '');
        $this->put($root.'/packages/slug/composer.lock', '{}');
        $this->put($root.'/packages/slug/src/vendor/kept.php', '');
        $tester = $this->tester($root, 'check-packages', [new ProcessResult(0), new ProcessResult(1)]);

        self::assertSame(1, $tester->execute(['--keep' => true]));
        self::assertStringContainsString('phil/slug: composer install failed', $tester->getDisplay());
        self::assertStringContainsString('== tilttek/dice', $tester->getDisplay());
        self::assertCount(2 + 4 + 4, $this->runner->runs);

        $work = $this->runner->runs[0]['directory'];
        self::assertStringContainsString('kept in '.$work, $tester->getDisplay());
        self::assertFileExists($work.'/composer.json');
        self::assertFileExists($work.'/tests/Witnesses/PhpStan/Witness.php');
        self::assertFileDoesNotExist($work.'/vendor');
        self::assertFileDoesNotExist($work.'/composer.lock');
        self::assertFileExists($work.'/src/vendor/kept.php');
        self::assertDirectoryExists($work.'/var/tmp');

        foreach (array_unique(array_column($this->runner->runs, 'directory')) as $directory) {
            $this->adopt($directory);
        }
    }

    public function testTheCopyIsRemovedWhenAStepThrows(): void
    {
        $tester = $this->tester($this->fixture('monorepo'), 'check-packages');
        $this->runner->onRun = static fn (): never => throw new RuntimeException('Stopped.');

        try {
            $tester->execute(['packages' => ['slug']]);
            self::fail('The exception of the step is passed on.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('Stopped.', $runtimeException->getMessage());
        }

        $work = $this->runner->runs[0]['directory'];
        self::assertDirectoryDoesNotExist($work);
        self::assertFileDoesNotExist($work.'.lock');
    }

    public function testAnotherSymfonyVersion(): void
    {
        $root = $this->fixture('monorepo');
        $floor = Matrix::load()->floor('symfony')->version;
        $this->put($root.'/packages/slug/composer.json', json_encode([
            'name' => 'phil/slug',
            'require' => ['php' => '>=8.5', 'symfony/string' => '^'.$floor, 'symfony/polyfill-mbstring' => '^1.30', 'phil/resource' => '^0.1'],
            'require-dev' => ['symfony/console' => '^'.$floor.'|^9.0'],
        ], \JSON_THROW_ON_ERROR));
        $this->put($root.'/packages/tilttek-dice/composer.json', '{"name": "tilttek/dice", "require": "odd", "require-dev": {"0": "^'.$floor.'", "symfony/yaml": ["^'.$floor.'"], "symfony/finder": "^'.$floor.'", "other/thing": "^'.$floor.'"}}');

        self::assertSame(0, $this->tester($root, 'check-packages', [])->execute(['packages' => ['slug', 'tilttek-dice'], '--symfony' => 'floor', '--keep' => true]));

        $slug = json_decode((string) file_get_contents($this->runner->runs[0]['directory'].'/composer.json'), true);
        self::assertSame([
            'name' => 'phil/slug',
            'require' => ['php' => '>=8.5', 'symfony/string' => $floor.'.*', 'symfony/polyfill-mbstring' => '^1.30', 'phil/resource' => '^0.1'],
            'require-dev' => ['symfony/console' => $floor.'.*'],
            'minimum-stability' => 'dev',
            'prefer-stable' => true,
        ], $slug);

        $dice = json_decode((string) file_get_contents($this->runner->runs[4]['directory'].'/composer.json'), true);
        self::assertSame(['name' => 'tilttek/dice', 'require' => 'odd', 'require-dev' => ['^'.$floor, 'symfony/yaml' => ['^'.$floor], 'symfony/finder' => $floor.'.*', 'other/thing' => '^'.$floor], 'minimum-stability' => 'dev', 'prefer-stable' => true], $dice);
        self::assertStringContainsString("{\n    \"name\": \"tilttek/dice\",", (string) file_get_contents($this->runner->runs[4]['directory'].'/composer.json'));
        self::assertStringContainsString('"symfony/finder": "', (string) file_get_contents($this->runner->runs[4]['directory'].'/composer.json'));

        foreach (array_unique(array_column($this->runner->runs, 'directory')) as $directory) {
            $this->adopt($directory);
        }
    }

    public function testAnUnknownSymfonyVersion(): void
    {
        $this->expectException(InvalidManifest::class);

        $this->tester($this->fixture('monorepo'), 'check-packages')->execute(['--symfony' => '1.0']);
    }

    public function testTheRootsOtherPathRepositoriesAreGivenToEachCopy(): void
    {
        $root = $this->fixture('monorepo');
        $this->put($root.'/composer.json', json_encode(['name' => 'phil/example-monorepo', 'repositories' => [
            ['type' => 'path', 'url' => ''],
            ['type' => 'path'],
            'not a repository',
            'members' => ['type' => 'path', 'url' => './packages/*', 'options' => ['symlink' => true]],
            ['type' => 'path', 'url' => './extra/*'],
            ['type' => 'path', 'url' => '../public/packages/*', 'options' => ['symlink' => true]],
            ['type' => 'path', 'url' => '/opt/dev-tools'],
            ['type' => 'path', 'url' => '../public/packages/*'],
            ['type' => 'vcs', 'url' => 'https://example.com/repository.git'],
        ]], \JSON_THROW_ON_ERROR));
        $this->put($root.'/phil-dev.php', "<?php return ['packages' => ['packages/*', 'extra/*']];");
        $tester = $this->tester($root, 'check-packages');

        self::assertSame(0, $tester->execute(['packages' => ['slug']]));

        $commands = $this->runner->commands();
        self::assertStringStartsWith('composer config repositories.siblings0 ', $commands[0]);
        self::assertSame([
            'composer config repositories.neighbours0 {"type":"path","url":"'.$root.'/../public/packages/*","options":{"symlink":false}}',
            'composer config repositories.neighbours1 {"type":"path","url":"/opt/dev-tools","options":{"symlink":false}}',
            'composer install --no-interaction --no-progress --quiet',
        ], \array_slice($commands, 2, 3));
    }

    public function testARootConstraintThatRefusesTheBranchAliasFailsTheMember(): void
    {
        $root = $this->fixture('monorepo');
        $this->put($root.'/composer.json', json_encode([
            'name' => 'phil/example-monorepo',
            'require' => ['phil/slug' => '^0.2@dev', 'tilttek/dice' => '^0.1@dev'],
            'require-dev' => ['phil/slug' => '^0.2@dev || ^0.1@dev', 'phil/slug-bundle' => 'dev-main'],
        ], \JSON_THROW_ON_ERROR));
        $this->put($root.'/packages/slug/composer.json', '{"name": "phil/slug", "extra": {"branch-alias": {"dev-main": "0.3.x-dev"}}}');
        $this->put($root.'/packages/slug-bundle/composer.json', '{"name": "phil/slug-bundle", "extra": {"branch-alias": {"dev-main": "0.3.x-dev"}}}');
        $this->put($root.'/packages/tilttek-dice/composer.json', '{"name": "tilttek/dice", "extra": {"branch-alias": {"dev-main": "0.1.x-dev"}}}');
        $tester = $this->tester($root, 'check-packages');

        self::assertSame(1, $tester->execute([]));
        self::assertStringEndsWith(
            "phil/slug: the root's require asks for ^0.2@dev, which its branch alias 0.3.x-dev does not satisfy\n"
            ."phil/slug: the root's require-dev asks for ^0.2@dev || ^0.1@dev, which its branch alias 0.3.x-dev does not satisfy\n",
            $tester->getDisplay(),
        );
        self::assertCount(3 * 4, $this->runner->runs);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function rootsThatPass(): iterable
    {
        yield 'a constraint that accepts the alias' => ['{"name": "phil/example-monorepo", "require-dev": {"phil/slug": "^0.3@dev"}}', '{"name": "phil/slug", "extra": {"branch-alias": {"dev-main": "0.3.x-dev"}}}'];
        yield 'a member without a branch alias' => ['{"name": "phil/example-monorepo", "require-dev": {"phil/slug": "^0.2@dev"}}', '{"name": "phil/slug"}'];
        yield 'an alias that is no minor' => ['{"name": "phil/example-monorepo", "require-dev": {"phil/slug": "^0.2@dev"}}', '{"name": "phil/slug", "extra": {"branch-alias": {"dev-main": "dev-next"}}}'];
        yield 'a constraint that is no text' => ['{"name": "phil/example-monorepo", "require-dev": {"phil/slug": ["^0.2@dev"]}}', '{"name": "phil/slug", "extra": {"branch-alias": {"dev-main": "0.3.x-dev"}}}'];
        yield 'a section that is no object' => ['{"name": "phil/example-monorepo", "require-dev": "phil/slug"}', '{"name": "phil/slug", "extra": {"branch-alias": {"dev-main": "0.3.x-dev"}}}'];
    }

    #[DataProvider('rootsThatPass')]
    public function testARootConstraintThatCannotRefuseTheBranchAliasPasses(string $rootComposer, string $memberComposer): void
    {
        $root = $this->fixture('monorepo');
        $this->put($root.'/packages/slug/composer.json', $memberComposer);
        $tester = $this->tester($root, 'check-packages');
        $this->put($root.'/composer.json', $rootComposer);

        self::assertSame(0, $tester->execute(['packages' => ['slug']]), $tester->getDisplay());
    }

    public function testAPackageOnItsOwnNeedsNoSiblings(): void
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', '{"name": "phil/alone", "repositories": [{"type": "path", "url": "../beside"}]}');
        $this->put($root.'/src/A.php', '<?php');

        self::assertSame(0, $this->tester($root, 'check-packages')->execute([]));
        self::assertSame('composer install --no-interaction --no-progress --quiet', $this->runner->commands()[0]);
        self::assertSame('vendor/bin/phpunit --no-configuration tests', $this->runner->commands()[2]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function configurations(): iterable
    {
        yield 'phpunit.xml' => ['phpunit.xml'];
        yield 'phpunit.dist.xml' => ['phpunit.dist.xml'];
        yield 'phpunit.xml.dist' => ['phpunit.xml.dist'];
    }

    #[DataProvider('configurations')]
    public function testAPackageWithItsOwnPhpUnitConfiguration(string $file): void
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', '{"name": "phil/alone"}');
        $this->put($root.'/'.$file, '<phpunit/>');

        $this->tester($root, 'check-packages')->execute([]);

        self::assertSame('vendor/bin/phpunit', $this->runner->commands()[2]);
    }

    public function testTheWarningsAndTheFailuresAsJson(): void
    {
        $root = $this->fixture('monorepo');
        $this->put($root.'/packages/slug/config/doctrine/Slug.orm.xml', '<doctrine-mapping/>');
        $tester = $this->tester($root, 'check-packages', [new ProcessResult(0), new ProcessResult(1, "Your requirements could not be resolved.\n")]);

        self::assertSame(1, $tester->execute(['packages' => ['slug'], '--format' => 'json'], ['capture_stderr_separately' => true]));
        self::assertSame([true, true], array_column($this->runner->runs, 'withErrors'));
        self::assertSame("Your requirements could not be resolved.\n", $tester->getErrorOutput());
        $document = self::document($tester->getDisplay());
        self::assertSame([
            ['package' => 'phil/slug', 'file' => null, 'line' => null, 'rule' => 'security-files', 'severity' => 'warning', 'message' => 'no SECURITY.md (phil-dev split --security-files adds it).'],
            ['package' => 'phil/slug', 'file' => 'config/doctrine/Slug.orm.xml', 'line' => null, 'rule' => 'doctrine-mapping-file', 'severity' => 'warning', 'message' => 'config/doctrine/Slug.orm.xml maps entities in a file: map them by PHP attributes (#[ORM\\Entity], #[ORM\\Embeddable]).'],
            ['package' => 'phil/slug', 'file' => null, 'line' => null, 'rule' => 'step-failed', 'severity' => 'error', 'message' => 'composer install failed'],
        ], $document['findings']);
        self::assertSame(1, $document['exit_code']);
    }

    public function testStrictMappingAndConventionsAsJson(): void
    {
        $root = $this->fixture('monorepo');
        $this->put($root.'/packages/slug-bundle/README.md', "# phil/slug-bundle\n\n".SecurityFiles::badge('o', 'slug-bundle')."\n");
        $this->put($root.'/packages/slug-bundle/SECURITY.md', '# Security Policy');
        $this->put($root.'/packages/slug-bundle/src/PhilSlugBundle.php', "<?php\n// DefinitionConfigurator\n\$root->children()->scalarNode('separator')->defaultValue('-')->end();\n");
        $this->put($root.'/packages/slug-bundle/config/doctrine/Slug.orm.xml', '<doctrine-mapping/>');
        $tester = $this->tester($root, 'check-packages');

        self::assertSame(1, $tester->execute(['packages' => ['slug-bundle'], '--strict-mapping' => true, '--format' => 'json']));
        $findings = self::document($tester->getDisplay())['findings'];
        self::assertSame([['config-convention', 'warning'], ['doctrine-mapping-file', 'error']], array_map(null, array_column($findings, 'rule'), array_column($findings, 'severity')));
    }

    public function testEveryPackagePassesAsJson(): void
    {
        $root = $this->fixture('monorepo');
        $this->put($root.'/packages/slug-bundle/README.md', "# phil/slug-bundle\n\n".SecurityFiles::badge('o', 'slug-bundle')."\n");
        $this->put($root.'/packages/slug-bundle/SECURITY.md', '# Security Policy');
        $tester = $this->tester($root, 'check-packages');

        self::assertSame(0, $tester->execute(['packages' => ['slug-bundle'], '--format' => 'json']));
        self::assertSame([], self::document($tester->getDisplay())['findings']);
    }
}
