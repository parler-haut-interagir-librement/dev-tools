<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Report;

use Phil\DevTools\Report\ToolOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ToolOutput::class)]
final class ToolOutputTest extends TestCase
{
    public function testTheLinesOfEachLinter(): void
    {
        $output = <<<'TEXT'
            CSpell: Files checked: 2, Issues found: 1 in 1 file.
            doc/usage.md:12:5 - Unknown word (Gnomish)
            markdownlint-cli2 v0.24.0 (markdownlint v0.40.0)
            Summary: 2 error(s)
            README.md:3 MD022/blanks-around-headings Headings should be surrounded by blank lines
            README.fr.md:7:1 error MD013/line-length Line length
            CHANGELOG.md:4:9:Vale.Spelling:Did you really mean 'Gnomish'?  
            /abs/path/a.md:1:1 - Absolute
            : 3 nothing before
            TEXT;

        self::assertSame([
            ['file' => 'doc/usage.md', 'line' => 12, 'message' => 'Unknown word (Gnomish)'],
            ['file' => 'README.md', 'line' => 3, 'message' => 'MD022/blanks-around-headings Headings should be surrounded by blank lines'],
            ['file' => 'README.fr.md', 'line' => 7, 'message' => 'error MD013/line-length Line length'],
            ['file' => 'CHANGELOG.md', 'line' => 4, 'message' => "Vale.Spelling:Did you really mean 'Gnomish'?"],
            ['file' => '/abs/path/a.md', 'line' => 1, 'message' => 'Absolute'],
        ], ToolOutput::findings($output));
    }

    public function testNothingToRead(): void
    {
        self::assertSame([], ToolOutput::findings(''));
        self::assertSame([], ToolOutput::findings("a.md:x - no line\n a.md:3 - indented\na.md:3"));
    }
}
