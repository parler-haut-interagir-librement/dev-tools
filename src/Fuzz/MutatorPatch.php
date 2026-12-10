<?php

declare(strict_types=1);

namespace Phil\DevTools\Fuzz;

/**
 * The autoloader of a patched copy of the mutator of nikic/php-fuzzer 0.0.11, so that the fuzzer runs under PHP 8.5.
 *
 * The mutator reads an integer from the input, adds a small number to it, sometimes negates it, and packs it back. Past
 * PHP_INT_MAX, or negating PHP_INT_MIN, the integer becomes a float, which PHP 8.5 warns it cannot cast to an int. The
 * fuzzer turns the warning into an Error outside the target: the run dies, and its last input is filed as a crash of the
 * target. The copy saturates the integer instead, a boundary value still worth trying.
 *
 * The launcher `resources/fuzz/php-fuzzer.php` requires this file alone, before the fuzzer's autoloader takes over: it
 * uses no other class of phil/dev-tools, whose dependencies the fuzzer's own may contradict.
 */
final readonly class MutatorPatch
{
    public const string MUTATOR = 'PhpFuzzer\Mutation\Mutator';

    public const string UNSAFE = '\pack($packCode, $int)';

    public const string SAFE = '\pack($packCode, \is_float($int) ? ($int > 0 ? \PHP_INT_MAX : \PHP_INT_MIN) : $int)';

    /**
     * @param string $original  the mutator's file in the fuzzer's vendor directory
     * @param string $directory where the patched copy is written, under a name its content gives
     */
    public function __construct(private string $original, private string $directory)
    {
    }

    /**
     * The mutator's source with the cast made safe, or null once the source no longer packs the integer that way exactly
     * once: a version fixed upstream, or changed, runs as it is.
     */
    public static function patched(string $source): ?string
    {
        return 1 === substr_count($source, self::UNSAFE) ? str_replace(self::UNSAFE, self::SAFE, $source) : null;
    }

    /**
     * Loads the patched copy for the mutator, and nothing for another class or a source it does not know: the
     * fuzzer's autoloader then loads the original.
     */
    public function __invoke(string $class): void
    {
        if (self::MUTATOR !== $class) {
            return;
        }

        $source = file_get_contents($this->original);
        $patched = false === $source ? null : self::patched($source);

        if (null === $patched) {
            return;
        }

        $copy = $this->directory.'/Mutator-'.hash('xxh128', $patched).'.php';

        if (!is_file($copy)) {
            if (!is_dir($this->directory)) {
                mkdir($this->directory, recursive: true);
            }

            // Renamed into place whole: two runs of phil-dev at once never require a half-written copy.
            $partial = $copy.'.'.getmypid();
            file_put_contents($partial, $patched);
            rename($partial, $copy);
        }

        require $copy;
    }
}
