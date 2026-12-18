<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Workspace;

use Phil\DevTools\Process\LocalProcessRunner;
use Phil\DevTools\Tests\Unit\Support\TemporaryDirectory;
use Phil\DevTools\Workspace\LspBundleCopy;
use Phil\DevTools\Workspace\Package;
use Phil\DevTools\Workspace\PackageRole;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(LspBundleCopy::class)]
final class LspBundleCopyTest extends TestCase
{
    use TemporaryDirectory;

    private const string KERNEL = 'Phil\\SlugBundle\\Tests\\Functional\\App\\TestKernel';

    public function testAMemberAtItsPathRequiringFrameworkBundleWithItsVendorLinked(): void
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/packages/slug-bundle/composer.json', json_encode([
            'name' => 'phil/slug-bundle',
            'require' => ['php' => '>=8.5'],
            'require-dev' => ['symfony/framework-bundle' => '^8.2'],
            'autoload' => ['psr-4' => ['Phil\\SlugBundle\\' => 'src/']],
            'autoload-dev' => ['psr-4' => ['Phil\\SlugBundle\\Tests\\' => ['tests']]],
        ], \JSON_THROW_ON_ERROR));
        $this->put($root.'/packages/slug-bundle/src/Slug.php', "<?php\nnamespace Phil\\SlugBundle;\nfinal class Slug {}\n");
        $this->put($root.'/packages/slug-bundle/tests/Kernel.php', "<?php\nnamespace Phil\\SlugBundle\\Tests;\nfinal class Kernel {}\n");
        $this->vendor($root);
        $this->put($root.'/packages/slug-bundle/.gitignore', "/var/\n");
        $this->put($root.'/packages/slug-bundle/tests/Functional/App/var/cache/left-out.php', '<?php');
        $this->put($root.'/packages/slug-bundle/tests/Functional/App/config/var', 'a file kept');

        foreach (['vendor', 'vendor-bin', 'var', 'node_modules', '.git'] as $directory) {
            $this->put($root.'/packages/slug-bundle/'.$directory.'/left-out.txt', '');
        }

        $workspace = $this->temporaryDirectory().'/copies';
        $bundle = Package::fromDirectory($root.'/packages/slug-bundle', 'packages/slug-bundle', PackageRole::Member);

        $copy = LspBundleCopy::create($bundle, self::KERNEL, $workspace, $root.'/vendor');

        self::assertSame($workspace, $copy->workspace);
        self::assertSame($workspace.'/packages/slug-bundle', $copy->directory);
        self::assertSame($workspace.'/.symfony-lsp.json', $copy->configuration);
        self::assertSame([
            'version' => 1,
            'projectRoots' => ['packages/slug-bundle'],
            'projects' => ['packages/slug-bundle' => ['kernel' => self::KERNEL, 'environment' => 'test']],
        ], json_decode((string) file_get_contents($copy->configuration), true, flags: \JSON_THROW_ON_ERROR));
        self::assertSame(['php' => '>=8.5', 'symfony/framework-bundle' => '^8.2'], $this->composer($copy->directory)['require']);
        self::assertSame($root.'/vendor/composer', readlink($copy->directory.'/vendor/composer'));
        self::assertFalse(is_link($copy->directory.'/vendor/autoload.php'));
        self::assertSame(
            ['autoload' => $root.'/vendor/autoload.php', 'namespaces' => ['Phil\\SlugBundle\\' => [$copy->directory.'/src'], 'Phil\\SlugBundle\\Tests\\' => [$copy->directory.'/tests']]],
            json_decode((string) file_get_contents($copy->directory.'/vendor/autoload.json'), true, flags: \JSON_THROW_ON_ERROR),
        );
        self::assertSame(
            ['Phil\\SlugBundle\\Slug' => $copy->directory.'/src/Slug.php', 'Phil\\SlugBundle\\Tests\\Kernel' => $copy->directory.'/tests/Kernel.php'],
            $this->loaded($copy->directory, ['Phil\\SlugBundle\\Slug', 'Phil\\SlugBundle\\Tests\\Kernel']),
        );
        self::assertFileExists($copy->directory.'/src/Slug.php');
        self::assertFileExists($copy->directory.'/.gitignore');
        self::assertFileExists($copy->directory.'/tests/Functional/App/config/var');
        self::assertDirectoryDoesNotExist($copy->directory.'/tests/Functional/App/var');

        foreach (['vendor-bin', 'var', 'node_modules', '.git'] as $directory) {
            self::assertDirectoryDoesNotExist($copy->directory.'/'.$directory);
        }

        self::assertStringContainsString("\n    ", (string) file_get_contents($copy->configuration), 'pretty printed');
        self::assertStringContainsString('"phil/slug-bundle"', (string) file_get_contents($copy->directory.'/composer.json'), 'slashes unescaped');

        $copy->remove();

        self::assertDirectoryDoesNotExist($workspace);
        self::assertDirectoryExists($root.'/packages/slug-bundle/src');
        $copy->remove();
    }

    public function testTheRootAsTheWorkspaceKeepingItsOwnRequirement(): void
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', json_encode([
            'name' => 'phil/slug-bundle',
            'require' => ['symfony/framework-bundle' => '^8.3'],
            'require-dev' => ['symfony/framework-bundle' => '^8.2'],
        ], \JSON_THROW_ON_ERROR));
        $workspace = $this->temporaryDirectory().'/copies';

        $copy = LspBundleCopy::create(Package::fromDirectory($root, '', PackageRole::Root), self::KERNEL, $workspace, $root.'/vendor');

        self::assertSame($workspace, $copy->directory);
        self::assertSame(['symfony/framework-bundle' => '^8.3'], $this->composer($copy->directory)['require']);
        self::assertStringContainsString("\"projectRoots\": [\n        \".\"\n    ]", (string) file_get_contents($copy->configuration));
        $copy->remove();
    }

    public function testAnyFrameworkBundleWithoutADevelopmentRequirement(): void
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', '{"name": "phil/slug-bundle"}');
        $workspace = $this->temporaryDirectory().'/copies';

        $copy = LspBundleCopy::create(Package::fromDirectory($root, '', PackageRole::Root), self::KERNEL, $workspace, $root.'/vendor');

        self::assertSame(['symfony/framework-bundle' => '*'], $this->composer($copy->directory)['require']);
        $copy->remove();
    }

    public function testAnEntryOfVendorAlreadyThere(): void
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', '{"name": "phil/slug-bundle"}');
        $this->vendor($root);
        $workspace = $this->temporaryDirectory();
        $this->put($workspace.'/vendor/composer', 'left by an earlier copy');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('Cannot link %s/vendor/composer to %s/vendor/composer.', $workspace, $root));

        LspBundleCopy::create(Package::fromDirectory($root, '', PackageRole::Root), self::KERNEL, $workspace, $root.'/vendor');
    }

    public function testAnAutoloaderThatCannotBeWritten(): void
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', '{"name": "phil/slug-bundle"}');
        $workspace = $this->temporaryDirectory();
        mkdir($workspace.'/vendor/autoload.php', 0o777, true);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('Cannot write %s/vendor/autoload.php.', $workspace));

        LspBundleCopy::create(Package::fromDirectory($root, '', PackageRole::Root), self::KERNEL, $workspace, $root.'/vendor');
    }

    public function testWithoutVendorOnlyTheAutoloader(): void
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', '{"name": "phil/slug-bundle", "autoload": {"psr-4": {"Phil\\\\SlugBundle\\\\": ["src", 5], "5": "lib"}}, "autoload-dev": "none"}');
        $workspace = $this->temporaryDirectory().'/copies';

        $copy = LspBundleCopy::create(Package::fromDirectory($root, '', PackageRole::Root), self::KERNEL, $workspace, $root.'/vendor');

        self::assertSame(['.', '..', 'autoload.json', 'autoload.php'], scandir($copy->directory.'/vendor'));
        self::assertSame(
            ['autoload' => $root.'/vendor/autoload.php', 'namespaces' => ['Phil\\SlugBundle\\' => [$workspace.'/src']]],
            json_decode((string) file_get_contents($copy->directory.'/vendor/autoload.json'), true, flags: \JSON_THROW_ON_ERROR),
        );
        $copy->remove();
    }

    public function testAWorkspaceUnderAFile(): void
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', '{"name": "phil/slug-bundle"}');
        $this->put($root.'/file', '');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('Cannot create %s/file/copies.', $root));

        LspBundleCopy::create(Package::fromDirectory($root, '', PackageRole::Root), self::KERNEL, $root.'/file/copies', $root.'/vendor');
    }

    public function testAnUnreadableFile(): void
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', '{"name": "phil/slug-bundle"}');
        $this->put($root.'/secret.txt', '');
        chmod($root.'/secret.txt', 0o000);

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessageIsOrContains(\sprintf('Cannot copy %s/secret.txt.', $root));

            LspBundleCopy::create(Package::fromDirectory($root, '', PackageRole::Root), self::KERNEL, $this->temporaryDirectory(), $root.'/vendor');
        } finally {
            chmod($root.'/secret.txt', 0o644);
        }
    }

    public function testAnUnwritableWorkspace(): void
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', '{"name": "phil/slug-bundle"}');
        // A directory of the bundle copied where the configuration goes.
        mkdir($root.'/.symfony-lsp.json');
        $workspace = $this->temporaryDirectory();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('Cannot write %s/.symfony-lsp.json.', $workspace));

        LspBundleCopy::create(Package::fromDirectory($root, '', PackageRole::Root), self::KERNEL, $workspace, $root.'/vendor');
    }

    /**
     * A `vendor/` whose autoloader is the one of this package, which defines Composer's ClassLoader.
     */
    private function vendor(string $root): void
    {
        $this->put($root.'/vendor/autoload.php', '<?php return require '.var_export(\dirname(__DIR__, 3).'/vendor/autoload.php', true).';');
        mkdir($root.'/vendor/composer');
    }

    /**
     * The file each class loads from through the copy's autoloader, in a process of its own.
     *
     * @param list<string> $classes
     *
     * @return array<string, string>
     */
    private function loaded(string $directory, array $classes): array
    {
        $code = 'require '.var_export($directory.'/vendor/autoload.php', true).'; $files = [];'
            .' foreach ('.var_export($classes, true).' as $class) { $files[$class] = (new ReflectionClass($class))->getFileName(); }'
            .' echo json_encode($files);';
        $result = new LocalProcessRunner()->capture([\PHP_BINARY, '-r', $code], $directory);

        /** @var array<string, string> */
        return json_decode($result->output, true, flags: \JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, mixed>
     */
    private function composer(string $directory): array
    {
        /** @var array<string, mixed> */
        return json_decode((string) file_get_contents($directory.'/composer.json'), true, flags: \JSON_THROW_ON_ERROR);
    }
}
