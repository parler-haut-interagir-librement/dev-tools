<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Mate;

use Phil\DevTools\Mate\DevToolsCapabilities;
use Phil\DevTools\Merge\LockHolder;
use Phil\DevTools\Process\ProcessResult;
use Phil\DevTools\Tests\Unit\Support\RecordingRunner;
use Phil\DevTools\Tests\Unit\Support\TemporaryDirectory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\AI\Mate\Discovery\Model\ToolDefinition;
use Symfony\AI\Mate\Discovery\ReflectionDiscoverer;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;

#[CoversClass(DevToolsCapabilities::class)]
final class DevToolsCapabilitiesTest extends TestCase
{
    use TemporaryDirectory;

    public function testMateDiscoversTheToolsWhereComposerJsonPointsIt(): void
    {
        $composer = json_decode((string) file_get_contents(__DIR__.'/../../../composer.json'), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($composer);
        self::assertIsArray($composer['extra']);
        self::assertSame(['includes' => ['resources/mate/services.php'], 'scan-dirs' => ['src/Mate']], $composer['extra']['ai-mate']);

        $tools = new ReflectionDiscoverer()->discover(\dirname(__DIR__, 3), ['src/Mate'])->getTools();
        $names = array_map(static fn (ToolDefinition $tool): string => $tool->name, $tools);
        sort($names);

        self::assertSame(['phil-dev-check-docs', 'phil-dev-check-packages', 'phil-dev-merge-lock'], $names);
    }

    public function testTheIncludeGivesTheToolsTheRootOfTheProject(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('mate.root_dir', '/project');
        new PhpFileLoader($container, new FileLocator(\dirname(__DIR__, 3).'/resources/mate'))->load('services.php');
        $container->compile(resolveEnvPlaceholders: true);

        self::assertInstanceOf(DevToolsCapabilities::class, $container->get(DevToolsCapabilities::class));
        self::assertSame('/project', $container->getDefinition(DevToolsCapabilities::class)->getArgument(0));
    }

    public function testTheReportOfCheckDocsIsReturnedAsItIs(): void
    {
        $runner = new RecordingRunner([new ProcessResult(1, '{"command": "check-docs", "exit_code": 1, "findings": []}')]);

        self::assertSame(['command' => 'check-docs', 'exit_code' => 1, 'findings' => []], new DevToolsCapabilities('/project', $runner, '/tools/phil-dev')->checkDocs(['phil/dice']));
        self::assertSame([\PHP_BINARY.' /tools/phil-dev check-docs --format=json --no-interaction phil/dice'], $runner->commands());
        self::assertSame('/project', $runner->runs[0]['directory']);
        self::assertSame(['PHIL_DEV_ROOT' => '/project'], $runner->runs[0]['environment']);
        self::assertFalse($runner->runs[0]['withErrors']);
    }

    public function testCheckPackagesWithoutAReport(): void
    {
        $runner = new RecordingRunner([new ProcessResult(255, 'PHP Fatal error')]);

        self::assertSame(
            ['command' => 'check-packages', 'exit_code' => 255, 'error' => 'phil-dev wrote no JSON report.'],
            new DevToolsCapabilities('/project', $runner, '/tools/phil-dev')->checkPackages(),
        );
        self::assertSame([\PHP_BINARY.' /tools/phil-dev check-packages --format=json --no-interaction'], $runner->commands());
    }

    public function testThePhilDevOfThePackageByDefault(): void
    {
        $runner = new RecordingRunner([new ProcessResult(0, '{}')]);
        new DevToolsCapabilities('/project', $runner)->checkDocs();

        self::assertSame(realpath(\dirname(__DIR__, 3).'/bin/phil-dev'), realpath($runner->runs[0]['command'][1]));
    }

    public function testTheMergeLockHeld(): void
    {
        $git = $this->temporaryDirectory();
        file_put_contents($git.'/fusion-lot.lock', new LockHolder(null, 'r9-lot', 'b/r9-lot', '2026-12-17T10:00:00+00:00')->toJson());
        touch($git.'/fusion-lot.lock', time() - 3600);
        $runner = new RecordingRunner([new ProcessResult(0, $git."\n")]);

        $state = new DevToolsCapabilities('/project', $runner)->mergeLock();

        self::assertSame(['git rev-parse --path-format=absolute --git-common-dir'], $runner->commands());
        self::assertSame('/project', $runner->runs[0]['directory']);
        self::assertIsInt($state['idle_seconds']);
        self::assertGreaterThanOrEqual(3600, $state['idle_seconds']);
        unset($state['idle_seconds']);
        self::assertSame([
            'repository' => true,
            'file' => $git.'/fusion-lot.lock',
            'held' => true,
            'holder' => ['pid' => null, 'started' => '2026-12-17T10:00:00+00:00', 'lot' => 'r9-lot', 'branch' => 'b/r9-lot'],
            'stale' => 'it has not moved for 60 minutes',
        ], $state);
    }

    public function testTheMergeLockFree(): void
    {
        $git = $this->temporaryDirectory();

        self::assertSame(
            ['repository' => true, 'file' => $git.'/fusion-lot.lock', 'held' => false],
            new DevToolsCapabilities('/project', new RecordingRunner([new ProcessResult(0, $git)]))->mergeLock(),
        );
    }

    public function testOutsideARepository(): void
    {
        self::assertSame(['repository' => false, 'held' => false], new DevToolsCapabilities('/project', new RecordingRunner([new ProcessResult(128)]))->mergeLock());
    }
}
