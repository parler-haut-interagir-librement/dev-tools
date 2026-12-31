<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Process;

use Override;
use Phil\DevTools\Files;
use Phil\DevTools\Process\WorkingCopy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(WorkingCopy::class)]
#[UsesClass(Files::class)]
final class WorkingCopyTest extends TestCase
{
    private string $abandoned;

    #[Override]
    protected function setUp(): void
    {
        $this->abandoned = sys_get_temp_dir().'/phil-dev-copy-test-'.bin2hex(random_bytes(6));
        mkdir($this->abandoned.'/vendor', recursive: true);
        file_put_contents($this->abandoned.'/vendor/autoload.php', '');
    }

    #[Override]
    protected function tearDown(): void
    {
        if (is_link($this->abandoned)) {
            unlink($this->abandoned);
        } elseif (is_dir($this->abandoned)) {
            Files::removeDirectory($this->abandoned);
        }

        if (is_file($this->abandoned.'.lock')) {
            unlink($this->abandoned.'.lock');
        }
    }

    public function testACopyIsRemovedWithItsLock(): void
    {
        $copy = WorkingCopy::reserve();

        self::assertSame(sys_get_temp_dir(), \dirname($copy->directory));
        self::assertMatchesRegularExpression('/^phil-dev-copy-[0-9a-f]{12}$/D', basename($copy->directory));
        self::assertDirectoryDoesNotExist($copy->directory);
        self::assertFileExists($copy->directory.'.lock');

        mkdir($copy->directory.'/src', recursive: true);
        $copy->remove();

        self::assertDirectoryDoesNotExist($copy->directory);
        self::assertFileDoesNotExist($copy->directory.'.lock');
    }

    public function testACopyNeverMadeLeavesNoLock(): void
    {
        $copy = WorkingCopy::reserve();
        $copy->remove();

        self::assertFileDoesNotExist($copy->directory.'.lock');
    }

    public function testAKeptCopyStaysWithoutItsLock(): void
    {
        $copy = WorkingCopy::reserve();
        mkdir($copy->directory);
        $copy->keep();
        WorkingCopy::reserve()->remove();

        try {
            self::assertDirectoryExists($copy->directory);
            self::assertFileDoesNotExist($copy->directory.'.lock');
        } finally {
            rmdir($copy->directory);
        }
    }

    public function testTheCopyOfAKilledCommandIsRemovedByTheNext(): void
    {
        touch($this->abandoned.'.lock', time() - 70);
        WorkingCopy::reserve()->remove();

        self::assertDirectoryDoesNotExist($this->abandoned);
        self::assertFileDoesNotExist($this->abandoned.'.lock');
    }

    public function testACopyWithoutALockIsLeftAlone(): void
    {
        WorkingCopy::reserve()->remove();

        self::assertFileExists($this->abandoned.'/vendor/autoload.php');
    }

    public function testALockJustCreatedIsLeftAlone(): void
    {
        touch($this->abandoned.'.lock', time() - 50);
        WorkingCopy::reserve()->remove();

        self::assertFileExists($this->abandoned.'/vendor/autoload.php');
        self::assertFileExists($this->abandoned.'.lock');
    }

    public function testTheCopyOfARunningCommandIsLeftAlone(): void
    {
        $lock = fopen($this->abandoned.'.lock', 'x');
        self::assertIsResource($lock);
        self::assertTrue(flock($lock, \LOCK_EX));
        touch($this->abandoned.'.lock', time() - 70);
        WorkingCopy::reserve()->remove();
        fclose($lock);

        self::assertFileExists($this->abandoned.'/vendor/autoload.php');
        self::assertFileExists($this->abandoned.'.lock');
    }

    public function testACopyInUseHoldsItsLock(): void
    {
        $copy = WorkingCopy::reserve();
        $lock = fopen($copy->directory.'.lock', 'r');
        self::assertIsResource($lock);

        self::assertFalse(flock($lock, \LOCK_EX | \LOCK_NB));

        fclose($lock);
        $copy->remove();
    }

    public function testALinkIsNeverFollowed(): void
    {
        $target = $this->abandoned.'-target';
        rename($this->abandoned, $target);
        symlink($target, $this->abandoned);
        touch($this->abandoned.'.lock', time() - 70);
        WorkingCopy::reserve()->remove();

        try {
            self::assertFileExists($target.'/vendor/autoload.php');
        } finally {
            Files::removeDirectory($target);
        }
    }
}
