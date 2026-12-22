<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Config;

use Phil\DevTools\Config\InfectionConfig;
use Phil\DevTools\Exception\InvalidManifest;
use Phil\DevTools\Tests\Unit\Support\TemporaryDirectory;
use Phil\DevTools\Workspace\Workspace;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(InfectionConfig::class)]
final class InfectionConfigTest extends TestCase
{
    use TemporaryDirectory;

    public function testTheConfigurationOfAMonorepo(): void
    {
        $root = $this->fixture('monorepo');

        self::assertSame([
            'source' => [
                'directories' => [$root.'/src', $root.'/packages/slug/src', $root.'/packages/slug-bundle/src', $root.'/packages/tilttek-dice/src'],
                'excludes' => ['Infrastructure'],
            ],
            'phpUnit' => ['configDir' => $root],
            'testFrameworkOptions' => '--testsuite=Fast',
            'initialTestsPhpOptions' => '-d memory_limit=4G',
            'minMsi' => 100,
            'minCoveredMsi' => 100,
            'logs' => [
                'text' => $root.'/var/infection/infection.log',
                'summary' => $root.'/var/infection/summary.log',
                'html' => $root.'/var/infection/infection.html',
            ],
            'tmpDir' => $root.'/var/infection/tmp',
            'mutators' => [
                '@default' => true,
                'IncrementInteger' => ['ignoreSourceCodeByRegex' => ['private const int MAX_.*', 'return hrtime.*']],
                'TrueValue' => false,
            ],
        ], new InfectionConfig(Workspace::load($root))->build());
    }

    public function testTheDirectoriesMutatedOfThePackagesAnalysed(): void
    {
        $root = $this->fixture('monorepo');

        self::assertSame([$root.'/packages/slug/src'], new InfectionConfig(Workspace::load($root, ['phil/slug']))->directories());
        self::assertSame([$root.'/src', $root.'/packages/slug/src', $root.'/packages/slug-bundle/src', $root.'/packages/tilttek-dice/src'], new InfectionConfig(Workspace::load($root))->directories());
    }

    public function testThePhpUnitConfigurationOfTheSkippedPlannedPackages(): void
    {
        $root = $this->fixture('monorepo');

        self::assertSame(['configDir' => $root.'/var/phil-dev/phpunit'], new InfectionConfig(Workspace::load($root), $root.'/var/phil-dev/phpunit')->build()['phpUnit']);
    }

    public function testDuplicatesAreDropped(): void
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', '{"name": "phil/root", "autoload": {"psr-4": {"A\\\\": "src/", "B\\\\": "src/"}}}');
        $this->put($root.'/phil-dev.php', "<?php return ['infection' => ['directories' => ['src', 'src', 'lib'], 'excludes' => ['A', 'B', 'A', 'C'], 'mutators' => ['TrueValue' => ['ignore' => ['Événement::x']]]]];");

        $config = new InfectionConfig(Workspace::load($root));

        self::assertSame(['directories' => [$root.'/src', $root.'/lib'], 'excludes' => ['A', 'B', 'C']], $config->build()['source']);
        self::assertStringContainsString('"Événement::x"', $config->json());
    }

    public function testThePackageOnItsOwn(): void
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', '{"name": "phil/alone", "autoload": {"psr-4": {"Phil\\\\Alone\\\\": "src/"}}}');
        mkdir($root.'/src');
        $this->put($root.'/vendor-bin/infection/vendor/infection/infection/resources/schema.json', '{}');

        $config = new InfectionConfig(Workspace::load($root))->build();

        self::assertSame($root.'/vendor-bin/infection/vendor/infection/infection/resources/schema.json', $config['$schema']);
        self::assertSame(['directories' => [$root.'/src']], $config['source']);
        self::assertSame('--testsuite=Unit', $config['testFrameworkOptions']);
        self::assertSame(['@default' => true], $config['mutators']);
    }

    public function testTheTextLog(): void
    {
        $root = $this->fixture('monorepo');

        self::assertSame($root.'/var/infection/infection.log', new InfectionConfig(Workspace::load($root))->textLog());
    }

    public function testADataPackageKeepsASourceObjectWithoutDirectories(): void
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', '{"name": "phil/data"}');

        $config = new InfectionConfig(Workspace::load($root));

        self::assertSame([], $config->directories());
        self::assertSame(['directories' => []], $config->build()['source']);
        self::assertStringContainsString("\"source\": {\n        \"directories\": []\n    },", $config->json());
    }

    public function testTheTimeoutIsInfectionsOwnWhenNoPackageSetsOne(): void
    {
        self::assertArrayNotHasKey('timeout', new InfectionConfig(Workspace::load($this->fixture('monorepo')))->build());
    }

    public function testTheTimeoutOfAPackage(): void
    {
        $root = $this->timeouts(null, 60, null);

        self::assertSame(60, new InfectionConfig(Workspace::load($root))->build()['timeout']);
        self::assertSame(60, new InfectionConfig(Workspace::load($root, ['phil/a']))->build()['timeout']);
        self::assertArrayNotHasKey('timeout', new InfectionConfig(Workspace::load($root, ['phil/b']))->build());
    }

    public function testTheShortestTimeoutIsOneSecond(): void
    {
        self::assertSame(1, new InfectionConfig(Workspace::load($this->timeouts(null, 1, null)))->build()['timeout']);
    }

    public function testTheLongestTimeoutOfThePackagesAnalysed(): void
    {
        $root = $this->timeouts(20, 60, 45);

        self::assertSame(60, new InfectionConfig(Workspace::load($root))->build()['timeout']);
        self::assertSame(60, new InfectionConfig(Workspace::load($root, ['phil/a']))->build()['timeout']);
        self::assertSame(45, new InfectionConfig(Workspace::load($root, ['phil/b']))->build()['timeout']);
        self::assertSame(30, new InfectionConfig(Workspace::load($this->timeouts(30, 15, null)))->build()['timeout']);
        // Narrowed to a member, the root is not analysed: the member's own timeout.
        self::assertSame(15, new InfectionConfig(Workspace::load($this->timeouts(30, 15, null), ['phil/a']))->build()['timeout']);
        self::assertStringContainsString('"timeout": 60,', new InfectionConfig(Workspace::load($root))->json());
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function wrongTimeouts(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-5];
        yield 'a string' => ["'60'"];
        yield 'a float' => [1.5];
    }

    #[DataProvider('wrongTimeouts')]
    public function testAWrongTimeoutIsRefused(int|float|string $timeout): void
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', '{"name": "phil/root"}');
        $this->put($root.'/phil-dev.php', "<?php return ['infection' => ['timeout' => ".$timeout.']];');

        $this->expectException(InvalidManifest::class);
        $this->expectExceptionMessageIsOrContains('infection.timeout of phil/root is a number of seconds, a positive integer.');

        new InfectionConfig(Workspace::load($root))->build();
    }

    public function testTheJson(): void
    {
        $root = $this->fixture('monorepo');
        $json = new InfectionConfig(Workspace::load($root))->json();

        self::assertStringEndsWith("}\n", $json);
        self::assertStringContainsString('"minCoveredMsi": 100', $json);
        self::assertStringContainsString('"'.$root.'/src"', $json);
    }

    public function testMerge(): void
    {
        self::assertSame(['a', 'b'], InfectionConfig::merge(['a'], ['b', 'a']));
        self::assertSame(['a', 'b', 'c', 'd'], InfectionConfig::merge(['a', 'b', 'a'], ['c', 'b', 'd']));
        self::assertSame(['x' => ['a', 'b'], 'y' => 1, 'z' => 2], InfectionConfig::merge(['x' => ['a'], 'y' => 0], ['x' => ['b'], 'y' => 1, 'z' => 2]));
        self::assertSame(['x' => true], InfectionConfig::merge(['x' => ['a']], ['x' => true]));
    }

    /**
     * A monorepo of two members, phil/a and phil/b, each with the infection.timeout given, none when null.
     */
    private function timeouts(?int $root, ?int $a, ?int $b): string
    {
        $dir = $this->temporaryDirectory();
        $this->put($dir.'/composer.json', '{"name": "phil/root"}');
        $this->put($dir.'/phil-dev.php', "<?php return ['packages' => ['packages/*']".$this->timeout($root).'];');

        foreach (['a' => $a, 'b' => $b] as $name => $timeout) {
            $this->put($dir.'/packages/'.$name.'/composer.json', '{"name": "phil/'.$name.'"}');
            $this->put($dir.'/packages/'.$name.'/phil-dev.php', "<?php return ['paths' => []".$this->timeout($timeout).'];');
        }

        return $dir;
    }

    private function timeout(?int $timeout): string
    {
        return null === $timeout ? '' : ", 'infection' => ['timeout' => ".$timeout.']';
    }

    #[DataProvider('memoryLimits')]
    public function testTheMemoryLimitOfTheRoot(string $limit): void
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', '{"name": "phil/root"}');
        $this->put($root.'/phil-dev.php', "<?php return ['infection' => ['memoryLimit' => '".$limit."']];");

        $config = new InfectionConfig(Workspace::load($root));

        self::assertSame($limit, $config->memoryLimit());
        self::assertSame('-d memory_limit='.$limit, $config->build()['initialTestsPhpOptions']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function memoryLimits(): iterable
    {
        yield 'gigabytes' => ['8G'];
        yield 'megabytes' => ['512M'];
        yield 'kilobytes' => ['900K'];
        yield 'bytes' => ['1073741824'];
        yield 'none' => ['-1'];
    }

    #[DataProvider('invalidMemoryLimits')]
    public function testAMemoryLimitThatPhpWouldNotRead(mixed $limit): void
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', '{"name": "phil/root"}');
        $this->put($root.'/phil-dev.php', '<?php return '.var_export(['infection' => ['memoryLimit' => $limit]], true).';');

        $this->expectException(InvalidManifest::class);
        $this->expectExceptionMessageIsOrContains('infection.memoryLimit is a memory limit of php.ini, such as 4G, 512M or -1.');

        new InfectionConfig(Workspace::load($root))->memoryLimit();
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidMemoryLimits(): iterable
    {
        yield 'an integer' => [4096];
        yield 'a unit alone' => ['G'];
        yield 'a leading zero' => ['04G'];
        yield 'zero' => ['0'];
        yield 'a lowercase unit' => ['4g'];
        yield 'two units' => ['4GB'];
        yield 'another negative' => ['-2'];
        yield 'a suffix after a line break' => ["4G\n"];
        yield 'a prefix' => [' 4G'];
        yield 'an option smuggled in' => ['4G -d auto_prepend_file=x'];
    }

    public function testTheInitialRunLoadsXdebugWhenAsked(): void
    {
        $config = new InfectionConfig(Workspace::load($this->fixture('monorepo')), loadXdebug: true);

        self::assertSame('-d memory_limit=4G -d zend_extension=xdebug.so', $config->build()['initialTestsPhpOptions']);
    }

    public function testXdebugIsNeededWhenInstalledAndNoDriverIsLoaded(): void
    {
        $extensions = $this->temporaryDirectory();
        self::assertFalse(InfectionConfig::needsXdebug(['core'], $extensions));

        $this->put($extensions.'/xdebug.so', '');
        self::assertTrue(InfectionConfig::needsXdebug(['core'], $extensions));
        self::assertFalse(InfectionConfig::needsXdebug(['core', 'pcov'], $extensions));
        self::assertFalse(InfectionConfig::needsXdebug(['core', 'xdebug'], $extensions));
    }
}
