<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Split;

use Phil\DevTools\Split\ArchivePattern;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * One pattern against one path, without the directories above it that ArchiveRules also tries: a match on a parent
 * would hide what the pattern makes of the path itself.
 */
#[CoversClass(ArchivePattern::class)]
final class ArchivePatternTest extends TestCase
{
    public function testThePatternAsWritten(): void
    {
        self::assertSame('/tests', new ArchivePattern('/tests', true, 'archive.exclude')->pattern);
        self::assertSame('!/tests', new ArchivePattern('/tests', false, 'archive.exclude')->pattern);
    }

    #[DataProvider('provideAPathCases')]
    public function testAPath(string $glob, string $path, bool $matches): void
    {
        self::assertSame($matches, new ArchivePattern($glob, true, '.gitattributes')->matches($path, false));
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function provideAPathCases(): iterable
    {
        yield 'a trailing double star crosses slashes' => ['a/**', 'a/b/c', true];
        yield 'a double star and its slash match no directory' => ['a/**/b', 'a/b', true];
        yield 'a double star and its slash match directories' => ['a/**/b', 'a/x/y/b', true];
        yield 'the slash after a double star is kept' => ['a/**/b', 'a/xb', false];
        yield 'what comes before a double star is kept' => ['a/**/b', 'c/b', false];
        yield 'a double star inside a segment' => ['a**b', 'axyb', true];
        yield 'what follows a double star is kept' => ['a**b', 'axc', false];
        yield 'what comes before a double star inside a segment is kept' => ['a**b', 'xyb', false];
        yield 'what comes before a question mark is kept' => ['a?c', 'abc', true];
        yield 'what comes before a question mark must match' => ['a?c', 'zbc', false];
        yield 'a class of one character alone' => ['[b]', 'b', true];
        yield 'a closing bracket first in a class' => ['[]].txt', '].txt', true];
        yield 'a closing bracket first is not literal text' => ['[]].txt', '[]].txt', false];
        yield 'a class after a character' => ['x[ab]', 'xa', true];
        yield 'a class after a character keeps it' => ['x[ab]', 'a', false];
        yield 'a class after a character stops at its bracket' => ['a[bc]', 'a]', false];
        yield 'a range from the delimiter' => ['[#-%]', '$', true];
        yield 'a range to the delimiter' => ['["-#]', '#', true];
        yield 'a character before a range' => ['[xa-c]', 'x', true];
        yield 'a range is not a dash' => ['[a-c]', '-', false];
        yield 'a range after two characters is not a dash' => ['[xya-c]', '-', false];
        yield 'a range after two characters' => ['[xya-c]', 'b', true];
        yield 'a dash after a range is a dash' => ['[a-c-e]', '-', true];
        yield 'the end of a range starts no other' => ['[a-c-e]', 'd', false];
        yield 'a bracket last is literal' => ['a[', 'a[', true];
    }
}
