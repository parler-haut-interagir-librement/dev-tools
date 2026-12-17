<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Process;

use Phil\DevTools\Process\ErrorOutputRunner;
use Phil\DevTools\Process\ProcessResult;
use Phil\DevTools\Tests\Unit\Support\RecordingRunner;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;

#[CoversClass(ErrorOutputRunner::class)]
final class ErrorOutputRunnerTest extends TestCase
{
    public function testARunIsCapturedThenWrittenToTheErrorOutput(): void
    {
        $inner = new RecordingRunner([new ProcessResult(3, "<error>both</error> streams\n")]);
        $errors = new BufferedOutput();

        $result = new ErrorOutputRunner($inner, $errors)->run(['composer', 'install'], '/root', ['A' => 'b']);

        self::assertSame(3, $result->exitCode);
        self::assertSame('', $result->output);
        self::assertSame("<error>both</error> streams\n", $errors->fetch());
        self::assertSame([['command' => ['composer', 'install'], 'directory' => '/root', 'environment' => ['A' => 'b'], 'capture' => true, 'withErrors' => true, 'timeout' => null]], $inner->runs);
    }

    public function testARunWithATimeoutRunsAsItWould(): void
    {
        $inner = new RecordingRunner([new ProcessResult(0, timedOut: true)]);
        $errors = new BufferedOutput();

        self::assertTrue(new ErrorOutputRunner($inner, $errors)->run(['sleep'], '/root', ['A' => 'b'], 5)->timedOut);
        self::assertSame([['command' => ['sleep'], 'directory' => '/root', 'environment' => ['A' => 'b'], 'capture' => false, 'withErrors' => false, 'timeout' => 5]], $inner->runs);
        self::assertSame('', $errors->fetch());
    }

    public function testACaptureIsLeftAsItIs(): void
    {
        $inner = new RecordingRunner([new ProcessResult(0, 'read')]);
        $errors = new BufferedOutput();

        self::assertSame('read', new ErrorOutputRunner($inner, $errors)->capture(['git', 'log'], '/root', ['A' => 'b'], true)->output);
        new ErrorOutputRunner($inner, $errors)->capture(['git', 'status'], '/root');
        self::assertSame([
            ['command' => ['git', 'log'], 'directory' => '/root', 'environment' => ['A' => 'b'], 'capture' => true, 'withErrors' => true, 'timeout' => null],
            ['command' => ['git', 'status'], 'directory' => '/root', 'environment' => [], 'capture' => true, 'withErrors' => false, 'timeout' => null],
        ], $inner->runs);
        self::assertSame('', $errors->fetch());
    }
}
