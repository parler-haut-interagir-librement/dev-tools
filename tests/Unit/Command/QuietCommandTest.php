<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Command;

use Phil\DevTools\Command\QuietCommand;
use Phil\DevTools\Console\Application;
use Phil\DevTools\Exception\InvalidManifest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(QuietCommand::class)]
final class QuietCommandTest extends CommandTestCase
{
    public function testAPackageWithoutAReleaseForMoreThanTwoYearsFails(): void
    {
        $root = $this->package();
        $this->lock($root, [['name' => 'acme/old', 'version' => '1.2.0', 'time' => '2020-03-14T10:00:00+00:00']], [['name' => 'acme/fresh', 'version' => '2.0.0', 'time' => '2026-06-01T00:00:00+00:00']]);
        $tester = $this->tester($root, 'quiet');

        self::assertSame(1, $tester->execute(['--today' => '2026-12-02']));
        self::assertSame(
            "[quiet] acme/old 1.2.0: released 2020-03-14, 80 months ago.\n2 locked packages read: 1 quiet for more than 24 months without an exception.\n",
            $tester->getDisplay(),
        );
        self::assertSame([], $this->runner->runs);
    }

    public function testAPackageKeptWithItsReasonPasses(): void
    {
        $root = $this->package(['quiet' => ['ignore' => ['acme/old' => ' Finished: the format no longer changes. ']]]);
        $this->lock($root, [['name' => 'acme/old', 'version' => '1.2.0', 'time' => '2020-03-14T10:00:00+00:00']]);
        $tester = $this->tester($root, 'quiet');

        self::assertSame(0, $tester->execute(['--today' => '2026-12-02']));
        self::assertSame(
            "[quiet, kept] acme/old 1.2.0: released 2020-03-14, 80 months ago. Finished: the format no longer changes.\n1 locked packages read: 0 quiet for more than 24 months without an exception.\n",
            $tester->getDisplay(),
        );
    }

    public function testTheAliasOfTheComposerScript(): void
    {
        $root = $this->package();
        $this->lock($root, []);

        self::assertInstanceOf(QuietCommand::class, new Application($root, $this->runner)->find('deps:quiet'));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function reasonsMissing(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => ['   '];
        yield 'not a string' => [true];
    }

    #[DataProvider('reasonsMissing')]
    public function testAnExceptionWithoutAReasonIsRefused(mixed $reason): void
    {
        $root = $this->package(['quiet' => ['ignore' => ['acme/old' => $reason]]]);
        $this->lock($root, [['name' => 'acme/old', 'version' => '1.2.0', 'time' => '2020-03-14T10:00:00+00:00']]);

        $this->expectException(InvalidManifest::class);
        $this->expectExceptionMessageIsOrContains('"quiet.ignore" of phil/example must map each package to the reason it is kept: "acme/old" has none.');

        $this->tester($root, 'quiet')->execute(['--today' => '2026-12-02']);
    }

    public function testAListWithoutReasonsIsRefused(): void
    {
        $root = $this->package(['quiet' => ['ignore' => ['acme/old']]]);
        $this->lock($root, []);

        $this->expectException(InvalidManifest::class);
        $this->expectExceptionMessageIsOrContains('"0" has none.');

        $this->tester($root, 'quiet')->execute([]);
    }

    public function testTheBoundaryIsTheDayExactlyTheMonthsBefore(): void
    {
        $root = $this->package();
        $this->lock($root, [
            ['name' => 'acme/on-the-day', 'version' => '1.0.0', 'time' => '2024-12-02T00:00:00+00:00'],
            ['name' => 'acme/the-day-before', 'version' => '1.0.0', 'time' => '2024-12-01T23:59:59+00:00'],
        ]);
        $tester = $this->tester($root, 'quiet');

        self::assertSame(1, $tester->execute(['--today' => '2026-12-02']));
        self::assertStringContainsString('[quiet] acme/the-day-before 1.0.0: released 2024-12-01, 24 months ago.', $tester->getDisplay());
        self::assertStringNotContainsString('acme/on-the-day', $tester->getDisplay());
    }

    public function testTheMonthsOption(): void
    {
        $root = $this->package();
        $this->lock($root, [['name' => 'acme/year', 'version' => '1.0.0', 'time' => '2025-10-01T00:00:00+00:00']]);
        $tester = $this->tester($root, 'quiet');

        self::assertSame(0, $tester->execute(['--today' => '2026-12-02']));
        self::assertSame(1, $tester->execute(['--today' => '2026-12-02', '--months' => '12']));
        self::assertStringContainsString('[quiet] acme/year 1.0.0: released 2025-10-01, 14 months ago.', $tester->getDisplay());
        self::assertStringContainsString('quiet for more than 12 months', $tester->getDisplay());
        self::assertSame(1, $tester->execute(['--today' => '2026-12-02', '--months' => '1']));
        self::assertStringContainsString('quiet for more than 1 months', $tester->getDisplay());
    }

    public function testAnExceptionDoesNotStopTheReadingOfTheNextPackages(): void
    {
        $root = $this->package(['quiet' => ['ignore' => ['acme/a-kept' => 'Finished.', 'acme/b-gone' => 'Left the lock.']]]);
        $this->lock($root, [
            ['name' => 'acme/z-quiet', 'version' => '1.0.0', 'time' => '2020-03-14T10:00:00+00:00'],
            ['name' => 'acme/a-kept', 'version' => '1.0.0', 'time' => '2020-03-14T10:00:00+00:00'],
            ['name' => 'acme/m-quiet', 'version' => '1.0.0', 'time' => '2020-03-14T10:00:00+00:00'],
        ]);
        $tester = $this->tester($root, 'quiet');

        self::assertSame(1, $tester->execute(['--today' => '2026-12-02']));
        self::assertSame(
            "[quiet, kept] acme/a-kept 1.0.0: released 2020-03-14, 80 months ago. Finished.\n[quiet] acme/m-quiet 1.0.0: released 2020-03-14, 80 months ago.\n[quiet] acme/z-quiet 1.0.0: released 2020-03-14, 80 months ago.\n[stale exception] acme/b-gone is kept in quiet.ignore, but no package of the lock by that name is quiet.\n3 locked packages read: 2 quiet for more than 24 months without an exception.\n",
            $tester->getDisplay(),
        );
    }

    public function testThePsrInterfacesThePolyfillsAndTheWorkspaceAreLeftOut(): void
    {
        $root = $this->package();
        $old = '2019-01-01T00:00:00+00:00';
        $this->lock($root, [
            ['version' => '1.0.0', 'time' => $old],
            'not a package',
            ['name' => 'psr/container', 'version' => '2.0.2', 'time' => $old],
            ['name' => 'symfony/polyfill-php86', 'version' => '1.0.0', 'time' => $old],
            ['name' => 'acme/string-polyfill', 'version' => '1.0.0', 'time' => $old],
            ['name' => 'acme/polyfill', 'version' => '1.0.0', 'time' => $old],
            ['name' => 'phil/example', 'version' => 'dev-main', 'time' => $old],
            ['name' => 'acme/path', 'version' => 'dev-main'],
            ['name' => 'acme/bad-time', 'version' => '1.0.0', 'time' => 'not a time'],
            ['name' => 'acme/empty-time', 'version' => '1.0.0', 'time' => ''],
        ], [['name' => 'psrx/near', 'time' => $old]]);
        $tester = $this->tester($root, 'quiet');

        self::assertSame(1, $tester->execute(['--today' => '2026-12-02']));
        self::assertSame(
            "[quiet] psrx/near ?: released 2019-01-01, 95 months ago.\n9 locked packages read: 1 quiet for more than 24 months without an exception.\n",
            $tester->getDisplay(),
        );
    }

    public function testAnExceptionThatNamesNoQuietPackageIsReported(): void
    {
        $root = $this->package(['quiet' => ['ignore' => ['acme/fresh' => 'Kept for its format.', 'acme/gone' => 'Left the lock.']]]);
        $this->lock($root, [['name' => 'acme/fresh', 'version' => '2.0.0', 'time' => '2026-06-01T00:00:00+00:00']]);
        $tester = $this->tester($root, 'quiet');

        self::assertSame(0, $tester->execute(['--today' => '2026-12-02']));
        self::assertSame(
            "[stale exception] acme/fresh is kept in quiet.ignore, but no package of the lock by that name is quiet.\n[stale exception] acme/gone is kept in quiet.ignore, but no package of the lock by that name is quiet.\n1 locked packages read: 0 quiet for more than 24 months without an exception.\n",
            $tester->getDisplay(),
        );
    }

    public function testTheExceptionsOfAMemberCount(): void
    {
        $root = $this->package(['packages' => ['packages/*']]);
        $this->put($root.'/packages/a/composer.json', '{"name": "phil/a"}');
        $this->put($root.'/packages/a/phil-dev.php', "<?php return ['quiet' => ['ignore' => ['acme/old' => 'Finished.']]];");
        $this->lock($root, [['name' => 'acme/old', 'version' => '1.2.0', 'time' => '2020-03-14T10:00:00+00:00'], ['name' => 'phil/a', 'version' => 'dev-main', 'time' => '2020-01-01T00:00:00+00:00']]);
        $tester = $this->tester($root, 'quiet');

        self::assertSame(0, $tester->execute(['--today' => '2026-12-02']));
        self::assertStringContainsString('[quiet, kept] acme/old', $tester->getDisplay());
        self::assertStringNotContainsString('phil/a', $tester->getDisplay());
    }

    public function testTodayByDefault(): void
    {
        $root = $this->package();
        $this->lock($root, [['name' => 'acme/old', 'version' => '1.2.0', 'time' => '2020-03-14T10:00:00+00:00'], ['name' => 'acme/new', 'version' => '1.0.0', 'time' => gmdate('Y-m-d\TH:i:sP')]]);
        $tester = $this->tester($root, 'quiet');

        self::assertSame(1, $tester->execute([]));
        self::assertStringContainsString('[quiet] acme/old 1.2.0: released 2020-03-14', $tester->getDisplay());
        self::assertStringNotContainsString('acme/new', $tester->getDisplay());
    }

    public function testWithoutALockNothingIsReported(): void
    {
        $tester = $this->tester($this->package(), 'quiet');

        self::assertSame(0, $tester->execute([]));
        self::assertSame("No composer.lock: nothing to report.\n", $tester->getDisplay());
    }

    public function testALockThatIsNoJsonFails(): void
    {
        $root = $this->package();
        $this->put($root.'/composer.lock', '{');
        $tester = $this->tester($root, 'quiet');

        self::assertSame(1, $tester->execute([]));
        self::assertStringStartsWith($root.'/composer.lock is not valid JSON: ', $tester->getDisplay());
    }

    public function testALockWithoutPackages(): void
    {
        $root = $this->package();
        $this->put($root.'/composer.lock', '{"packages": "none"}');
        $tester = $this->tester($root, 'quiet');

        self::assertSame(0, $tester->execute([]));
        self::assertSame("0 locked packages read: 0 quiet for more than 24 months without an exception.\n", $tester->getDisplay());
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function badOptions(): iterable
    {
        yield 'zero months' => [['--months' => '0'], "--months takes a whole number of months, 1 or more.\n"];
        yield 'months as a word' => [['--months' => 'two'], "--months takes a whole number of months, 1 or more.\n"];
        yield 'a day that is no date' => [['--today' => 'yesterday'], "--today takes a day as YYYY-MM-DD.\n"];
        yield 'a day that does not exist' => [['--today' => '2026-02-30'], "--today takes a day as YYYY-MM-DD.\n"];
        yield 'a day without its zeros' => [['--today' => '2026-2-3'], "--today takes a day as YYYY-MM-DD.\n"];
        yield 'a day after a word' => [['--today' => 'on 2026-12-02'], "--today takes a day as YYYY-MM-DD.\n"];
        yield 'a day with a time' => [['--today' => '2026-12-02 10:00'], "--today takes a day as YYYY-MM-DD.\n"];
    }

    /**
     * @param array<string, string> $options
     */
    #[DataProvider('badOptions')]
    public function testABadOptionIsRefused(array $options, string $message): void
    {
        $tester = $this->tester($this->package(), 'quiet');

        self::assertSame(2, $tester->execute($options));
        self::assertSame($message, $tester->getDisplay());
    }

    /**
     * @param list<mixed> $packages
     * @param list<mixed> $development
     */
    private function lock(string $root, array $packages, array $development = []): void
    {
        $this->put($root.'/composer.lock', json_encode(['packages' => $packages, 'packages-dev' => $development], \JSON_THROW_ON_ERROR));
    }
}
