<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Integration;

use Ergebnis\PHPUnit\SlowTestDetector\Attribute\MaximumDuration;
use Phil\DevTools\Command\TaintCommand;
use Phil\DevTools\Config\PsalmConfig;
use Phil\DevTools\Console\Application;
use Phil\DevTools\DevTools;
use Phil\DevTools\Tests\Unit\Support\TemporaryDirectory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The SQL sinks of `resources/psalm/sql.phpstub` run by Psalm on tests/Fixtures/taint-doctrine: a value of the request
 * given to a query builder of DBAL or the ORM, or to the DQL or native SQL of an entity manager, is reported; a sort
 * picked among literals, a bound parameter and an identifier the connection quotes are not.
 */
#[CoversClass(PsalmConfig::class)]
#[CoversClass(TaintCommand::class)]
final class TaintDoctrineTest extends TestCase
{
    use TemporaryDirectory;

    // Psalm analyses the fixture in a process of its own.
    #[MaximumDuration(5000)]
    public function testTheRequestIsFollowedIntoTheQueryBuilders(): void
    {
        $psalm = DevTools::directory().'/vendor-bin/psalm/vendor/bin/psalm';

        if (!is_file($psalm)) {
            self::markTestSkipped('Psalm is not installed in vendor-bin/psalm.');
        }

        $root = $this->fixture('taint-doctrine');
        $this->put($root.'/vendor-bin/psalm/vendor/bin/psalm', "#!/bin/sh\nexec ".escapeshellarg(\PHP_BINARY).' '.escapeshellarg($psalm)." \"\$@\"\n");
        chmod($root.'/vendor-bin/psalm/vendor/bin/psalm', 0o755);
        $tester = new CommandTester(new Application($root)->find('taint'));

        $exitCode = $tester->execute(['arguments' => ['--no-cache', '--threads=1']]);

        $expected = [];

        foreach (explode("\n", (string) file_get_contents($root.'/src/Reports.php')) as $index => $line) {
            if (str_ends_with($line, '// reported')) {
                $expected[] = \sprintf('%s/src/Reports.php:%d TaintedSql: Detected tainted SQL', $root, $index + 1);
            }
        }

        self::assertSame(1, $exitCode, $tester->getDisplay());
        self::assertCount(6, $expected);
        self::assertSame([...$expected, '6 tainted paths.'], explode("\n", trim($tester->getDisplay())));
    }
}
