<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Integration;

use Ergebnis\PHPUnit\SlowTestDetector\Attribute\MaximumDuration;
use Phil\DevTools\Command\StagedCommand;
use Phil\DevTools\Console\Application;
use Phil\DevTools\DevTools;
use Phil\DevTools\Process\LocalProcessRunner;
use Phil\DevTools\Tests\Unit\Support\TemporaryDirectory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * `phil-dev staged phpstan` run by PHPStan itself on the staged files: the configuration it generates is one PHPStan
 * reads, the root's — its level, its paths — still applies, and an exception of the type coverage, which only the
 * whole project raises, is not reported as unneeded (round 110).
 */
#[CoversClass(StagedCommand::class)]
final class StagedPhpStanTest extends TestCase
{
    use TemporaryDirectory;

    // PHPStan analyses the staged files twice, in processes of their own.
    #[MaximumDuration(10000)]
    public function testTheRootConfigurationAppliesWithoutReportingUnmatchedExceptions(): void
    {
        $phpstan = DevTools::directory().'/vendor-bin/phpstan/vendor/bin/phpstan';

        if (!is_file($phpstan)) {
            self::markTestSkipped('PHPStan is not installed in vendor-bin/phpstan.');
        }

        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', '{"name": "phil/example"}');
        $this->put($root.'/phil-dev.php', '<?php return [];');
        $this->put($root.'/src/Broken.php', "<?php\n\ndeclare(strict_types=1);\n\nfunction broken(): int\n{\n    return 'one';\n}\n");
        $this->put($root.'/src/Untyped.php', "<?php\n\ndeclare(strict_types=1);\n\n/** @param resource \$handle */\nfunction untyped(\$handle): int\n{\n    return 1;\n}\n");
        // The type coverage is computed on the whole project, which the exception needs: on part of it, PHPStan
        // reports the exception unmatched.
        $this->put($root.'/phpstan.neon', "parameters:\n    level: max\n    tmpDir: var/phpstan\n    paths: [src]\n    reportUnmatchedIgnoredErrors: true\n    type_coverage:\n        param: 100\n    ignoreErrors:\n        -\n            identifier: typeCoverage.paramTypeCoverage\n            path: src/Untyped.php\n");
        $this->put($root.'/vendor-bin/phpstan/vendor/bin/phpstan', "#!/bin/sh\nexec ".escapeshellarg(\PHP_BINARY).' '.escapeshellarg($phpstan)." \"\$@\"\n");
        chmod($root.'/vendor-bin/phpstan/vendor/bin/phpstan', 0o755);
        $runner = new LocalProcessRunner();
        $runner->capture(['git', 'init', '--quiet'], $root);
        $runner->capture(['git', 'add', '--', 'src/Broken.php', 'src/Untyped.php'], $root);

        $tester = new CommandTester(new Application($root, $runner)->find('staged'));

        self::assertSame(1, $tester->execute(['tool' => 'phpstan']), $tester->getDisplay());
        self::assertStringContainsString('Function broken() should return int but returns string.', $tester->getDisplay());
        self::assertStringContainsString('Found 1 error', $tester->getDisplay());

        // The same files on the root's configuration alone: the exception is reported, which the hook avoids.
        $direct = $runner->capture([$phpstan, 'analyse', '--no-progress', '--no-ansi', '--', 'src/Broken.php', 'src/Untyped.php'], $root, withErrors: true);
        self::assertStringContainsString('typeCoverage.paramTypeCoverage', $direct->output);
        self::assertStringContainsString('Found 2 errors', $direct->output);
    }
}
