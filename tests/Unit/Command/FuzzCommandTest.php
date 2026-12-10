<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Command;

use Phil\DevTools\Command\FuzzCommand;
use Phil\DevTools\DevTools;
use Phil\DevTools\Exception\InvalidManifest;
use Phil\DevTools\Exception\WorkspaceNotFound;
use Phil\DevTools\Process\LocalProcessRunner;
use Phil\DevTools\Process\ProcessResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(FuzzCommand::class)]
final class FuzzCommandTest extends CommandTestCase
{
    public function testNoTarget(): void
    {
        $tester = $this->tester($this->package(), 'fuzz');

        self::assertSame(0, $tester->execute([]));
        self::assertSame("No fuzz target declared: nothing to fuzz.\n", $tester->getDisplay());
        self::assertSame([], $this->runner->runs);
    }

    public function testEveryTargetForItsBudget(): void
    {
        $root = $this->package(['fuzz' => ['targets' => ['markup' => 'tests/Fuzz/markup.php', 'css' => 'tests/Fuzz/css.php'], 'budget' => 30]]);
        $tester = $this->tester($root, 'fuzz', [new ProcessResult(0, timedOut: true), new ProcessResult(1)]);

        self::assertSame(1, $tester->execute([]));
        self::assertSame([
            $this->launcher().'fuzz '.$root.'/tests/Fuzz/markup.php '.$root.'/var/phil-dev/fuzz/example/markup/corpus',
            $this->launcher().'fuzz '.$root.'/tests/Fuzz/css.php '.$root.'/var/phil-dev/fuzz/example/css/corpus',
        ], $this->runner->commands());
        self::assertSame([30, 30], array_column($this->runner->runs, 'timeout'));
        self::assertSame([$root.'/var/phil-dev/fuzz/example/markup', $root.'/var/phil-dev/fuzz/example/css'], array_column($this->runner->runs, 'directory'));
        self::assertSame([
            'PHIL_DEV_AUTOLOAD' => $root.'/vendor/autoload.php',
            'PHIL_DEV_FUZZER_AUTOLOAD' => $root.'/vendor-bin/fuzzer/vendor/autoload.php',
            'PHIL_DEV_FUZZER_PATCHES' => $root.'/var/phil-dev/fuzz/php-fuzzer',
        ], $this->runner->runs[0]['environment']);
        self::assertDirectoryExists($root.'/tests/Fuzz/corpus/css');
        self::assertDirectoryExists($root.'/var/phil-dev/fuzz/example/css');
        self::assertSame("== example:markup, for 30 seconds\n== example:css, for 30 seconds\nexample:css crashed: its input is in ".$root."/var/phil-dev/fuzz/example/css\n", $tester->getDisplay());
    }

    public function testOneTargetWithTheOptions(): void
    {
        $root = $this->package(['fuzz' => ['targets' => ['markup' => 'markup.php', 'css' => 'css.php'], 'corpus' => 'fuzz', 'budget' => 300]]);
        $tester = $this->tester($root, 'fuzz');

        self::assertSame(0, $tester->execute(['targets' => ['css'], '--budget' => '5', '--max-runs' => '100']));
        self::assertSame([$this->launcher().'fuzz '.$root.'/css.php '.$root.'/var/phil-dev/fuzz/example/css/corpus --max-runs 100'], $this->runner->commands());
        self::assertSame(5, $this->runner->runs[0]['timeout']);
        self::assertDirectoryExists($root.'/fuzz/css');
    }

    /**
     * Question 3 of round 107: a single package names its targets as a monorepo does, so the split repository keeps them.
     */
    public function testATargetOfASinglePackageByItsFullName(): void
    {
        $root = $this->package(['fuzz' => ['targets' => ['markup' => 'markup.php', 'css' => 'css.php']]]);
        $tester = $this->tester($root, 'fuzz');

        self::assertSame(0, $tester->execute(['targets' => ['example:markup']]));
        self::assertSame([$this->launcher().'fuzz '.$root.'/markup.php '.$root.'/var/phil-dev/fuzz/example/markup/corpus'], $this->runner->commands());
        self::assertSame("== example:markup, for 60 seconds\n", $tester->getDisplay());
    }

    /**
     * php-fuzzer deletes an input of its corpus once it finds a shorter one with the same features: it works on a copy
     * under var/, refreshed from the seeds before each run, and the committed corpus is never written.
     */
    public function testTheFuzzerWorksOnACopyOfTheSeeds(): void
    {
        $root = $this->package(['fuzz' => ['targets' => ['markup' => 'markup.php']]]);
        $seeds = $root.'/tests/Fuzz/corpus/markup';
        $copy = $root.'/var/phil-dev/fuzz/example/markup/corpus';
        mkdir($seeds.'/nested', recursive: true);
        file_put_contents($seeds.'/seed-empty.txt', '');
        file_put_contents($seeds.'/nested/seed-table.txt', 'new table');
        mkdir($seeds.'/fresh');
        file_put_contents($seeds.'/fresh/seed-list.txt', 'list');
        mkdir($copy.'/nested', recursive: true);
        file_put_contents($copy.'/nested/seed-table.txt', 'old table');
        file_put_contents($copy.'/0f3a9c0f3a9c0f3a9c0f3a9c0f3a9c00.txt', 'found');

        self::assertSame(0, $this->tester($root, 'fuzz')->execute([]));

        self::assertSame([$this->launcher().'fuzz '.$root.'/markup.php '.$copy], $this->runner->commands());
        self::assertSame('', file_get_contents($copy.'/seed-empty.txt'));
        self::assertSame('new table', file_get_contents($copy.'/nested/seed-table.txt'));
        self::assertSame('found', file_get_contents($copy.'/0f3a9c0f3a9c0f3a9c0f3a9c0f3a9c00.txt'));
        self::assertSame('list', file_get_contents($copy.'/fresh/seed-list.txt'));
        self::assertSame(['.', '..', 'fresh', 'nested', 'seed-empty.txt'], scandir($seeds));
        self::assertSame(['.', '..', 'seed-table.txt'], scandir($seeds.'/nested'));
    }

    /**
     * Question 6 of round 109: php-fuzzer exits with 0 after its crashes, and a run stopped at the end of its budget
     * succeeds as well; the crash file written during the run fails it.
     */
    public function testACrashFileWrittenDuringARunFailsIt(): void
    {
        $root = $this->package(['fuzz' => ['targets' => ['markup' => 'markup.php', 'css' => 'css.php']]]);
        $work = $root.'/var/phil-dev/fuzz/example/markup';
        $tester = $this->tester($root, 'fuzz', [new ProcessResult(0, timedOut: true), new ProcessResult(0)]);
        $this->runner->onRun = static function (array $command) use ($work): void {
            if (str_ends_with($command[4], '/markup/corpus')) {
                file_put_contents($work.'/crash-0f3a9c.txt', 'input');
            }
        };

        self::assertSame(1, $tester->execute([]));
        self::assertStringEndsWith("example:markup crashed: its input is in {$work}\n", $tester->getDisplay());
        self::assertStringNotContainsString('example:css crashed', $tester->getDisplay());
    }

    /**
     * A crash found again rewrites its file under the same name: a newer file fails the run as a new one does, the last
     * of several files as the first.
     *
     * @return iterable<string, array{list<string>, string}>
     */
    public static function rewrittenCrashes(): iterable
    {
        // PHP keeps what it last read of a file: the only one is read again after the run.
        yield 'the only crash file' => [['crash-0a.txt'], 'crash-0a.txt'];
        yield 'the last of two' => [['crash-0a.txt', 'crash-0b.txt'], 'crash-0b.txt'];
    }

    /**
     * @param list<string> $files
     */
    #[DataProvider('rewrittenCrashes')]
    public function testACrashFileRewrittenDuringARunFailsIt(array $files, string $rewritten): void
    {
        $root = $this->package(['fuzz' => ['targets' => ['markup' => 'markup.php']]]);
        $work = $root.'/var/phil-dev/fuzz/example/markup';
        mkdir($work, recursive: true);

        foreach ($files as $name) {
            file_put_contents($work.'/'.$name, 'input');
            touch($work.'/'.$name, 1_000_000_000);
        }

        // The result and the runner are built first: loading their classes during the run would read other files, and
        // PHP would forget what it last read of the crash file. The runner writes the file in another process, as the
        // fuzzer does.
        $tester = $this->tester($root, 'fuzz', [new ProcessResult(0, timedOut: true)]);
        $otherProcess = new LocalProcessRunner();
        $this->runner->onRun = static function () use ($otherProcess, $work, $rewritten): void {
            $otherProcess->run(['touch', $work.'/'.$rewritten], $work);
        };

        self::assertSame(1, $tester->execute([]));
    }

    /**
     * A crash file of an earlier run, its input not found again, leaves the run successful: its parser was fixed, or the
     * fuzzer did not reach it this time.
     */
    public function testACrashFileOfAnEarlierRunLeavesItSuccessful(): void
    {
        $root = $this->package(['fuzz' => ['targets' => ['markup' => 'markup.php']]]);
        $crash = $root.'/var/phil-dev/fuzz/example/markup/crash-0f3a9c.txt';
        mkdir(\dirname($crash), recursive: true);
        file_put_contents($crash, 'input');

        $tester = $this->tester($root, 'fuzz');

        self::assertSame(0, $tester->execute([]));
        self::assertSame("== example:markup, for 60 seconds\n", $tester->getDisplay());
    }

    public function testABudgetOfOneSecond(): void
    {
        $root = $this->package(['fuzz' => ['targets' => ['markup' => 'markup.php'], 'budget' => '1']]);

        $this->tester($root, 'fuzz')->execute([]);

        self::assertSame(1, $this->runner->runs[0]['timeout']);
    }

    public function testTheDefaultBudget(): void
    {
        $root = $this->package(['fuzz' => ['targets' => ['markup' => 'markup.php']]]);

        $this->tester($root, 'fuzz')->execute([]);

        self::assertSame(FuzzCommand::DEFAULT_BUDGET, $this->runner->runs[0]['timeout']);
        self::assertSame(60, FuzzCommand::DEFAULT_BUDGET);
    }

    public function testAnUnknownTarget(): void
    {
        $root = $this->package(['fuzz' => ['targets' => ['markup' => 'markup.php', 'css' => 'css.php']]]);

        $this->expectException(WorkspaceNotFound::class);
        $this->expectExceptionMessageIsOrContains('No fuzz target "svg"; the targets are example:markup, example:css.');

        $this->tester($root, 'fuzz')->execute(['targets' => ['svg']]);
    }

    /**
     * Question 21 of round 105b: two members both declared a merge target, and the last one replaced the other.
     */
    public function testTheTargetsOfAMonorepoAreNamedAfterTheirPackage(): void
    {
        $root = $this->fixture('monorepo');
        $this->put($root.'/packages/slug/phil-dev.php', "<?php return ['fuzz' => ['targets' => ['merge' => 'tests/Fuzz/merge.php']]];");
        $this->put($root.'/packages/tilttek-dice/phil-dev.php', "<?php return ['fuzz' => ['targets' => ['merge' => 'tests/Fuzz/merge.php', 'roll' => 'tests/Fuzz/roll.php']]];");
        $tester = $this->tester($root, 'fuzz');

        self::assertSame(0, $tester->execute([]));
        self::assertSame([
            $this->launcher().'fuzz '.$root.'/packages/slug/tests/Fuzz/merge.php '.$root.'/var/phil-dev/fuzz/slug/merge/corpus',
            $this->launcher().'fuzz '.$root.'/packages/tilttek-dice/tests/Fuzz/merge.php '.$root.'/var/phil-dev/fuzz/dice/merge/corpus',
            $this->launcher().'fuzz '.$root.'/packages/tilttek-dice/tests/Fuzz/roll.php '.$root.'/var/phil-dev/fuzz/dice/roll/corpus',
        ], $this->runner->commands());
        self::assertSame([$root.'/var/phil-dev/fuzz/slug/merge', $root.'/var/phil-dev/fuzz/dice/merge', $root.'/var/phil-dev/fuzz/dice/roll'], array_column($this->runner->runs, 'directory'));
        self::assertDirectoryExists($root.'/packages/tilttek-dice/tests/Fuzz/corpus/merge');
        self::assertSame("== slug:merge, for 60 seconds\n== dice:merge, for 60 seconds\n== dice:roll, for 60 seconds\n", $tester->getDisplay());
    }

    public function testATargetOfAMonorepoByItsFullNameOrByItsOwnWhenOnlyOnePackageDeclaresIt(): void
    {
        $root = $this->fixture('monorepo');
        $this->put($root.'/packages/slug/phil-dev.php', "<?php return ['fuzz' => ['targets' => ['merge' => 'merge.php']]];");
        $this->put($root.'/packages/tilttek-dice/phil-dev.php', "<?php return ['fuzz' => ['targets' => ['merge' => 'merge.php', 'roll' => 'roll.php']]];");
        $tester = $this->tester($root, 'fuzz');

        self::assertSame(0, $tester->execute(['targets' => ['roll', 'slug:merge']]));
        self::assertSame([
            $this->launcher().'fuzz '.$root.'/packages/tilttek-dice/roll.php '.$root.'/var/phil-dev/fuzz/dice/roll/corpus',
            $this->launcher().'fuzz '.$root.'/packages/slug/merge.php '.$root.'/var/phil-dev/fuzz/slug/merge/corpus',
        ], $this->runner->commands());
    }

    public function testATargetNameSeveralPackagesDeclare(): void
    {
        $root = $this->fixture('monorepo');
        $this->put($root.'/packages/slug/phil-dev.php', "<?php return ['fuzz' => ['targets' => ['merge' => 'merge.php']]];");
        $this->put($root.'/packages/tilttek-dice/phil-dev.php', "<?php return ['fuzz' => ['targets' => ['merge' => 'merge.php']]];");

        $this->expectException(WorkspaceNotFound::class);
        $this->expectExceptionMessageIsOrContains('The fuzz target "merge" is declared by several packages: name one of slug:merge, dice:merge.');

        $this->tester($root, 'fuzz')->execute(['targets' => ['merge']]);
    }

    public function testAnUnknownTargetOfAMonorepo(): void
    {
        $root = $this->fixture('monorepo');
        $this->put($root.'/packages/slug/phil-dev.php', "<?php return ['fuzz' => ['targets' => ['merge' => 'merge.php']]];");

        $this->expectException(WorkspaceNotFound::class);
        $this->expectExceptionMessageIsOrContains('No fuzz target "dice:merge"; the targets are slug:merge.');

        $this->tester($root, 'fuzz')->execute(['targets' => ['dice:merge']]);
    }

    public function testTwoPackagesThatShareANameWithoutTheirVendor(): void
    {
        $root = $this->fixture('monorepo');
        $this->put($root.'/packages/slug/phil-dev.php', "<?php return ['fuzz' => ['targets' => ['merge' => 'merge.php']]];");
        $this->put($root.'/packages/other-slug/composer.json', '{"name": "tilttek/slug"}');
        $this->put($root.'/packages/other-slug/phil-dev.php', "<?php return ['fuzz' => ['targets' => ['merge' => 'merge.php']]];");

        $this->expectException(InvalidManifest::class);
        $this->expectExceptionMessageIsOrContains('Two packages declare the fuzz target slug:merge; one of them renames it.');

        $this->tester($root, 'fuzz')->execute([]);
    }

    public function testAnUnknownTargetWhenThereIsNone(): void
    {
        $this->expectExceptionMessageIsOrContains('No fuzz target "svg"; the targets are none.');

        $this->tester($this->package(), 'fuzz')->execute(['targets' => ['svg']]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidManifests(): iterable
    {
        yield 'a budget of zero' => [['budget' => 0, 'targets' => ['a' => 'a.php']], 'The fuzz budget is a number of seconds, one or more.'];
        yield 'a budget that is not a number' => [['budget' => 'long', 'targets' => ['a' => 'a.php']], 'The fuzz budget is a number of seconds, one or more.'];
        yield 'a budget after something else' => [['budget' => 'x5', 'targets' => ['a' => 'a.php']], 'The fuzz budget is a number of seconds, one or more.'];
        yield 'a budget before something else' => [['budget' => '5x', 'targets' => ['a' => 'a.php']], 'The fuzz budget is a number of seconds, one or more.'];
        yield 'a corpus that is not a path' => [['corpus' => ['a'], 'targets' => ['a' => 'a.php']], 'fuzz.corpus of phil/example must be a directory.'];
        yield 'a target without a name' => [['targets' => ['a.php']], 'fuzz.targets of phil/example maps a name to the PHP file of the target.'];
        yield 'a target without a file' => [['targets' => ['a' => true]], 'fuzz.targets of phil/example maps a name to the PHP file of the target.'];
    }

    /**
     * @param array<string, mixed> $fuzz
     */
    #[DataProvider('invalidManifests')]
    public function testAnInvalidManifest(array $fuzz, string $message): void
    {
        $this->expectException(InvalidManifest::class);
        $this->expectExceptionMessageIsOrContains($message);

        $this->tester($this->package(['fuzz' => $fuzz]), 'fuzz')->execute([]);
    }

    private function launcher(): string
    {
        return \PHP_BINARY.' '.DevTools::resource('fuzz/php-fuzzer.php').' ';
    }
}
