<?php

declare(strict_types=1);

namespace Phil\DevTools\Translation;

use MessageFormatter;

/**
 * The plural categories a locale needs for whole numbers, as ICU applies them: `one` and `other` in English and in
 * French, `one`, `few`, `many` and `other` in Polish.
 *
 * ICU is asked rather than a table copied: each whole number from 0 to {@see self::LAST} is formatted with a message
 * that names every category, and the categories that come out are the ones a plural needs. A category ICU only gives
 * to larger numbers, such as `many` for a million in French, is welcome in a message and never required, as the
 * explicit cases such as `=0` are. The answer for each locale is kept by the instance.
 */
final class PluralCategories
{
    /** The largest whole number asked about. */
    public const int LAST = 1000;

    /** Every plural category of CLDR, in its order. */
    public const array ALL = ['zero', 'one', 'two', 'few', 'many', 'other'];

    /** @var array<string, list<string>> */
    private array $known = [];

    /**
     * @return list<string>
     */
    public function of(string $locale): array
    {
        return $this->known[$locale] ??= $this->ask($locale);
    }

    /**
     * @return list<string>
     */
    private function ask(string $locale): array
    {
        $choices = implode(' ', array_map(static fn (string $category): string => $category.'{'.$category.'}', self::ALL));
        $formatter = new MessageFormatter($locale, '{n, plural, '.$choices.'}');
        // ICU requires `other` of every plural, even where no whole number takes it, as in Polish.
        $found = ['other'];

        for ($number = 0; $number <= self::LAST; ++$number) {
            $found[] = $formatter->format(['n' => $number]);
        }

        return array_values(array_intersect(self::ALL, $found));
    }
}
