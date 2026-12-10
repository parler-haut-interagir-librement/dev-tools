<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Fuzz;

use Phil\DevTools\Fuzz\CrashWatch;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Question 6 of round 109: php-fuzzer exits with 0 after the crashes it reports.
 */
#[CoversClass(CrashWatch::class)]
final class CrashWatchTest extends TestCase
{
    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function crashes(): iterable
    {
        yield 'a crash' => [["NEW run: 3, ft: 4\n", "CRASH in /work/crash-0f3a.txt!\n", "Error: boom\n"]];
        yield 'a seed that crashes' => [["CORPUS CRASH in /work/corpus/seed.txt!\n"]];
        yield 'a crash found again' => [["DUPLICATE CRASH\n"]];
        yield 'a crash after another line of the same write' => [["NEW run: 3\nCRASH in /work/crash-0f3a.txt!\n"]];
        yield 'a crash among later writes' => [["CRASH in /work/crash-0f3a.txt!\n", "NEW run: 4\n"]];
    }

    /**
     * @param list<string> $writes
     */
    #[DataProvider('crashes')]
    public function testACrashIsNoted(array $writes): void
    {
        $watch = new CrashWatch();

        foreach ($writes as $write) {
            self::assertSame($write, $watch($write));
        }

        self::assertTrue($watch->crashed());
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function runsWithoutACrash(): iterable
    {
        yield 'nothing written' => [[]];
        yield 'progress' => [["INIT run: 1\n", "NEW run: 3, ft: 4\n", "REDUCE run: 5\n"]];
        yield 'the word inside a line' => [["NEW run: 3, input: CRASH in x!\n"]];
        yield 'a word that starts with it' => [["CRASHES 0\n", 'CRASHED']];
    }

    /**
     * @param list<string> $writes
     */
    #[DataProvider('runsWithoutACrash')]
    public function testARunWithoutACrash(array $writes): void
    {
        $watch = new CrashWatch();

        foreach ($writes as $write) {
            $watch($write);
        }

        self::assertFalse($watch->crashed());
    }
}
