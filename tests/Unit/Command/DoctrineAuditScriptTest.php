<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Command;

use Ergebnis\PHPUnit\SlowTestDetector\Attribute\MaximumDuration;
use Phil\DevTools\Command\DoctrineAuditCommand;
use Phil\DevTools\DevTools;
use Phil\DevTools\Fixtures\DoctrineAudit\DbalKernel;
use Phil\DevTools\Fixtures\DoctrineAudit\DoctrineKernel;
use Phil\DevTools\Fixtures\DoctrineAudit\PlainKernel;
use Phil\DevTools\Fixtures\DoctrineAudit\TenantKernel;
use Phil\DevTools\Process\LocalProcessRunner;
use Phil\DevTools\Process\ProcessResult;
use Phil\DevTools\Tests\Unit\Command\LintApp\CleanTranslationKernel;
use Phil\DevTools\Tests\Unit\Support\TemporaryDirectory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The script `doctrine:audit` runs for each kernel, run for real: on the paths that need no application, and on an
 * application with DoctrineBundle, an entity of its own and a configuration Doctrine Doctor reports.
 */
#[CoversClass(DoctrineAuditCommand::class)]
final class DoctrineAuditScriptTest extends TestCase
{
    use TemporaryDirectory;

    private const string DOCTRINE_KERNEL = DoctrineKernel::class;

    private const string DBAL_KERNEL = DbalKernel::class;

    private const string PLAIN_KERNEL = PlainKernel::class;

    private const string USAGE = "Usage: php audit.php <autoload.php> <kernel class> <root directory> check|generate <baseline> <fail-on> <source directory>...\n";

    public function testTheUsage(): void
    {
        $result = $this->script([]);

        self::assertSame(2, $result->exitCode);
        self::assertSame(self::USAGE, $result->output);
    }

    public function testNoSourceDirectory(): void
    {
        self::assertSame(self::USAGE, $this->script([$this->autoload(), self::DOCTRINE_KERNEL, $this->root(), 'check', 'baseline.json', 'info'])->output);
    }

    public function testAnUnknownMode(): void
    {
        $result = $this->script([$this->autoload(), self::DOCTRINE_KERNEL, $this->root(), 'fix', 'baseline.json', 'info', 'src']);

        self::assertSame(2, $result->exitCode);
        self::assertSame(self::USAGE, $result->output);
    }

    public function testAMissingAutoloader(): void
    {
        $result = $this->script(['/missing/autoload.php', 'App\\Kernel', $this->root(), 'check', 'baseline.json', 'info', 'src']);

        self::assertSame(1, $result->exitCode);
        self::assertSame("Run composer install first: /missing/autoload.php does not exist.\n", $result->output);
    }

    public function testAClassThatIsNotAKernel(): void
    {
        $result = $this->script([$this->autoload(), DevTools::class, $this->root(), 'check', 'baseline.json', 'info', 'src']);

        self::assertSame(0, $result->exitCode);
        self::assertSame(DevTools::class." is not a kernel: skipped.\n", $result->output);
    }

    public function testAKernelThatNeedsMore(): void
    {
        $result = $this->script([$this->autoload(), TenantKernel::class, $this->root(), 'check', 'baseline.json', 'info', 'src']);

        self::assertSame(0, $result->exitCode);
        self::assertSame("Phil\\DevTools\\Fixtures\\DoctrineAudit\\TenantKernel is not built from an environment and a debug flag alone: skipped.\n", $result->output);
    }

    #[MaximumDuration(3000)]
    public function testWithoutDoctrineDoctor(): void
    {
        $result = $this->script([DevTools::directory().'/vendor/autoload.php', CleanTranslationKernel::class, $this->root(), 'check', 'baseline.json', 'info', 'src']);

        self::assertSame(1, $result->exitCode);
        self::assertSame("Require ahmed-bhs/doctrine-doctor and symfony/framework-bundle in require-dev first.\n", $result->output);
    }

    #[MaximumDuration(3000)]
    public function testAKernelWithoutDoctrineBundle(): void
    {
        $result = $this->script([$this->autoload(), self::PLAIN_KERNEL, $this->root(), 'check', 'baseline.json', 'info', 'src'], ['TMPDIR' => $this->temporaryDirectory()]);

        self::assertSame(0, $result->exitCode, $result->output);
        self::assertSame(self::PLAIN_KERNEL." does not register DoctrineBundle: skipped.\n", $result->output);
    }

    #[MaximumDuration(5000)]
    public function testTheBaselineThenACleanRun(): void
    {
        $directory = $this->temporaryDirectory();
        $baseline = $directory.'/baseline.json';
        $environment = ['TMPDIR' => $directory];

        $generated = $this->script([$this->autoload(), self::DOCTRINE_KERNEL, $this->root(), 'generate', $baseline, 'info', $this->entities()], $environment);

        self::assertSame(0, $generated->exitCode, $generated->output);
        $findings = json_decode((string) file_get_contents($baseline), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($findings);
        self::assertIsArray($findings['findings']);
        $titles = array_column($findings['findings'], 'title');
        self::assertContains('Float Used for Money: Ticket::$price', $titles, 'The analyzers that read code read the source directory given.');
        self::assertContains('Hardcoded Database Credentials: user', $titles);
        self::assertContains('src/Entity/Ticket.php', array_column($findings['findings'], 'file'), 'A file is named relative to the root.');

        $checked = $this->script([$this->autoload(), self::DOCTRINE_KERNEL, $this->root(), 'check', $baseline, 'info', $this->entities()], $environment);

        self::assertSame(0, $checked->exitCode, $checked->output);
        self::assertStringContainsString('ignored by the baseline', $checked->output);
    }

    #[MaximumDuration(5000)]
    public function testAnApplicationWithoutTheOrm(): void
    {
        $directory = $this->temporaryDirectory();
        $result = $this->script([$this->autoload(), self::DBAL_KERNEL, $this->root(), 'generate', $directory.'/baseline.json', 'info', $this->entities()], ['TMPDIR' => $directory]);

        self::assertSame(0, $result->exitCode, $result->output);
        self::assertFileExists($directory.'/baseline.json');
    }

    #[MaximumDuration(5000)]
    public function testAFindingAboveTheSeverityFails(): void
    {
        $result = $this->script([$this->autoload(), self::DOCTRINE_KERNEL, $this->root(), 'check', '/missing/baseline.json', 'critical', $this->entities()], ['TMPDIR' => $this->temporaryDirectory()]);

        self::assertSame(1, $result->exitCode, $result->output);
        self::assertStringContainsString('Float Used for Money', $result->output);
    }

    #[MaximumDuration(5000)]
    public function testAContainerCompiledWithoutDoctrineDoctor(): void
    {
        $environment = ['TMPDIR' => $this->temporaryDirectory()];
        // The kernel booted as it is, without debug as the script boots it, leaves its container in its cache directory.
        $booted = new LocalProcessRunner()->capture([\PHP_BINARY, '-r', \sprintf('require %s; new %s("test", false)->boot();', var_export($this->autoload(), true), self::DOCTRINE_KERNEL)], DevTools::directory(), $environment);
        self::assertSame(0, $booted->exitCode, $booted->output);

        $result = $this->script([$this->autoload(), self::DOCTRINE_KERNEL, $this->root(), 'check', 'baseline.json', 'info', $this->entities()], $environment);

        self::assertSame(1, $result->exitCode, $result->output);
        self::assertStringStartsWith(self::DOCTRINE_KERNEL.": Doctrine Doctor is not in its container; clear the kernel's cache directory, ".$environment['TMPDIR'].'/', $result->output);
    }

    /**
     * The autoloader of `vendor-bin/doctrine-doctor`, which installs Doctrine Doctor, DoctrineBundle and the ORM
     * apart from this package's: the stand-ins of Doctrine the PHPStan rules are tested against would meet the real
     * classes otherwise. It loads the applications of `tests/Fixtures/doctrine-audit`.
     */
    private function autoload(): string
    {
        return DevTools::directory().'/vendor-bin/doctrine-doctor/vendor/autoload.php';
    }

    private function root(): string
    {
        return \dirname(__DIR__, 2).'/Fixtures/doctrine-audit';
    }

    private function entities(): string
    {
        return \dirname(__DIR__, 2).'/Fixtures/doctrine-audit/src/Entity';
    }

    /**
     * @param list<string>          $arguments
     * @param array<string, string> $environment
     */
    private function script(array $arguments, array $environment = []): ProcessResult
    {
        return new LocalProcessRunner()->capture([\PHP_BINARY, DevTools::resource('doctrine/audit.php'), ...$arguments], DevTools::directory(), $environment);
    }
}
