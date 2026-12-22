<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Command;

use Phil\DevTools\Command\BenchCommand;
use Phil\DevTools\Command\WorkspaceCommand;
use Phil\DevTools\Exception\InvalidManifest;
use Phil\DevTools\Process\ProcessResult;
use Phil\DevTools\Workspace\Workspace;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;

#[CoversClass(BenchCommand::class)]
#[CoversClass(WorkspaceCommand::class)]
final class BenchCommandTest extends CommandTestCase
{
    public function testARun(): void
    {
        $root = $this->package();
        $tester = $this->tester($root, 'bench', [new ProcessResult(2)]);

        self::assertSame(2, $tester->execute(['arguments' => ['--filter=Parse']]));
        self::assertSame([$root.'/vendor-bin/phpbench/vendor/bin/phpbench run --report=phil --filter=Parse'], $this->runner->commands());
        self::assertSame($root, $this->runner->runs[0]['directory']);
    }

    public function testThePackagesTheVariableNamesNarrowTheRun(): void
    {
        $root = $this->package(['packages' => ['packages/*']], ['name' => 'phil/root']);
        $this->put($root.'/packages/a/composer.json', '{"name": "phil/a"}');
        $this->put($root.'/packages/a/tests/Benchmark/ABench.php', '<?php');
        $this->put($root.'/packages/b/composer.json', '{"name": "phil/b"}');
        $this->put($root.'/packages/b/tests/Benchmark/BBench.php', '<?php');
        $this->put($root.'/packages/c/composer.json', '{"name": "phil/c"}');
        $this->put($root.'/packages/c/src/C.php', '<?php');

        $this->withEnvironment(Workspace::PACKAGES_VARIABLE, 'phil-a,c', fn (): int => $this->tester($root, 'bench')->execute(['--baseline' => true, 'arguments' => ['--filter=Parse']]));

        self::assertSame([$root.'/vendor-bin/phpbench/vendor/bin/phpbench run --report=phil --tag=phil_baseline --store --filter=Parse '.$root.'/packages/a/tests'], $this->runner->commands());
    }

    public function testTheVariableNamesNoPackageWithBenchmarks(): void
    {
        $root = $this->package(['packages' => ['packages/*']], ['name' => 'phil/root']);
        $this->put($root.'/packages/c/composer.json', '{"name": "phil/c"}');
        $tester = $this->tester($root, 'bench');

        self::assertSame(0, $this->withEnvironment(Workspace::PACKAGES_VARIABLE, 'c', static fn (): int => $tester->execute([])));
        self::assertSame([], $this->runner->runs);
        self::assertSame("No benchmark in the packages PHIL_DEV_PACKAGES names: nothing to run.\n", $tester->getDisplay());
    }

    public function testWithoutTheVariableTheMonorepoRunsWhole(): void
    {
        $root = $this->package(['packages' => ['packages/*']], ['name' => 'phil/root']);
        $this->put($root.'/packages/a/composer.json', '{"name": "phil/a"}');
        $this->put($root.'/packages/a/tests/Benchmark/ABench.php', '<?php');

        $this->withEnvironment(Workspace::PACKAGES_VARIABLE, null, fn (): int => $this->tester($root, 'bench')->execute([]));

        self::assertSame([$root.'/vendor-bin/phpbench/vendor/bin/phpbench run --report=phil'], $this->runner->commands());
    }

    public function testTheBaseline(): void
    {
        $root = $this->package();

        $this->tester($root, 'bench')->execute(['--baseline' => true]);

        self::assertSame([$root.'/vendor-bin/phpbench/vendor/bin/phpbench run --report=phil --tag=phil_baseline --store'], $this->runner->commands());
    }

    public function testTheComparisonAtTheDefaultThreshold(): void
    {
        $root = $this->package();

        $this->tester($root, 'bench')->execute(['--compare' => true]);

        self::assertSame([$root.'/vendor-bin/phpbench/vendor/bin/phpbench run --report=phil --ref=phil_baseline --assert=mode(variant.time.avg) <= mode(baseline.time.avg) +/- 10%'], $this->runner->commands());
    }

    public function testTheThresholdOfTheManifestAndOfTheOption(): void
    {
        $root = $this->package(['bench' => ['threshold' => 25]]);

        $this->tester($root, 'bench')->execute(['--compare' => true]);
        self::assertStringEndsWith('+/- 25%', $this->runner->commands()[0]);

        $this->tester($root, 'bench')->execute(['--compare' => true, '--threshold' => '0']);
        self::assertStringEndsWith('+/- 0%', $this->runner->commands()[0]);
    }

    public function testANegativeThresholdInTheManifest(): void
    {
        $this->expectException(InvalidManifest::class);

        $this->tester($this->package(['bench' => ['threshold' => -5]]), 'bench')->execute(['--compare' => true]);
    }

    #[TestWith(['-1'])]
    #[TestWith(['x5'])]
    #[TestWith(['5x'])]
    #[TestWith(['many'])]
    public function testAnInvalidThresholdOption(string $threshold): void
    {
        $this->expectException(InvalidManifest::class);
        $this->expectExceptionMessageIsOrContains('The bench threshold is a percentage, zero or more.');

        $this->tester($this->package(), 'bench')->execute(['--compare' => true, '--threshold' => $threshold]);
    }

    public function testPhilBenchReplacesPhpBenchWhereItIsInstalled(): void
    {
        $root = $this->withBenchmarks('vendor/bin/phil-bench');
        $this->put($root.'/vendor-bin/bench/vendor/bin/phil-bench', '');

        self::assertSame(3, $this->tester($root, 'bench', [new ProcessResult(3)])->execute(['arguments' => ['--filter=Parse']]));
        self::assertSame([$root.'/vendor/bin/phil-bench run --filter=Parse '.$root.'/tests'], $this->runner->commands());
        self::assertSame($root, $this->runner->runs[0]['directory']);

        $apart = $this->withBenchmarks('vendor-bin/bench/vendor/bin/phil-bench');

        $this->tester($apart, 'bench')->execute([]);
        self::assertSame([$apart.'/vendor-bin/bench/vendor/bin/phil-bench run '.$apart.'/tests'], $this->runner->commands());
    }

    public function testTheOptionsKeepTheirMeaningWithPhilBench(): void
    {
        $root = $this->withBenchmarks('vendor/bin/phil-bench', ['bench' => ['threshold' => 25]]);

        foreach ([
            '--baseline ' => ['--baseline' => true],
            '--compare --tolerance=25 ' => ['--compare' => true],
            '--compare --tolerance=0 ' => ['--compare' => true, '--threshold' => '0'],
            '' => ['--threshold' => '7'],
        ] as $expected => $input) {
            $this->tester($root, 'bench')->execute($input);
            self::assertSame([$root.'/vendor/bin/phil-bench run '.$expected.$root.'/tests'], $this->runner->commands());
        }
    }

    public function testAPathAmongTheArgumentsReplacesTheTests(): void
    {
        $root = $this->withBenchmarks('vendor/bin/phil-bench');

        foreach (['tests/Benchmark', $root.'/tests/Benchmark'] as $path) {
            $this->tester($root, 'bench')->execute(['arguments' => ['--group', 'fast', $path]]);
            self::assertSame([$root.'/vendor/bin/phil-bench run --group fast '.$path], $this->runner->commands());
        }

        $this->tester($root, 'bench')->execute(['arguments' => ['--group', 'fast']]);
        self::assertSame([$root.'/vendor/bin/phil-bench run --group fast '.$root.'/tests'], $this->runner->commands());
    }

    public function testPhilBenchReadsEveryMemberThatHasTests(): void
    {
        $root = $this->withBenchmarks('vendor/bin/phil-bench', ['packages' => ['packages/*']]);

        foreach (['a', 'b'] as $member) {
            $this->put($root.'/packages/'.$member.'/composer.json', '{"name": "phil/'.$member.'"}');
            $this->put($root.'/packages/'.$member.'/tests/Benchmark/MemberBench.php', '<?php');
        }

        $this->put($root.'/packages/c/composer.json', '{"name": "phil/c"}');

        $this->withEnvironment(Workspace::PACKAGES_VARIABLE, null, fn (): int => $this->tester($root, 'bench')->execute([]));
        self::assertSame([$root.'/vendor/bin/phil-bench run '.$root.'/packages/a/tests '.$root.'/packages/b/tests'], $this->runner->commands());

        $this->withEnvironment(Workspace::PACKAGES_VARIABLE, 'b', fn (): int => $this->tester($root, 'bench')->execute([]));
        self::assertSame([$root.'/vendor/bin/phil-bench run '.$root.'/packages/b/tests'], $this->runner->commands());
    }

    public function testAPackageWithoutTestsHasNothingToRun(): void
    {
        $root = $this->package();
        $this->put($root.'/vendor/bin/phil-bench', '');
        $tester = $this->tester($root, 'bench');

        self::assertSame(0, $tester->execute([]));
        self::assertSame([], $this->runner->runs);
        self::assertSame("No tests directory: nothing to run.\n", $tester->getDisplay());
    }

    /**
     * @param array<string, mixed> $manifest
     */
    private function withBenchmarks(string $binary, array $manifest = []): string
    {
        $root = $this->package($manifest);
        $this->put($root.'/'.$binary, '');
        $this->put($root.'/tests/Benchmark/ExampleBench.php', '<?php');

        return $root;
    }
}
