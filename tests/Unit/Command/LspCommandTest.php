<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Command;

use Phil\DevTools\Command\LspCommand;
use Phil\DevTools\Process\ProcessResult;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(LspCommand::class)]
final class LspCommandTest extends CommandTestCase
{
    private const string KERNEL = "<?php\nnamespace Phil\\SlugBundle\\Tests\\Functional\\App;\nfinal class TestKernel extends Kernel {}\n";

    private const string CODES = "config.unknown_key\n  route.not_found\r\n\nSome note\nsee config.duplicate_key\nroute.missing_parameters below\ntemplate.not_found\n";

    public function testEachApplicationWithEveryCodeBlocking(): void
    {
        $root = $this->fixture('monorepo');
        $this->put($root.'/bin/console', '');
        $this->put($root.'/packages/tilttek-dice/composer.json', '{"name": "tilttek/dice-site", "type": "project"}');
        $this->put($root.'/packages/tilttek-dice/bin/console', '');
        $path = $this->executables(['symfony']);
        $tester = $this->tester($root, 'lsp', [new ProcessResult(0, self::CODES), new ProcessResult(0), new ProcessResult(1)]);

        $status = $this->withEnvironment('GITHUB_ACTIONS', null, fn (): int => $this->withEnvironment('PATH', $path, static fn (): int => $tester->execute(['arguments' => ['--source-only']])));

        self::assertSame(1, $status);
        self::assertSame([
            $path.'/symfony lsp:check --list-codes',
            $path.'/symfony lsp:check --format=human --fail-on=config.unknown_key,route.not_found,template.not_found --source-only',
            $path.'/symfony lsp:check --format=human --fail-on=config.unknown_key,route.not_found,template.not_found --source-only',
        ], $this->runner->commands());
        self::assertSame($root, $this->runner->runs[1]['directory']);
        self::assertSame($root.'/packages/tilttek-dice', $this->runner->runs[2]['directory']);
        self::assertStringContainsString("packages/slug-bundle: a symfony-bundle, not an application: skipped.\n== the root\n== packages/tilttek-dice\n", $tester->getDisplay());
    }

    public function testEachBundleFromACopyBootedByItsTestKernel(): void
    {
        $root = $this->fixture('monorepo');
        $this->put($root.'/packages/slug-bundle/tests/Functional/App/TestKernel.php', self::KERNEL);
        $this->put($root.'/packages/slug-bundle/var/cache/left-out.php', '<?php');
        $this->put($root.'/packages/tilttek-dice/tests/Functional/App/TestKernel.php', "<?php\nnamespace Tilttek\\Dice;\nfinal class TestKernel extends Kernel {}\n");
        $path = $this->executables(['symfony']);
        $tester = $this->tester($root, 'lsp', [new ProcessResult(0, self::CODES), new ProcessResult(10), new ProcessResult(0)]);
        $copies = sys_get_temp_dir().'/phil-dev-lsp-'.hash('xxh128', $root);
        $seen = [];
        $this->runner->onRun = static function () use ($copies, &$seen): void {
            $seen = [] !== $seen ? $seen : [
                'configuration' => json_decode((string) file_get_contents($copies.'/.symfony-lsp.json'), true, flags: \JSON_THROW_ON_ERROR),
                'vendor' => readlink($copies.'/packages/slug-bundle/vendor/phil'),
                'kernel' => is_file($copies.'/packages/slug-bundle/tests/Functional/App/TestKernel.php'),
                'var' => is_dir($copies.'/packages/slug-bundle/var'),
                'stale' => is_dir($copies.'/stale'),
            ];
        };
        mkdir($copies.'/stale', 0o777, true);

        $status = $this->withEnvironment('GITHUB_ACTIONS', null, fn (): int => $this->withEnvironment('PATH', $path, static fn (): int => $tester->execute([])));

        self::assertSame(1, $status);
        self::assertSame([
            $path.'/symfony lsp:check --list-codes',
            $path.'/symfony lsp:check --format=human --fail-on=config.unknown_key,route.not_found,template.not_found --workspace='.$copies.' --config='.$copies.'/.symfony-lsp.json',
            $path.'/symfony lsp:check --format=human --fail-on=config.unknown_key,route.not_found,template.not_found --workspace='.$copies.' --config='.$copies.'/.symfony-lsp.json',
        ], $this->runner->commands());
        self::assertSame($copies.'/packages/slug-bundle', $this->runner->runs[1]['directory']);
        self::assertSame($copies.'/packages/tilttek-dice', $this->runner->runs[2]['directory']);
        self::assertSame(['TMPDIR' => $root.'/var/tmp'], $this->runner->runs[1]['environment']);
        self::assertSame([
            'configuration' => [
                'version' => 1,
                'projectRoots' => ['packages/slug-bundle'],
                'projects' => ['packages/slug-bundle' => ['kernel' => 'Phil\SlugBundle\Tests\Functional\App\TestKernel', 'environment' => 'test']],
            ],
            'vendor' => $root.'/vendor/phil',
            'kernel' => true,
            'var' => false,
            'stale' => false,
        ], $seen);
        self::assertDirectoryDoesNotExist($copies);
        self::assertSame("== packages/slug-bundle, booted by Phil\\SlugBundle\\Tests\\Functional\\App\\TestKernel\n== packages/tilttek-dice, booted by Tilttek\\Dice\\TestKernel\n", $tester->getDisplay());
    }

    public function testAKernelThatDoesNotBootIsCheckedFromTheSources(): void
    {
        $root = $this->package([], ['name' => 'phil/slug-bundle', 'type' => 'symfony-bundle']);
        $this->put($root.'/tests/Functional/App/TestKernel.php', self::KERNEL);
        $path = $this->executables(['symfony']);
        $tester = $this->tester($root, 'lsp', [new ProcessResult(0, self::CODES), new ProcessResult(12), new ProcessResult(0)]);
        $copies = sys_get_temp_dir().'/phil-dev-lsp-'.hash('xxh128', $root);

        $status = $this->withEnvironment('GITHUB_ACTIONS', null, fn (): int => $this->withEnvironment('PATH', $path, static fn (): int => $tester->execute([])));

        self::assertSame(0, $status);
        $check = $path.'/symfony lsp:check --format=human --fail-on=config.unknown_key,route.not_found,template.not_found --workspace='.$copies.' --config='.$copies.'/.symfony-lsp.json';
        self::assertSame([$path.'/symfony lsp:check --list-codes', $check, $check.' --source-only'], $this->runner->commands());
        self::assertSame($copies, $this->runner->runs[2]['directory']);
        self::assertSame(['TMPDIR' => $root.'/var/tmp'], $this->runner->runs[2]['environment']);
        self::assertSame("== the root, booted by Phil\\SlugBundle\\Tests\\Functional\\App\\TestKernel\nthe root: the test kernel did not boot; checked again from the sources alone (--source-only).\n", $tester->getDisplay());
        self::assertDirectoryDoesNotExist($copies);
    }

    public function testFromTheSourcesAloneAnIncompleteCheckFails(): void
    {
        $root = $this->package([], ['name' => 'phil/slug-bundle', 'type' => 'symfony-bundle']);
        $this->put($root.'/tests/Functional/App/TestKernel.php', self::KERNEL);
        $path = $this->executables(['symfony']);
        $tester = $this->tester($root, 'lsp', [new ProcessResult(0, self::CODES), new ProcessResult(12)]);

        $status = $this->withEnvironment('PATH', $path, static fn (): int => $tester->execute(['arguments' => ['--source-only']]));

        self::assertSame(1, $status);
        self::assertCount(2, $this->runner->runs);
        self::assertStringContainsString(' --source-only --workspace=', $this->runner->commands()[1]);
        self::assertStringNotContainsString('did not boot', $tester->getDisplay());
    }

    public function testAnApplicationIsNotCheckedAsABundle(): void
    {
        $root = $this->package([], ['type' => 'project']);
        $this->put($root.'/bin/console', '');
        $this->put($root.'/tests/Functional/App/TestKernel.php', self::KERNEL);
        $path = $this->executables(['symfony']);
        $tester = $this->tester($root, 'lsp', [new ProcessResult(0, self::CODES)]);

        self::assertSame(0, $this->withEnvironment('PATH', $path, static fn (): int => $tester->execute([])));
        self::assertCount(2, $this->runner->runs);
        self::assertSame($root, $this->runner->runs[1]['directory']);
        self::assertSame("== the root\n", $tester->getDisplay());
    }

    public function testAKernelFileWithoutKernel(): void
    {
        $root = $this->fixture('monorepo');
        $this->put($root.'/packages/slug-bundle/tests/Functional/App/TestKernel.php', "<?php\nfinal class TestKernel {}");
        $this->put($root.'/packages/tilttek-dice/bin/console', '');
        $tester = $this->tester($root, 'lsp');

        self::assertSame(0, $tester->execute([]));
        self::assertSame("packages/slug-bundle: tests/Functional/App/TestKernel.php declares no kernel: skipped.\npackages/tilttek-dice: a library, not an application: skipped.\nNo Symfony application (bin/console) nor test kernel (tests/Functional/App/TestKernel.php): nothing to check.\n", $tester->getDisplay());
        self::assertSame([], $this->runner->runs);
    }

    public function testTheGitHubFormatUnderGitHubActions(): void
    {
        $root = $this->package([], ['type' => 'project']);
        $this->put($root.'/bin/console', '');
        $path = $this->executables(['symfony']);
        $tester = $this->tester($root, 'lsp', [new ProcessResult(0, self::CODES)]);

        $status = $this->withEnvironment('GITHUB_ACTIONS', 'true', fn (): int => $this->withEnvironment('PATH', $path, static fn (): int => $tester->execute([])));

        self::assertSame(0, $status);
        self::assertStringStartsWith($path.'/symfony lsp:check --format=github ', $this->runner->commands()[1]);
    }

    public function testNoApplication(): void
    {
        $tester = $this->tester($this->fixture('monorepo'), 'lsp');

        self::assertSame(0, $tester->execute([]));
        self::assertSame("packages/slug-bundle: a symfony-bundle, not an application: skipped.\nNo Symfony application (bin/console) nor test kernel (tests/Functional/App/TestKernel.php): nothing to check.\n", $tester->getDisplay());
        self::assertSame([], $this->runner->runs);
    }

    public function testWithoutTheSymfonyCli(): void
    {
        $root = $this->package([], ['type' => 'project']);
        $this->put($root.'/bin/console', '');
        $tester = $this->tester($root, 'lsp');

        self::assertSame(1, $this->withEnvironment('PATH', $this->executables([]), static fn (): int => $tester->execute([])));
        self::assertStringContainsString('The Symfony CLI (symfony) is not on the PATH', $tester->getDisplay());
        self::assertSame([], $this->runner->runs);
    }

    public function testNoCodeListed(): void
    {
        $root = $this->package([], ['type' => 'project']);
        $this->put($root.'/bin/console', '');
        $tester = $this->tester($root, 'lsp', [new ProcessResult(0, "nothing here\n")]);

        self::assertSame(1, $this->withEnvironment('PATH', $this->executables(['symfony']), static fn (): int => $tester->execute([])));
        self::assertStringContainsString('listed no diagnostic code', $tester->getDisplay());
        self::assertCount(1, $this->runner->runs);
    }

    public function testTheListingFails(): void
    {
        $root = $this->package([], ['type' => 'project']);
        $this->put($root.'/bin/console', '');
        $tester = $this->tester($root, 'lsp', [new ProcessResult(1, self::CODES)]);

        self::assertSame(1, $this->withEnvironment('PATH', $this->executables(['symfony']), static fn (): int => $tester->execute([])));
        self::assertCount(1, $this->runner->runs);
    }

    public function testTurnedOff(): void
    {
        $root = $this->package(['gates' => ['lsp' => false]], ['type' => 'project']);
        $this->put($root.'/bin/console', '');
        $tester = $this->tester($root, 'lsp');

        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('The lsp gate is turned off', $tester->getDisplay());
        self::assertSame([], $this->runner->runs);
    }
}
