<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Command;

use Phil\DevTools\Command\DoctrineAuditCommand;
use Phil\DevTools\DevTools;
use Phil\DevTools\Exception\InvalidManifest;
use Phil\DevTools\Process\ProcessResult;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DoctrineAuditCommand::class)]
final class DoctrineAuditCommandTest extends CommandTestCase
{
    private const array ORM = ['require' => ['doctrine/orm' => '^3.6']];

    public function testNoPackageUsesDoctrine(): void
    {
        $root = $this->package(composer: ['require' => ['symfony/framework-bundle' => '^8.2']]);
        $this->kernel($root, 'App');
        $tester = $this->tester($root, 'doctrine:audit');

        self::assertSame(0, $tester->execute([]));
        self::assertSame("No package that uses Doctrine has a functional test application: nothing to audit.\n", $tester->getDisplay());
        self::assertSame([], $this->runner->runs);
    }

    public function testAPackageThatUsesDoctrineWithoutAnApplication(): void
    {
        $tester = $this->tester($this->package(composer: self::ORM), 'doctrine:audit');

        self::assertSame(0, $tester->execute([]));
        self::assertSame("No package that uses Doctrine has a functional test application: nothing to audit.\n", $tester->getDisplay());
        self::assertSame([], $this->runner->runs);
    }

    public function testTheFirstRunWritesTheBaselineOfEveryKernel(): void
    {
        $root = $this->package(composer: self::ORM);
        $this->kernel($root, 'App');
        $this->kernel($root, 'History');
        $tester = $this->tester($root, 'doctrine:audit');
        $found = $root.'/var/phil-dev/doctrine/found.json';
        $temporary = $root.'/var/tmp/doctrine-audit';
        $this->runner->onRun = function (array $command) use ($found, $temporary): void {
            // Each kernel starts from an empty TMPDIR, and without the findings of the one before.
            self::assertSame([], glob($temporary.'/*'));
            self::assertFileDoesNotExist($found);
            file_put_contents($temporary.'/container.php', '');
            file_put_contents($found, $this->baseline(str_contains($command[3], 'History') ? ['b2', 'a1'] : ['b2']));
        };

        self::assertSame(0, $tester->execute([]));

        $script = \PHP_BINARY.' '.DevTools::resource('doctrine/audit.php').' '.$root.'/vendor/autoload.php ';
        self::assertSame([
            $script.'App\\Tests\\Functional\\App\\Kernel '.$root.' generate '.$found.' info '.$root.'/src',
            $script.'App\\Tests\\Functional\\History\\Kernel '.$root.' generate '.$found.' info '.$root.'/src',
        ], $this->runner->commands());
        self::assertSame([$root, $root], array_column($this->runner->runs, 'directory'));
        self::assertSame([['TMPDIR' => $temporary], ['TMPDIR' => $temporary]], array_column($this->runner->runs, 'environment'));
        self::assertDirectoryDoesNotExist($temporary);
        self::assertSame(['a1', 'b2'], $this->ids($root.'/'.DoctrineAuditCommand::BASELINE));
        self::assertSame("== phil/example: writing tests/doctrine-doctor-baseline.json\n2 findings in the baseline.\n", $tester->getDisplay());
    }

    public function testABaselineOfOneFinding(): void
    {
        $root = $this->package(composer: ['require-dev' => ['doctrine/doctrine-bundle' => '^3.4']]);
        $this->kernel($root, 'App');
        $this->put($root.'/var/phil-dev/doctrine/found.json', $this->baseline(['stale']));
        $tester = $this->tester($root, 'doctrine:audit');
        $this->runner->onRun = function (array $command): void {
            $this->put($command[6], $this->baseline(['a1']));
        };

        self::assertSame(0, $tester->execute([]));
        self::assertSame(['a1'], $this->ids($root.'/'.DoctrineAuditCommand::BASELINE));
        self::assertStringEndsWith("\n1 finding in the baseline.\n", $tester->getDisplay());
    }

    public function testAKernelWithoutDoctrineBundleAddsNoFinding(): void
    {
        $root = $this->package(composer: self::ORM);
        $this->kernel($root, 'App');
        $this->kernel($root, 'Plain');
        $tester = $this->tester($root, 'doctrine:audit');
        $this->runner->onRun = function (array $command): void {
            if (str_contains($command[3], '\\App\\')) {
                $this->put($command[6], $this->baseline(['a1']));
            }
        };

        self::assertSame(0, $tester->execute([]));
        self::assertSame(['a1'], $this->ids($root.'/'.DoctrineAuditCommand::BASELINE));
    }

    public function testNoKernelRegistersDoctrineBundle(): void
    {
        $root = $this->package(composer: self::ORM);
        $this->kernel($root, 'App');
        $tester = $this->tester($root, 'doctrine:audit');

        self::assertSame(0, $tester->execute([]));
        self::assertFileDoesNotExist($root.'/'.DoctrineAuditCommand::BASELINE);
        self::assertSame("== phil/example: writing tests/doctrine-doctor-baseline.json\nNo kernel registers DoctrineBundle: no baseline.\n", $tester->getDisplay());
    }

    public function testAKernelThatFailsWritesNoBaseline(): void
    {
        $root = $this->package(composer: self::ORM);
        $this->kernel($root, 'App');
        $this->kernel($root, 'History');
        $tester = $this->tester($root, 'doctrine:audit', [new ProcessResult(1)]);

        self::assertSame(1, $tester->execute([]));
        self::assertCount(1, $this->runner->runs);
        self::assertFileDoesNotExist($root.'/'.DoctrineAuditCommand::BASELINE);
        self::assertDirectoryDoesNotExist($root.'/var/tmp/doctrine-audit');
    }

    public function testEachKernelAgainstTheBaseline(): void
    {
        $root = $this->package(composer: self::ORM);
        $this->kernel($root, 'App');
        $this->kernel($root, 'History');
        $baseline = $root.'/'.DoctrineAuditCommand::BASELINE;
        $this->put($baseline, $this->baseline(['a1']));
        $this->put($root.'/var/tmp/doctrine-audit/stale/container.php', '');
        $tester = $this->tester($root, 'doctrine:audit', [new ProcessResult(1), new ProcessResult(0)]);
        $this->runner->onRun = static function () use ($root): void {
            self::assertFileDoesNotExist($root.'/var/tmp/doctrine-audit/stale/container.php');
        };

        self::assertSame(1, $tester->execute([]));

        $script = \PHP_BINARY.' '.DevTools::resource('doctrine/audit.php').' '.$root.'/vendor/autoload.php ';
        self::assertSame([
            $script.'App\\Tests\\Functional\\App\\Kernel '.$root.' check '.$baseline.' info '.$root.'/src',
            $script.'App\\Tests\\Functional\\History\\Kernel '.$root.' check '.$baseline.' info '.$root.'/src',
        ], $this->runner->commands());
        self::assertSame(['a1'], $this->ids($baseline));
        self::assertDirectoryDoesNotExist($root.'/var/tmp/doctrine-audit');
        self::assertSame("== phil/example: against tests/doctrine-doctor-baseline.json\n", $tester->getDisplay());
    }

    public function testEveryKernelPasses(): void
    {
        $root = $this->package(composer: self::ORM);
        $this->kernel($root, 'App');
        $this->put($root.'/'.DoctrineAuditCommand::BASELINE, $this->baseline([]));
        $tester = $this->tester($root, 'doctrine:audit');

        self::assertSame(0, $tester->execute([]));
        self::assertCount(1, $this->runner->runs);
    }

    public function testTheSeverityThatFailsComesFromTheRoot(): void
    {
        $root = $this->package(['doctrine' => ['fail_on' => 'warning']], self::ORM);
        $this->kernel($root, 'App');
        $baseline = $root.'/'.DoctrineAuditCommand::BASELINE;
        $this->put($baseline, $this->baseline([]));
        $tester = $this->tester($root, 'doctrine:audit');

        self::assertSame(0, $tester->execute([]));
        self::assertSame(['check', $baseline, 'warning', $root.'/src'], \array_slice($this->runner->runs[0]['command'], 5));
    }

    public function testAnUnknownSeverity(): void
    {
        $root = $this->package(['doctrine' => ['fail_on' => 'error']], self::ORM);
        $tester = $this->tester($root, 'doctrine:audit');

        $this->expectException(InvalidManifest::class);
        $this->expectExceptionMessageIsOrContains('"doctrine.fail_on" must be info, warning or critical.');

        $tester->execute([]);
    }

    public function testASeverityThatIsNotAString(): void
    {
        $root = $this->package(['doctrine' => ['fail_on' => ['info']]], self::ORM);
        $tester = $this->tester($root, 'doctrine:audit');

        $this->expectException(InvalidManifest::class);

        $tester->execute([]);
    }

    public function testTheBaselineWrittenAgain(): void
    {
        $root = $this->package(composer: self::ORM);
        $this->kernel($root, 'App');
        $baseline = $root.'/'.DoctrineAuditCommand::BASELINE;
        $this->put($baseline, $this->baseline(['fixed', 'kept']));
        $tester = $this->tester($root, 'doctrine:audit');
        $this->runner->onRun = function (array $command): void {
            $this->put($command[6], $this->baseline(['kept']));
        };

        self::assertSame(0, $tester->execute(['--generate-baseline' => true]));
        self::assertSame('generate', $this->runner->runs[0]['command'][5]);
        self::assertSame(['kept'], $this->ids($baseline));
    }

    public function testAKernelLeftOutByTheManifest(): void
    {
        $root = $this->package(['doctrine' => ['skip' => ['App\\Tests\\Functional\\Api\\Kernel']]], self::ORM);
        $this->kernel($root, 'Api');
        $this->kernel($root, 'App');
        $this->put($root.'/'.DoctrineAuditCommand::BASELINE, $this->baseline([]));
        $tester = $this->tester($root, 'doctrine:audit');

        self::assertSame(0, $tester->execute([]));
        self::assertSame(['App\\Tests\\Functional\\App\\Kernel'], array_map(static fn (array $run): string => $run['command'][3], $this->runner->runs));
    }

    public function testEveryKernelLeftOut(): void
    {
        $root = $this->package(['doctrine' => ['skip' => ['App\\Tests\\Functional\\App\\Kernel']]], self::ORM);
        $this->kernel($root, 'App');
        $tester = $this->tester($root, 'doctrine:audit');

        self::assertSame(0, $tester->execute([]));
        self::assertSame("No package that uses Doctrine has a functional test application: nothing to audit.\n", $tester->getDisplay());
    }

    public function testEveryPackageThatUsesDoctrine(): void
    {
        $root = $this->monorepo();
        $this->put($root.'/packages/slug/tests/Functional/App/Kernel.php', "<?php\nnamespace Phil\\Slug\\Tests\\Functional\\App;\nfinal class Kernel extends BaseKernel {}");
        $this->put($root.'/packages/tilttek-dice/composer.json', (string) json_encode(['name' => 'tilttek/dice', 'require-dev' => ['doctrine/doctrine-bundle' => '^3.4']]));
        $this->put($root.'/packages/tilttek-dice/tests/Functional/App/Kernel.php', "<?php\nnamespace Tilttek\\Dice\\Tests\\Functional\\App;\nfinal class Kernel extends BaseKernel {}");
        $this->put($root.'/packages/tilttek-dice/'.DoctrineAuditCommand::BASELINE, $this->baseline([]));
        $tester = $this->tester($root, 'doctrine:audit');

        self::assertSame(0, $tester->execute([]));
        self::assertSame(['Phil\\SlugBundle\\Tests\\Functional\\App\\Kernel', 'Tilttek\\Dice\\Tests\\Functional\\App\\Kernel'], array_map(static fn (array $run): string => $run['command'][3], $this->runner->runs));
    }

    public function testAPackageNotNamed(): void
    {
        $tester = $this->tester($this->monorepo(), 'doctrine:audit');

        self::assertSame(0, $tester->execute(['packages' => ['slug']]));
        self::assertSame([], $this->runner->runs);
    }

    public function testEachSourceDirectoryOfThePackageNamed(): void
    {
        $root = $this->monorepo();
        $tester = $this->tester($root, 'doctrine:audit');

        self::assertSame(0, $tester->execute(['packages' => ['slug-bundle']]));
        self::assertSame($root, $this->runner->runs[0]['command'][4], 'The findings are named relative to the root of the monorepo.');
        self::assertSame([$root.'/packages/slug-bundle/src', $root.'/packages/slug-bundle/legacy'], \array_slice($this->runner->runs[0]['command'], 8));
    }

    public function testTheGateTurnedOff(): void
    {
        $root = $this->package(['gates' => ['doctrine' => false]], self::ORM);
        $this->kernel($root, 'App');
        $tester = $this->tester($root, 'doctrine:audit');

        self::assertSame(0, $tester->execute([]));
        self::assertSame("The doctrine gate is turned off in phil-dev.php.\n", $tester->getDisplay());
        self::assertSame([], $this->runner->runs);
    }

    public function testAPackageWithoutSourceDirectory(): void
    {
        $root = $this->package(composer: [...self::ORM, 'autoload' => []]);
        $this->kernel($root, 'App');
        $this->put($root.'/'.DoctrineAuditCommand::BASELINE, $this->baseline([]));
        $tester = $this->tester($root, 'doctrine:audit');

        self::assertSame(0, $tester->execute([]));
        self::assertSame([$root.'/src'], \array_slice($this->runner->runs[0]['command'], 8));
    }

    /**
     * The monorepo fixture, its slug-bundle using Doctrine from two source directories, with a baseline.
     */
    private function monorepo(): string
    {
        $root = $this->fixture('monorepo');
        $this->put($root.'/packages/slug-bundle/composer.json', (string) json_encode(['name' => 'phil/slug-bundle', 'require' => ['doctrine/orm' => '^3.6'], 'autoload' => ['psr-4' => ['Phil\\SlugBundle\\' => 'src/', 'Phil\\SlugBundle\\Legacy\\' => 'legacy/']]]));
        mkdir($root.'/packages/slug-bundle/legacy');
        $this->put($root.'/packages/slug-bundle/tests/Functional/App/Kernel.php', "<?php\nnamespace Phil\\SlugBundle\\Tests\\Functional\\App;\nfinal class Kernel extends BaseKernel {}");
        $this->put($root.'/packages/slug-bundle/'.DoctrineAuditCommand::BASELINE, $this->baseline([]));

        return $root;
    }

    private function kernel(string $root, string $application): void
    {
        $this->put($root.'/tests/Functional/'.$application.'/Kernel.php', "<?php\nnamespace App\\Tests\\Functional\\{$application};\nfinal class Kernel extends BaseKernel {}");
    }

    /**
     * @param list<string> $ids
     */
    private function baseline(array $ids): string
    {
        return json_encode(['doctrine_doctor_baseline' => 1, 'findings' => array_map(static fn (string $id): array => ['id' => $id, 'file' => null], $ids)], \JSON_THROW_ON_ERROR);
    }

    /**
     * @return list<mixed>
     */
    private function ids(string $baseline): array
    {
        $data = json_decode((string) file_get_contents($baseline), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        self::assertIsArray($data['findings']);

        return array_column($data['findings'], 'id');
    }
}
