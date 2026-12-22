<?php

declare(strict_types=1);

namespace Phil\DevTools\Config;

use JsonException;
use Phil\DevTools\Exception\InvalidManifest;
use Phil\DevTools\Workspace\Package;
use Phil\DevTools\Workspace\Workspace;

/**
 * The Infection configuration of a workspace, generated because Infection reads one file and has no includes.
 *
 * The source directories are those of every package analysed, or the manifest's `infection.directories`; each
 * manifest adds its `infection.excludes` and its `infection.mutators`, the named exceptions of a package, merged with
 * the others. The bar is one hundred: a surviving mutant is a missing test or code nothing can reach, and an exception
 * is written by name in a manifest, never by lowering the bar.
 *
 * Each manifest may give its `infection.timeout`, the seconds a mutant's tests may take before it counts as timed
 * out: the configuration takes the longest of the packages analysed, and leaves Infection's own ten seconds when none
 * gives one.
 *
 * The initial test run, which collects the coverage of the whole suite, gets the memory limit of the root's
 * `infection.memoryLimit`, 4G by default: a suite of tens of thousands of tests under coverage outgrows the limit of a
 * php.ini. The limit is a php.ini value — a number of bytes, with K, M or G — or -1 for none.
 */
final readonly class InfectionConfig
{
    public const int MINIMUM_MSI = 100;

    /**
     * The memory limit of Infection and of its initial test run when the root's manifest names none.
     */
    public const string MEMORY_LIMIT = '4G';

    /**
     * @param string|null $phpUnitDirectory the directory of the PHPUnit configuration Infection reads; the root's by default
     * @param bool        $loadXdebug       whether the initial test run loads Xdebug, which this PHP has but does not load
     */
    public function __construct(private Workspace $workspace, private ?string $phpUnitDirectory = null, private bool $loadXdebug = false)
    {
    }

    /**
     * Whether the initial test run has to load Xdebug itself: PHP loads no coverage driver, and Xdebug is installed.
     *
     * @param list<string> $loaded the extensions PHP loads, as get_loaded_extensions() names them
     */
    public static function needsXdebug(array $loaded, string $extensionDirectory): bool
    {
        return [] === array_intersect(['pcov', 'xdebug'], $loaded) && is_file($extensionDirectory.'/xdebug.so');
    }

    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $root = $this->workspace->root;
        $excludes = [];
        $mutators = ['@default' => true];
        $timeout = null;

        foreach ($this->workspace->analysed() as $package) {
            array_push($excludes, ...$package->manifest->strings('infection', 'excludes'));
            $mutators = self::merge($mutators, $package->manifest->map('infection', 'mutators'));
            $timeout = max($timeout, $this->timeout($package));
        }

        $options = $root->manifest->get('infection', 'testFrameworkOptions');
        $schema = $root->path('vendor-bin/infection/vendor/infection/infection/resources/schema.json');

        return array_filter([
            '$schema' => is_file($schema) ? $schema : null,
            // Infection's schema wants an object with its directories, even none: a data package has no code.
            'source' => array_filter([
                'directories' => $this->directories(),
                'excludes' => array_values(array_unique($excludes)),
            ], static fn (array $value, string $key): bool => 'directories' === $key || [] !== $value, \ARRAY_FILTER_USE_BOTH),
            'phpUnit' => ['configDir' => $this->phpUnitDirectory ?? $root->dir],
            'testFrameworkOptions' => \is_string($options) ? $options : '--testsuite=Unit',
            'initialTestsPhpOptions' => '-d memory_limit='.$this->memoryLimit().($this->loadXdebug ? ' -d zend_extension=xdebug.so' : ''),
            'minMsi' => self::MINIMUM_MSI,
            'minCoveredMsi' => self::MINIMUM_MSI,
            'timeout' => $timeout,
            'logs' => [
                'text' => $this->textLog(),
                'summary' => $root->path('var/infection/summary.log'),
                'html' => $root->path('var/infection/infection.html'),
            ],
            'tmpDir' => $root->path('var/infection/tmp'),
            'mutators' => $mutators,
        ], static fn (mixed $value): bool => null !== $value);
    }

    /**
     * The log of the mutants that were not killed, each with its diff, as plain text.
     */
    public function textLog(): string
    {
        return $this->workspace->root->path('var/infection/infection.log');
    }

    /**
     * The source directories Infection mutates, absolute: those of every package analysed, or its manifest's
     * `infection.directories`.
     *
     * @return list<string>
     */
    public function directories(): array
    {
        $directories = [];

        foreach ($this->workspace->analysed() as $package) {
            $declared = $package->manifest->strings('infection', 'directories');
            array_push($directories, ...([] === $declared ? $package->sourceDirectories() : array_map($package->path(...), $declared)));
        }

        return array_values(array_unique($directories));
    }

    /**
     * The root's `infection.memoryLimit`, else 4G: a php.ini value, digits with an optional K, M or G, or -1.
     */
    public function memoryLimit(): string
    {
        $limit = $this->workspace->root->manifest->get('infection', 'memoryLimit');

        if (null === $limit) {
            return self::MEMORY_LIMIT;
        }

        if (!\is_string($limit) || 1 !== preg_match('/^(?:-1|[1-9]\d*[KMG]?)$/D', $limit)) {
            throw new InvalidManifest('infection.memoryLimit is a memory limit of php.ini, such as 4G, 512M or -1.');
        }

        return $limit;
    }

    /**
     * The `infection.timeout` of a package, in seconds, or null when it gives none.
     */
    private function timeout(Package $package): ?int
    {
        $timeout = $package->manifest->get('infection', 'timeout');

        if (null === $timeout) {
            return null;
        }

        if (!\is_int($timeout) || $timeout < 1) {
            throw new InvalidManifest(\sprintf('infection.timeout of %s is a number of seconds, a positive integer.', $package->name));
        }

        return $timeout;
    }

    public function json(): string
    {
        try {
            return json_encode($this->build(), \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR)."\n";
        } catch (JsonException $jsonException) {
            throw new InvalidManifest('The infection sections cannot be written as JSON: '.$jsonException->getMessage(), $jsonException->getCode(), previous: $jsonException);
        }
    }

    /**
     * Maps merged key by key, lists concatenated without duplicates, scalars replaced.
     *
     * @param array<array-key, mixed> $into
     * @param array<array-key, mixed> $from
     *
     * @return array<array-key, mixed>
     */
    public static function merge(array $into, array $from): array
    {
        if (array_is_list($into) && array_is_list($from)) {
            return array_values(array_unique([...$into, ...$from], \SORT_REGULAR));
        }

        foreach ($from as $key => $value) {
            $existing = $into[$key] ?? null;
            $into[$key] = \is_array($existing) && \is_array($value) ? self::merge($existing, $value) : $value;
        }

        return $into;
    }
}
