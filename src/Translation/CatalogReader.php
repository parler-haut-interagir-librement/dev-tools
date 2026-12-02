<?php

declare(strict_types=1);

namespace Phil\DevTools\Translation;

use Error;
use Phil\DevTools\Docs\Finding;
use Phil\DevTools\Workspace\Package;
use Symfony\Component\Translation\Exception\ExceptionInterface;
use Symfony\Component\Translation\Loader\FileLoader;
use Symfony\Component\Translation\Loader\JsonFileLoader;
use Symfony\Component\Translation\Loader\PhpFileLoader;
use Symfony\Component\Translation\Loader\YamlFileLoader;

/**
 * Reads the catalogs under `translations/` of a package, with the loaders of Symfony: the files named
 * `<domain>[+intl-icu].<locale>.<format>`, the format being `php`, `yaml`, `yml` or `json`. A file whose name does not
 * follow the pattern is left alone; one that does not load — a syntax error, a PHP file that returns no array —
 * is a finding.
 */
final class CatalogReader
{
    public const string DIRECTORY = 'translations';

    public const string UNREADABLE = 'catalog-unreadable';

    private const string NAME = '/^(?<domain>[^.+]+)(?<icu>\+intl-icu)?\.(?<locale>[a-z]{2,3}(?:[_-][A-Za-z0-9]{2,8})*)\.(?<format>php|ya?ml|json)$/';

    /**
     * @return array{list<Catalog>, list<Finding>}
     */
    public function read(Package $package): array
    {
        $catalogs = [];
        $findings = [];

        foreach ($package->filesUnder(self::DIRECTORY) as $file) {
            if (1 !== preg_match(self::NAME, basename($file), $name) || self::DIRECTORY !== \dirname($file)) {
                continue;
            }

            $domain = $name['domain'].$name['icu'];

            try {
                $messages = $this->loader($name['format'])->load($package->path($file), $name['locale'], $domain)->all($domain);
            } catch (Error|ExceptionInterface $exception) {
                $findings[] = new Finding(self::UNREADABLE, $file, null, str_replace($package->dir.'/', '', $exception->getMessage()));

                continue;
            }

            $catalogs[] = new Catalog($file, $name['domain'], $name['locale'], '' !== $name['icu'], array_map(static fn (mixed $message): string => \is_scalar($message) ? (string) $message : '', $messages));
        }

        return [$catalogs, $findings];
    }

    private function loader(string $format): FileLoader
    {
        return match ($format) {
            'php' => new PhpFileLoader(),
            'json' => new JsonFileLoader(),
            default => new YamlFileLoader(),
        };
    }
}
