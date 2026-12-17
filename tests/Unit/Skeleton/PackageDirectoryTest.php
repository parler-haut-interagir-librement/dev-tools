<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Skeleton;

use Phil\DevTools\Exception\DirectoryOutsideRoot;
use Phil\DevTools\Skeleton\PackageDirectory;
use Phil\DevTools\Tests\Unit\Support\TemporaryDirectory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PackageDirectory::class)]
#[CoversClass(DirectoryOutsideRoot::class)]
final class PackageDirectoryTest extends TestCase
{
    use TemporaryDirectory;

    public function testADirectoryInsideTheRoot(): void
    {
        $root = $this->temporaryDirectory();
        mkdir($root.'/packages');

        self::assertSame($root.'/packages/cards', PackageDirectory::inside($root, 'packages/cards'));
        self::assertSame($root.'/lib/cards', PackageDirectory::inside($root, './lib//cards/'));
        self::assertSame($root.'/lib/cards', PackageDirectory::inside($root, 'lib\\cards'));
        self::assertSame($root.'/a..b/c', PackageDirectory::inside($root, 'a..b/c'));
    }

    public function testTheRootIsGivenByItsRealPath(): void
    {
        $root = $this->temporaryDirectory();
        mkdir($root.'/real');
        symlink($root.'/real', $root.'/alias');

        self::assertSame($root.'/real/cards', PackageDirectory::inside($root.'/alias', 'cards'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refused(): iterable
    {
        yield 'climbing out' => ['../cards', 'The directory "../cards" climbs out of the root with "..".'];
        yield 'climbing out further down' => ['packages/../../cards', 'The directory "packages/../../cards" climbs out of the root with "..".'];
        yield 'climbing back in' => ['packages/../cards', 'The directory "packages/../cards" climbs out of the root with "..".'];
        yield 'climbing out with backslashes' => ['packages\\..\\..\\cards', 'The directory "packages\\..\\..\\cards" climbs out of the root with "..".'];
        yield 'absolute' => ['/tmp/cards', 'The directory "/tmp/cards" must be relative to the root, in plain characters.'];
        yield 'absolute with a backslash' => ['\\tmp\\cards', 'The directory "\\tmp\\cards" must be relative to the root, in plain characters.'];
        yield 'a Windows drive' => ['C:cards', 'The directory "C:cards" must be relative to the root, in plain characters.'];
        yield 'a lowercase drive' => ['z:/cards', 'The directory "z:/cards" must be relative to the root, in plain characters.'];
        yield 'a NUL byte' => ["cards\0/x", 'The directory "cards\000/x" must be relative to the root, in plain characters.'];
        yield 'a line break' => ["cards\n", 'The directory "cards\n" must be relative to the root, in plain characters.'];
        yield 'a delete character' => ["cards\x7f", 'The directory "cards\177" must be relative to the root, in plain characters.'];
    }

    #[DataProvider('refused')]
    public function testARefusedDirectory(string $relative, string $message): void
    {
        $this->expectException(DirectoryOutsideRoot::class);
        $this->expectExceptionMessageIsOrContains($message);

        PackageDirectory::inside($this->temporaryDirectory(), $relative);
    }

    public function testASymbolicLinkOutOfTheRoot(): void
    {
        $root = $this->temporaryDirectory();
        symlink($this->temporaryDirectory(), $root.'/packages');

        $this->expectException(DirectoryOutsideRoot::class);
        $this->expectExceptionMessageIsOrContains('The directory "packages/cards" leads out of the root through a symbolic link.');

        PackageDirectory::inside($root, 'packages/cards');
    }

    public function testASymbolicLinkAsTheDirectoryItself(): void
    {
        $root = $this->temporaryDirectory();
        mkdir($root.'/packages');
        symlink($this->temporaryDirectory(), $root.'/packages/cards');

        $this->expectException(DirectoryOutsideRoot::class);

        PackageDirectory::inside($root, 'packages/cards');
    }

    /**
     * A directory whose name starts with the root's is beside it, not inside.
     */
    public function testASymbolicLinkToADirectoryBesideTheRoot(): void
    {
        $root = $this->temporaryDirectory();
        mkdir($root.'-beside');
        $this->adopt($root.'-beside');
        symlink($root.'-beside', $root.'/packages');

        $this->expectException(DirectoryOutsideRoot::class);

        PackageDirectory::inside($root, 'packages/cards');
    }

    public function testADanglingSymbolicLink(): void
    {
        $root = $this->temporaryDirectory();
        symlink($root.'/nowhere', $root.'/packages');

        $this->expectException(DirectoryOutsideRoot::class);

        PackageDirectory::inside($root, 'packages/cards');
    }

    public function testASymbolicLinkThatStaysInsideTheRoot(): void
    {
        $root = $this->temporaryDirectory();
        mkdir($root.'/lib');
        symlink($root.'/lib', $root.'/packages');

        self::assertSame($root.'/packages/cards', PackageDirectory::inside($root, 'packages/cards'));
    }

    public function testASymbolicLinkToTheRootItself(): void
    {
        $root = $this->temporaryDirectory();
        symlink($root, $root.'/here');

        self::assertSame($root.'/here/cards', PackageDirectory::inside($root, 'here/cards'));
    }

    public function testDirectoriesStillToMake(): void
    {
        $root = $this->temporaryDirectory();

        self::assertSame($root.'/new/deeper/cards', PackageDirectory::inside($root, 'new/deeper/cards'));
    }
}
