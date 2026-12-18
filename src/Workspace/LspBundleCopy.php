<?php

declare(strict_types=1);

namespace Phil\DevTools\Workspace;

use FilesystemIterator;
use Phil\DevTools\DevTools;
use Phil\DevTools\Files;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/**
 * A copy of a bundle, outside its repository, that Symfony Language Tools takes for an application booted by the
 * bundle's functional test kernel.
 *
 * The tool analyses only a project that requires `symfony/framework-bundle` in `require`, or locks it among
 * `packages`, and boots it through the `vendor/autoload.php` of that project: a bundle requires FrameworkBundle in
 * `require-dev`, and a member of a monorepo has no `vendor/`. The copy requires it, sits at the bundle's path relative
 * to the workspace root, so that the diagnostics name the files as the repository does, and has a `vendor/` of links to
 * the workspace's entries. The tool does not follow a linked directory, hence a copy and not links.
 *
 * The copy's `vendor/autoload.php` loads the bundle's namespaces from the copy before the workspace's autoloader: the
 * kernel then registers the copy's templates, translations and configuration, the files the tool reads, and not those
 * of the repository, which lie outside the project it analyses.
 */
final readonly class LspBundleCopy
{
    /**
     * The functional test kernel the copy boots, relative to the bundle.
     */
    public const string KERNEL = 'tests/Functional/App/TestKernel.php';

    /**
     * The directories never copied, at any depth: dependencies, generated files and the tools' own installations.
     */
    private const array LEFT_OUT = ['vendor', 'vendor-bin', 'var', 'node_modules', '.git'];

    private function __construct(public string $workspace, public string $directory, public string $configuration)
    {
    }

    /**
     * Copies the bundle under `$workspace` and writes the configuration that names its kernel, in the test
     * environment, indexed by the bundle's path.
     *
     * @param string $kernel the class of the bundle's test kernel
     * @param string $vendor the workspace's `vendor/` directory
     */
    public static function create(Package $bundle, string $kernel, string $workspace, string $vendor): self
    {
        $project = '' === $bundle->relative ? '.' : $bundle->relative;
        $directory = '.' === $project ? $workspace : $workspace.'/'.$project;
        self::copy($bundle->dir, $directory);

        $composer = json_decode(Files::read($bundle->path('composer.json')), true, flags: \JSON_THROW_ON_ERROR);
        \assert(\is_array($composer));
        $require = self::section($composer, 'require');
        $require['symfony/framework-bundle'] ??= self::section($composer, 'require-dev')['symfony/framework-bundle'] ?? '*';
        $composer['require'] = $require;
        self::write($directory.'/composer.json', $composer);

        self::vendor($vendor, $directory, $composer);

        $configuration = $workspace.'/.symfony-lsp.json';
        self::write($configuration, [
            'version' => 1,
            'projectRoots' => [$project],
            'projects' => [$project => ['kernel' => $kernel, 'environment' => 'test']],
        ]);

        return new self($workspace, $directory, $configuration);
    }

    public function remove(): void
    {
        if (is_dir($this->workspace)) {
            Files::removeDirectory($this->workspace);
        }
    }

    /**
     * @param array<array-key, mixed> $composer
     */
    private static function vendor(string $vendor, string $directory, array $composer): void
    {
        self::directory($directory.'/vendor');

        $entries = @scandir($vendor);

        foreach (false === $entries ? [] : $entries as $entry) {
            if (\in_array($entry, ['.', '..', 'autoload.php'], true)) {
                continue;
            }

            if (!@symlink($vendor.'/'.$entry, $directory.'/vendor/'.$entry)) {
                throw new RuntimeException(\sprintf('Cannot link %s to %s.', $directory.'/vendor/'.$entry, $vendor.'/'.$entry));
            }
        }

        $namespaces = [];

        foreach (['autoload', 'autoload-dev'] as $section) {
            foreach (self::section(self::section($composer, $section), 'psr-4') as $namespace => $directories) {
                foreach (\is_array($directories) ? $directories : [$directories] as $relative) {
                    if (\is_string($namespace) && \is_string($relative)) {
                        $namespaces[$namespace][] = $directory.'/'.trim($relative, '/');
                    }
                }
            }
        }

        self::write($directory.'/vendor/autoload.json', ['autoload' => $vendor.'/autoload.php', 'namespaces' => $namespaces]);

        if (!@copy(DevTools::resource('lsp/autoload.php'), $directory.'/vendor/autoload.php')) {
            throw new RuntimeException(\sprintf('Cannot write %s.', $directory.'/vendor/autoload.php'));
        }
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return array<array-key, mixed> the object under `$key`, empty when it is not one
     */
    private static function section(array $data, string $key): array
    {
        return \is_array($data[$key] ?? null) ? $data[$key] : [];
    }

    private static function copy(string $source, string $target): void
    {
        $filter = static fn (SplFileInfo $item): bool => !$item->isDir() || !\in_array($item->getFilename(), self::LEFT_OUT, true);
        $items = new RecursiveIteratorIterator(
            new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS), $filter),
            RecursiveIteratorIterator::SELF_FIRST,
        );
        self::directory($target);

        /** @var SplFileInfo $item */
        foreach ($items as $item) {
            $path = $target.substr($item->getPathname(), \strlen($source));

            if ($item->isDir()) {
                self::directory($path);
            } elseif (!@copy($item->getPathname(), $path)) {
                throw new RuntimeException(\sprintf('Cannot copy %s.', $item->getPathname()));
            }
        }
    }

    private static function directory(string $path): void
    {
        if (!is_dir($path) && !@mkdir($path, recursive: true)) {
            throw new RuntimeException(\sprintf('Cannot create %s.', $path));
        }
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function write(string $path, array $data): void
    {
        if (false === @file_put_contents($path, json_encode($data, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR))) {
            throw new RuntimeException(\sprintf('Cannot write %s.', $path));
        }
    }
}
