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
        $fuzzer = DevTools::directory().'/vendor-bin/fuzzer/vendor/bin/php-fuzzer';

        if (!is_file($fuzzer)) {
            self::markTestSkipped('php-fuzzer is not installed in vendor-bin/fuzzer.');
        }

        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', '{"name": "phil/example", "autoload": {"psr-4": {"Phil\\\\Example\\\\": "src/"}}}');
        $this->put($root.'/phil-dev.php', "<?php return ['fuzz' => ['targets' => ['flat' => 'tests/Fuzz/flat.php']]];");
        $this->put($root.'/src/.keep', '');
        $this->put($root.'/vendor/autoload.php', '<?php');
        $this->put($root.'/tests/Fuzz/flat.php', "<?php require getenv('PHIL_DEV_AUTOLOAD'); \$config->setTarget(static function (string \$input): void {});");
        $this->put($root.'/vendor-bin/fuzzer/vendor/bin/php-fuzzer', "#!/bin/sh\nexec ".escapeshellarg(\PHP_BINARY).' '.escapeshellarg($fuzzer)." \"\$@\"\n");
        chmod($root.'/vendor-bin/fuzzer/vendor/bin/php-fuzzer', 0o755);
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
}
