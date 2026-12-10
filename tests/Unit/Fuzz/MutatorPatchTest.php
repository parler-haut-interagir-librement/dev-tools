<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Fuzz;

use Phil\DevTools\Fuzz\MutatorPatch;
use Phil\DevTools\Tests\Unit\Support\TemporaryDirectory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Question 6 of round 109: under PHP 8.5, php-fuzzer died in its own mutator, on a float it packed as an int, and filed
 * its last input as a crash of the target.
 */
#[CoversClass(MutatorPatch::class)]
final class MutatorPatchTest extends TestCase
{
    use TemporaryDirectory;

    private const string MUTATOR = <<<'PHP'
        <?php

        namespace PhpFuzzer\Mutation;

        final class Mutator
        {
            public static function packed(string $packCode, int|float $int): string
            {
                return \pack($packCode, $int);
            }
        }
        PHP;

    public function testThePackedIntegerSaturates(): void
    {
        self::assertSame(str_replace('\pack($packCode, $int)', '\pack($packCode, \is_float($int) ? ($int > 0 ? \PHP_INT_MAX : \PHP_INT_MIN) : $int)', self::MUTATOR), MutatorPatch::patched(self::MUTATOR));
    }

    public function testASourceThatNoLongerPacksTheIntegerRunsAsItIs(): void
    {
        self::assertNull(MutatorPatch::patched('<?php return \pack($packCode, (int) $int);'));
        self::assertNull(MutatorPatch::patched('<?php \pack($packCode, $int); \pack($packCode, $int);'));
    }

    /**
     * The mutator of php-fuzzer 0.0.11, as vendor-bin/fuzzer installs it, packs the integer exactly once.
     */
    public function testTheInstalledMutatorIsPatched(): void
    {
        $mutator = \dirname(__DIR__, 3).'/vendor-bin/fuzzer/vendor/nikic/php-fuzzer/src/Mutation/Mutator.php';

        if (!is_file($mutator)) {
            self::markTestSkipped('php-fuzzer is not installed in vendor-bin/fuzzer.');
        }

        self::assertNotNull(MutatorPatch::patched((string) file_get_contents($mutator)));
    }

    // The test defines PhpFuzzer\Mutation\Mutator, which another test of the same process would find already loaded.
    #[RunInSeparateProcess]
    public function testTheMutatorLoadsFromAPatchedCopy(): void
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/Mutator.php', self::MUTATOR);
        $patches = $root.'/var/patches';
        $loader = new MutatorPatch($root.'/Mutator.php', $patches);

        $loader('PhpFuzzer\Mutation\Other');
        self::assertDirectoryDoesNotExist($patches);

        $loader(MutatorPatch::MUTATOR);

        $copies = (array) glob($patches.'/Mutator-*.php');
        self::assertSame([$patches.'/Mutator-'.hash('xxh128', (string) MutatorPatch::patched(self::MUTATOR)).'.php'], $copies);
        self::assertSame(['.', '..', basename($copies[0])], scandir($patches));
        self::assertSame((string) MutatorPatch::patched(self::MUTATOR), file_get_contents($copies[0]));
        // Through reflection: the class exists only once the test has loaded it.
        $packed = new ReflectionMethod(MutatorPatch::MUTATOR, 'packed');
        self::assertSame($copies[0], $packed->getFileName());
        self::assertSame(pack('J', \PHP_INT_MAX), $packed->invoke(null, 'J', \PHP_INT_MAX + 10));
        self::assertSame(pack('J', \PHP_INT_MIN), $packed->invoke(null, 'J', -(float) \PHP_INT_MAX * 2));
        self::assertSame(pack('J', 42), $packed->invoke(null, 'J', 42));
    }

    /**
     * A copy written by an earlier run is required as it is, not written again.
     */
    #[RunInSeparateProcess]
    public function testAnExistingCopyIsReused(): void
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/Mutator.php', self::MUTATOR);
        $copy = $root.'/patches/Mutator-'.hash('xxh128', (string) MutatorPatch::patched(self::MUTATOR)).'.php';
        $this->put($copy, '<?php namespace PhpFuzzer\Mutation; final class Mutator { public const string FROM = "earlier run"; }');

        new MutatorPatch($root.'/Mutator.php', $root.'/patches')(MutatorPatch::MUTATOR);

        self::assertSame('earlier run', \constant(MutatorPatch::MUTATOR.'::FROM'));
    }

    public function testAnUnknownSourceLoadsNothing(): void
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/Mutator.php', '<?php // a mutator fixed upstream');

        new MutatorPatch($root.'/Mutator.php', $root.'/patches')(MutatorPatch::MUTATOR);

        self::assertDirectoryDoesNotExist($root.'/patches');
        self::assertFalse(class_exists(MutatorPatch::MUTATOR, false));
    }
}
