<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Integration;

use Ergebnis\PHPUnit\SlowTestDetector\Attribute\MaximumDuration;
use Phil\DevTools\Command\NormalizeCommand;
use Phil\DevTools\Console\Application;
use Phil\DevTools\DevTools;
use Phil\DevTools\Tests\Unit\Support\TemporaryDirectory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The script that normalizes several composer.json in one process, with the real composer-normalize of
 * vendor-bin: it must write what the plugin writes.
 */
#[CoversClass(NormalizeCommand::class)]
final class NormalizeScriptTest extends TestCase
{
    use TemporaryDirectory;

    private const string NORMALIZED = <<<'JSON'
        {
            "name": "phil/example",
            "require": {
                "php": ">=8.5",
                "psr/clock": "^1.0"
            },
            "autoload": {
                "psr-4": {
                    "Phil\\Example\\": "src/"
                }
            }
        }

        JSON;

    private const string SHUFFLED = <<<'JSON'
        {
          "autoload": {"psr-4": {"Phil\\Example\\": "src/"}},
          "require": {"psr/clock": "^1.0", "php": ">=8.5"},
          "name": "phil/example"
        }

        JSON;

    // The script runs in a process of its own.
    #[MaximumDuration(5000)]
    public function testCheckThenFixEveryFileInOneRun(): void
    {
        $root = $this->workspace();
        $this->put($root.'/composer.json', self::SHUFFLED);
        $this->put($root.'/packages/slug/composer.json', str_replace('example', 'slug', self::NORMALIZED));
        $this->put($root.'/packages/broken/composer.json', '{"name": "phil/broken", "require": []}');
        $tester = new CommandTester(new Application($root)->find('normalize'));

        self::assertSame(1, $tester->execute([]), $tester->getDisplay());
        self::assertSame(self::SHUFFLED, file_get_contents($root.'/composer.json'));

        self::assertSame(1, $tester->execute(['--fix' => true]), $tester->getDisplay());
        self::assertSame(self::NORMALIZED, file_get_contents($root.'/composer.json'));
        self::assertSame(str_replace('example', 'slug', self::NORMALIZED), file_get_contents($root.'/packages/slug/composer.json'));

        unlink($root.'/packages/broken/composer.json');
        rmdir($root.'/packages/broken');
        self::assertSame(0, $tester->execute([]), $tester->getDisplay());
    }

    /**
     * A monorepo whose vendor-bin/composer-normalize is the one of this repository.
     */
    private function workspace(): string
    {
        $tool = DevTools::directory().'/vendor-bin/composer-normalize';

        if (!is_dir($tool.'/vendor/composer/semver')) {
            self::markTestSkipped('composer-normalize and composer/semver are not installed in vendor-bin/composer-normalize.');
        }

        $root = $this->temporaryDirectory();
        $this->put($root.'/phil-dev.php', "<?php return ['packages' => ['packages/*']];");
        mkdir($root.'/vendor-bin', recursive: true);
        symlink($tool, $root.'/vendor-bin/composer-normalize');

        return $root;
    }
}
