<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\PhpStan;

use Phil\DevTools\DevTools;
use Phil\DevTools\PhpStan\DbalStubFiles;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DbalStubFiles::class)]
final class DbalStubFilesTest extends TestCase
{
    public function testTheStubFollowsTheSwitch(): void
    {
        self::assertSame([], new DbalStubFiles(false, __DIR__)->getFiles());
        self::assertSame([], new DbalStubFiles(true, __DIR__.'/none')->getFiles());

        $files = new DbalStubFiles(true, __DIR__)->getFiles();

        self::assertSame([DevTools::directory().'/resources/phpstan/dbal.stub'], $files);
        self::assertFileExists($files[0]);
    }

    public function testTheSharedConfigurationLoadsItWithTheSwitch(): void
    {
        self::assertStringContainsString(
            'class: '.DbalStubFiles::class."\n        arguments:\n            sqlLiteral: %phil.sqlLiteral%\n            dbal: %currentWorkingDirectory%/vendor/doctrine/dbal\n        tags: [phpstan.stubFilesExtension]",
            (string) file_get_contents(DevTools::directory().'/config/phpstan.neon'),
        );
    }
}
