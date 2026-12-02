<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Command;

use Ergebnis\PHPUnit\SlowTestDetector\Attribute\MaximumDuration;
use Phil\DevTools\Command\LintAppsCommand;
use Phil\DevTools\DevTools;
use Phil\DevTools\Process\LocalProcessRunner;
use Phil\DevTools\Process\ProcessResult;
use Phil\DevTools\Tests\Unit\Command\LintApp\BrokenTranslationKernel;
use Phil\DevTools\Tests\Unit\Command\LintApp\CleanTranslationKernel;
use Phil\DevTools\Tests\Unit\Support\TemporaryDirectory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The script `lint-apps` runs for each kernel, run for real: on the paths that need no Symfony application, and on two
 * applications with a translator.
 */
#[CoversClass(LintAppsCommand::class)]
final class LintAppScriptTest extends TestCase
{
    use TemporaryDirectory;

    public function testTheUsage(): void
    {
        $result = $this->script([]);

        self::assertSame(2, $result->exitCode);
        self::assertSame("Usage: php app.php <autoload.php> <kernel class>\n", $result->output);
    }

    public function testAMissingAutoloader(): void
    {
        $result = $this->script(['/missing/autoload.php', 'App\\Kernel']);

        self::assertSame(1, $result->exitCode);
        self::assertSame("Run composer install first: /missing/autoload.php does not exist.\n", $result->output);
    }

    public function testAClassThatIsNotAKernel(): void
    {
        $result = $this->script([DevTools::directory().'/vendor/autoload.php', DevTools::class]);

        self::assertSame(0, $result->exitCode);
        self::assertSame(DevTools::class." is not a kernel: skipped.\n", $result->output);
    }

    public function testAClassThatDoesNotExist(): void
    {
        $result = $this->script([DevTools::directory().'/vendor/autoload.php', 'App\\MissingKernel']);

        self::assertSame(0, $result->exitCode);
        self::assertSame("App\\MissingKernel is not a kernel: skipped.\n", $result->output);
    }

    /** The application boots in a process of its own, with a cold cache. */
    #[MaximumDuration(3000)]
    public function testTheTranslationsOfEachLocaleAreLinted(): void
    {
        $result = $this->script([DevTools::directory().'/vendor/autoload.php', CleanTranslationKernel::class], ['TMPDIR' => $this->temporaryDirectory()]);

        self::assertSame(0, $result->exitCode, $result->output);
        self::assertMatchesRegularExpression('/^\s+en\s+messages\s+Yes\s*$/m', $result->output);
        self::assertMatchesRegularExpression('/^\s+fr\s+messages\s+Yes\s*$/m', $result->output);
        self::assertStringContainsString('All translations are valid.', $result->output);
    }

    #[MaximumDuration(3000)]
    public function testABrokenTranslationFailsTheApplication(): void
    {
        $result = $this->script([DevTools::directory().'/vendor/autoload.php', BrokenTranslationKernel::class], ['TMPDIR' => $this->temporaryDirectory()]);

        self::assertSame(1, $result->exitCode, $result->output);
        self::assertMatchesRegularExpression('/^\s+fr\s+messages\s+No\s*$/m', $result->output);
        self::assertStringContainsString('Translation key "items" is invalid', $result->output);
        self::assertStringContainsString('U_DEFAULT_KEYWORD_MISSING', $result->output);
    }

    /**
     * @param list<string>          $arguments
     * @param array<string, string> $environment
     */
    private function script(array $arguments, array $environment = []): ProcessResult
    {
        return new LocalProcessRunner()->capture([\PHP_BINARY, DevTools::resource('lint/app.php'), ...$arguments], DevTools::directory(), $environment);
    }
}
