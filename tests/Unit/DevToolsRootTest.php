<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit;

use Phil\DevTools\DevTools;
use Phil\DevTools\Exception\WorkspaceNotFound;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DevTools::class)]
final class DevToolsRootTest extends TestCase
{
    public function testTheRootFromTheVariable(): void
    {
        putenv('PHIL_DEV_ROOT='.__DIR__);

        try {
            self::assertSame(__DIR__, DevTools::root());
        } finally {
            putenv('PHIL_DEV_ROOT');
        }
    }

    public function testARootThatIsNotADirectoryIsRefused(): void
    {
        putenv('PHIL_DEV_ROOT='.__FILE__);

        try {
            $this->expectException(WorkspaceNotFound::class);
            $this->expectExceptionMessageIsOrContains('PHIL_DEV_ROOT names '.__FILE__.', which is not a directory.');

            DevTools::root();
        } finally {
            putenv('PHIL_DEV_ROOT');
        }
    }

    public function testTheRootIsTheCurrentDirectoryOtherwise(): void
    {
        self::assertSame('.', DevTools::root());

        putenv('PHIL_DEV_ROOT=');

        try {
            self::assertSame('.', DevTools::root());
        } finally {
            putenv('PHIL_DEV_ROOT');
        }
    }
}
