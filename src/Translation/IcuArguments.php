<?php

declare(strict_types=1);

namespace Phil\DevTools\Translation;

/**
 * The arguments with sub-messages of an ICU message — `plural`, `selectordinal` and `select` —, each with its name,
 * its type and its selectors in the order written, those nested in a sub-message included.
 *
 * The reading follows the apostrophe rules of ICU: `''` is an apostrophe, and an apostrophe before `{`, `}`, `|`, or
 * `#` inside a plural, quotes up to the next lone apostrophe. It is linear in the length of the message, and refuses a
 * message whose braces do not balance or whose arguments nest deeper than {@see self::MAX_DEPTH}.
 */
final class IcuArguments
{
    /** The deepest nesting of arguments read; a message nested deeper is refused. */
    public const int MAX_DEPTH = 32;

    /** The argument types whose style is a list of selectors, each with its sub-message. */
    private const array COMPLEX = ['plural', 'selectordinal', 'select'];

    private int $offset = 0;

    private readonly int $length;

    /** @var list<array{string, string, list<string>}> */
    private array $found = [];

    private function __construct(private readonly string $message)
    {
        $this->length = \strlen($message);
    }

    /**
     * The arguments with sub-messages, as `[name, type, selectors]`, or null when the braces do not balance or the
     * arguments nest too deep.
     *
     * @return list<array{string, string, list<string>}>|null
     */
    public static function read(string $message): ?array
    {
        $reader = new self($message);

        return $reader->text(0, false, false) ? $reader->found : null;
    }

    /**
     * Reads message text up to its end or, in a sub-message, up to the closing brace, which it leaves to the caller.
     */
    private function text(int $depth, bool $nested, bool $inPlural): bool
    {
        while ($this->offset < $this->length) {
            $character = $this->message[$this->offset];

            if ('}' === $character) {
                return $nested;
            }

            if ('{' === $character) {
                if (!$this->argument($depth + 1)) {
                    return false;
                }

                continue;
            }

            if ("'" === $character) {
                $this->apostrophe($inPlural);

                continue;
            }

            ++$this->offset;
        }

        return !$nested;
    }

    /**
     * Skips an apostrophe: a doubled one, a quoted literal up to the next lone apostrophe, or one that quotes nothing.
     */
    private function apostrophe(bool $inPlural): void
    {
        $next = $this->message[$this->offset + 1] ?? '';

        if ("'" === $next) {
            $this->offset += 2;

            return;
        }

        if ('{' !== $next && '}' !== $next && '|' !== $next && (!$inPlural || '#' !== $next)) {
            ++$this->offset;

            return;
        }

        for ($this->offset += 2; $this->offset < $this->length; ++$this->offset) {
            if ("'" !== $this->message[$this->offset]) {
                continue;
            }

            if ("'" !== ($this->message[$this->offset + 1] ?? '')) {
                ++$this->offset;

                return;
            }

            ++$this->offset;
        }
    }

    /**
     * Reads an argument from its opening brace to its closing one, included.
     */
    private function argument(int $depth): bool
    {
        if ($depth > self::MAX_DEPTH) {
            return false;
        }

        ++$this->offset;
        $name = trim($this->until(',}'));

        if ($this->offset >= $this->length) {
            return false;
        }

        if ('}' === $this->message[$this->offset++]) {
            return true;
        }

        $type = strtolower(trim($this->until(',}')));

        if ($this->offset >= $this->length) {
            return false;
        }

        if ('}' === $this->message[$this->offset++]) {
            return true;
        }

        if (!\in_array($type, self::COMPLEX, true)) {
            return $this->style();
        }

        $index = \count($this->found);
        $this->found[] = [$name, $type, []];
        $selectors = $this->selectors($depth, 'select' !== $type);

        if (null === $selectors) {
            return false;
        }

        $this->found[$index][2] = $selectors;

        return true;
    }

    /**
     * Reads the selectors of a complex argument and their sub-messages, up to its closing brace, included.
     *
     * @return list<string>|null
     */
    private function selectors(int $depth, bool $plural): ?array
    {
        $selectors = [];

        while (true) {
            $this->skipSpaces();

            if ($this->offset >= $this->length) {
                return null;
            }

            if ('}' === $this->message[$this->offset]) {
                ++$this->offset;

                return $selectors;
            }

            $selector = $this->until(" \t\r\n{}");

            if ($plural && str_starts_with($selector, 'offset:')) {
                if ('offset:' === $selector) {
                    $this->skipSpaces();
                    $this->until(" \t\r\n{}");
                }

                continue;
            }

            $this->skipSpaces();

            if ('' === $selector || '{' !== ($this->message[$this->offset] ?? '')) {
                return null;
            }

            ++$this->offset;

            if (!$this->text($depth, true, $plural) || $this->offset >= $this->length) {
                return null;
            }

            ++$this->offset;
            $selectors[] = $selector;
        }
    }

    /**
     * Skips the style of a simple argument, such as `::currency/EUR` or `short`, up to its closing brace, included.
     */
    private function style(): bool
    {
        $braces = 0;

        while ($this->offset < $this->length) {
            $character = $this->message[$this->offset];

            if ("'" === $character) {
                $this->apostrophe(false);

                continue;
            }

            ++$this->offset;

            if ('{' === $character) {
                ++$braces;
            } elseif ('}' === $character && 0 === $braces--) {
                return true;
            }
        }

        return false;
    }

    /**
     * Reads up to the first of the characters given, left in place, or to the end.
     */
    private function until(string $characters): string
    {
        $span = strcspn($this->message, $characters, $this->offset);
        $read = substr($this->message, $this->offset, $span);
        $this->offset += $span;

        return $read;
    }

    private function skipSpaces(): void
    {
        $this->offset += strspn($this->message, " \t\r\n", $this->offset);
    }
}
