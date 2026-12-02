<?php

declare(strict_types=1);

namespace Phil\DevTools\Translation;

/**
 * One translation catalog of a package: its file, relative to the package, the domain and the locale its name gives,
 * whether its messages are ICU messages — a domain ending with `+intl-icu` — and its messages by key.
 */
final readonly class Catalog
{
    /**
     * @param array<array-key, string> $messages the messages by key; PHP turns a key made of digits into an integer
     */
    public function __construct(
        public string $file,
        public string $domain,
        public string $locale,
        public bool $icu,
        public array $messages,
    ) {
    }
}
