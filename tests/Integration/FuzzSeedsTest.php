<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Integration;

use Ergebnis\PHPUnit\SlowTestDetector\Attribute\MaximumDuration;
use Phil\DevTools\Command\FuzzCommand;
use Phil\DevTools\Console\Application;
use Phil\DevTools\DevTools;
use Phil\DevTools\Tests\Unit\Support\TemporaryDirectory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Question 7 of round 103: the named seeds of a corpus were still deleted after a run. php-fuzzer, the real one, runs on
 * a target whose every input has the same features: it reduces each seed to a shorter input and deletes the seed it
 * reduced — in the working copy under var/, never in the committed corpus.
 */
#[CoversClass(FuzzCommand::class)]
final class FuzzSeedsTest extends TestCase
{
    use TemporaryDirectory;

    // php-fuzzer runs in a process of its own.
    #[MaximumDuration(5000)]
    public function testTheNamedSeedsOutliveARunThatReducesThem(): void
    {
        $root = $this->workspaceWithTheFuzzer();
        $this->put($root.'/tests/Fuzz/flat.php', "<?php require getenv('PHIL_DEV_AUTOLOAD'); \$config->setTarget(static function (string \$input): void {});");
        $seeds = [
            'seed-long-line.txt' => str_repeat('a long line the fuzzer shortens ', 4),
            'nested/seed-table.txt' => "| a | b |\n|---|---|\n| 1 | 2 |\n",
        ];

        foreach ($seeds as $path => $content) {
            $this->put($root.'/tests/Fuzz/corpus/flat/'.$path, $content);
        }

        $tester = new CommandTester(new Application($root)->find('fuzz'));

        self::assertSame(0, $tester->execute(['--budget' => '30', '--max-runs' => '20000']), $tester->getDisplay());

        foreach ($seeds as $path => $content) {
            self::assertSame($content, file_get_contents($root.'/tests/Fuzz/corpus/flat/'.$path), $path);
        }

        self::assertSame(['.', '..', 'nested', 'seed-long-line.txt'], scandir($root.'/tests/Fuzz/corpus/flat'));
        self::assertSame(['.', '..', 'seed-table.txt'], scandir($root.'/tests/Fuzz/corpus/flat/nested'));
        // The run did reduce a seed: without the copy, the corpus would have lost it.
        $kept = array_filter(array_keys($seeds), static fn (string $path): bool => is_file($root.'/var/phil-dev/fuzz/example/flat/corpus/'.$path));
        self::assertLessThan(\count($seeds), \count($kept), $tester->getDisplay());
    }

    /**
     * Question 6 of round 109: a crash failed nothing, php-fuzzer exiting with 0 after it, and under PHP 8.5 the fuzzer
     * died in its own mutator. The target throws an Error, which php-fuzzer does not allow, on every input, and checks it runs with the patched mutator.
     */
    #[MaximumDuration(5000)]
    public function testACrashFailsTheRunAndTheMutatorIsPatched(): void
    {
        $root = $this->workspaceWithTheFuzzer();
        $this->put($root.'/tests/Fuzz/flat.php', <<<'PHP'
            <?php
            require getenv('PHIL_DEV_AUTOLOAD');
            file_put_contents(__DIR__.'/mutator.txt', new ReflectionClass(PhpFuzzer\Mutation\Mutator::class)->getFileName());
            $config->setTarget(static function (string $input): void {
                throw new Error('Every input crashes.');
            });
            PHP);
        $tester = new CommandTester(new Application($root)->find('fuzz'));

        self::assertSame(1, $tester->execute(['--budget' => '30', '--max-runs' => '50']), $tester->getDisplay());
        self::assertStringContainsString('example:flat crashed: its input is in '.$root.'/var/phil-dev/fuzz/example/flat', $tester->getDisplay());
        self::assertNotSame([], glob($root.'/var/phil-dev/fuzz/example/flat/crash-*.txt'));
        self::assertStringStartsWith($root.'/var/phil-dev/fuzz/php-fuzzer/Mutator-', (string) file_get_contents($root.'/tests/Fuzz/mutator.txt'));

        // A seed that crashes stops php-fuzzer before it fuzzes, without a crash file, and with 0 as well.
        foreach ((array) glob($root.'/var/phil-dev/fuzz/example/flat/crash-*.txt') as $crash) {
            unlink((string) $crash);
        }

        $this->put($root.'/tests/Fuzz/corpus/flat/seed.txt', 'seed');

        self::assertSame(1, $tester->execute(['--budget' => '30', '--max-runs' => '50']), $tester->getDisplay());
        self::assertSame([], glob($root.'/var/phil-dev/fuzz/example/flat/crash-*.txt'));
    }

    /**
     * A package with the fuzz target flat, whose vendor-bin/fuzzer/ is the php-fuzzer of this repository.
     */
    private function workspaceWithTheFuzzer(): string
    {
        $autoload = DevTools::directory().'/vendor-bin/fuzzer/vendor/autoload.php';

        if (!is_file($autoload)) {
            self::markTestSkipped('php-fuzzer is not installed in vendor-bin/fuzzer.');
        }

        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', '{"name": "phil/example", "autoload": {"psr-4": {"Phil\\\\Example\\\\": "src/"}}}');
        $this->put($root.'/phil-dev.php', "<?php return ['fuzz' => ['targets' => ['flat' => 'tests/Fuzz/flat.php']]];");
        $this->put($root.'/src/.keep', '');
        $this->put($root.'/vendor/autoload.php', '<?php');
        $this->put($root.'/vendor-bin/fuzzer/vendor/autoload.php', '<?php return require '.var_export($autoload, true).';');

        return $root;
    }
}
