<?php

declare(strict_types=1);

namespace Phil\DevTools\Translation;

use IntlException;
use InvalidArgumentException;
use MessageFormatter;
use Phil\DevTools\Docs\Finding;
use Phil\DevTools\Workspace\Package;
use Symfony\Component\Translation\Formatter\MessageFormatter as SymfonyFormatter;

/**
 * Checks the translation catalogs of a package, as a translator would use them:
 *
 *  - each message of an ICU catalog compiles with the `MessageFormatter` of intl;
 *  - each plural argument of an ICU message has the categories the locale needs for whole numbers, as ICU applies
 *    them ({@see PluralCategories}), once for each argument name;
 *  - an ICU plural or select sits in an ICU catalog, where the translator reads it;
 *  - each message of another catalog that holds a pipe — `{1}One|]1,Inf[Many` — formats with `%count%` set to each of
 *    the {@see self::NUMBERS}, as `trans()` does: an interval that leaves a number out throws;
 *  - the English and the French catalogs of a domain hold the same keys, an English sentence used as a key aside.
 *
 * The instance keeps the plural categories it asked ICU for: one checks a run, then is dropped.
 */
final readonly class CatalogChecker
{
    /** The numbers each message with a pipe is formatted with: none, one, a few, a fraction and a large number. */
    public const array NUMBERS = [0, 1, 2, 1.5, 1000000];

    /** The locale whose keys every other compared catalog holds, and the locale compared with it. */
    public const string SOURCE = 'en';

    public const string TARGET = 'fr';

    public const string ICU = 'catalog-icu';

    public const string PLURAL = 'catalog-plural';

    public const string ICU_OUTSIDE = 'catalog-icu-outside';

    public const string CHOICE = 'catalog-choice';

    public const string KEYS = 'catalog-keys';

    private PluralCategories $categories;

    private SymfonyFormatter $formatter;

    public function __construct(private CatalogReader $reader = new CatalogReader())
    {
        $this->categories = new PluralCategories();
        $this->formatter = new SymfonyFormatter();
    }

    /**
     * @return array{int, list<Finding>} the number of catalogs read and the findings
     */
    public function check(Package $package): array
    {
        [$catalogs, $findings] = $this->reader->read($package);

        foreach ($catalogs as $catalog) {
            foreach ($catalog->messages as $key => $message) {
                $key = (string) $key;
                array_push($findings, ...($catalog->icu ? $this->icu($catalog, $key, $message) : $this->pipes($catalog, $key, $message)));
            }
        }

        return [\count($catalogs), [...$findings, ...$this->keys($catalogs)]];
    }

    /**
     * @return list<Finding>
     */
    private function icu(Catalog $catalog, string $key, string $message): array
    {
        try {
            new MessageFormatter($catalog->locale, $message);
        } catch (IntlException $intlException) {
            return [new Finding(self::ICU, $catalog->file, null, \sprintf('“%s” does not compile: %s.', $key, $intlException->getMessage()))];
        }

        $findings = [];
        $reported = [];
        $needed = $this->categories->of($catalog->locale);

        foreach (IcuArguments::read($message) ?? [] as [$name, $type, $selectors]) {
            $missing = array_values(array_diff($needed, $selectors));

            if ('plural' === $type && [] !== $missing && !isset($reported[$name])) {
                $findings[] = new Finding(self::PLURAL, $catalog->file, null, \sprintf('“%s”: the plural of “%s” lacks %s, which %s needs.', $key, $name, implode(', ', $missing), $catalog->locale));
                $reported[$name] = true;
            }
        }

        return $findings;
    }

    /**
     * @return list<Finding>
     */
    private function pipes(Catalog $catalog, string $key, string $message): array
    {
        foreach (IcuArguments::read($message) ?? [] as [$name, $type]) {
            return [new Finding(self::ICU_OUTSIDE, $catalog->file, null, \sprintf('“%s” holds the ICU %s “%s”, and the domain is not +intl-icu: the translator prints it as it is.', $key, $type, $name))];
        }

        if (1 !== preg_match('/(?<!\|)\|(?!\|)/', $message)) {
            return [];
        }

        $findings = [];

        foreach (self::NUMBERS as $number) {
            try {
                $this->formatter->format($message, $catalog->locale, ['%count%' => $number]);
            } catch (InvalidArgumentException) {
                $findings[] = new Finding(self::CHOICE, $catalog->file, null, \sprintf('“%s” has no form for %%count%% = %s in %s.', $key, $number, $catalog->locale));
            }
        }

        return $findings;
    }

    /**
     * The keys of a domain that the English catalogs hold and the French ones do not, and the reverse. A key the
     * English catalogs leave out is not reported when it holds a space: it is then an English sentence, which the
     * translator prints as it is, as Symfony's validators do.
     *
     * @param list<Catalog> $catalogs
     *
     * @return list<Finding>
     */
    private function keys(array $catalogs): array
    {
        /** @var array<array-key, array<string, array{string, array<array-key, true>}>> $domains domain => locale => [file, keys] */
        $domains = [];

        foreach ($catalogs as $catalog) {
            if (self::SOURCE === $catalog->locale || self::TARGET === $catalog->locale) {
                $keys = $domains[$catalog->domain][$catalog->locale][1] ?? [];
                $domains[$catalog->domain][$catalog->locale] = [$catalog->file, $keys + array_fill_keys(array_keys($catalog->messages), true)];
            }
        }

        $findings = [];

        foreach ($domains as $domain => $locales) {
            // PHP turns a domain made of digits into an integer key.
            $domain = (string) $domain;
            $source = $locales[self::SOURCE] ?? null;
            $target = $locales[self::TARGET] ?? null;

            if (null === $target) {
                $findings[] = new Finding(self::KEYS, $source[0] ?? '', null, \sprintf('The domain “%s” has no %s catalog.', $domain, self::TARGET));

                continue;
            }

            if (null !== $source) {
                $findings = [...$findings, ...$this->missing($domain, $source, $target[1], self::TARGET)];
            }

            $sentences = array_filter(array_keys($target[1]), static fn (int|string $key): bool => 1 === preg_match('/\s/u', (string) $key));
            $findings = [...$findings, ...$this->missing($domain, $target, ($source[1] ?? []) + array_fill_keys($sentences, true), self::SOURCE)];
        }

        return $findings;
    }

    /**
     * The finding for the keys of a catalog that the other locale lacks, if any.
     *
     * @param array{string, array<array-key, true>} $catalog
     * @param array<array-key, true>                $other
     *
     * @return list<Finding>
     */
    private function missing(string $domain, array $catalog, array $other, string $locale): array
    {
        $missing = array_keys(array_diff_key($catalog[1], $other));

        if ([] === $missing) {
            return [];
        }

        $quoted = array_map(static fn (int|string $key): string => '“'.$key.'”', $missing);

        return [new Finding(self::KEYS, $catalog[0], null, \sprintf('%s of the domain “%s” not in %s: %s', 1 === \count($missing) ? 'One key' : \count($missing).' keys', $domain, $locale, implode(', ', $quoted)))];
    }
}
