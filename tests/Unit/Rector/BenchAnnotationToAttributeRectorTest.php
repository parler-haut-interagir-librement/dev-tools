<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Rector;

use Iterator;
use Override;
use Phil\DevTools\DevTools;
use Phil\DevTools\Rector\BenchAnnotationToAttributeRector;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Rector\Testing\PHPUnit\AbstractRectorTestCase;

// Rector lives in its own vendor-bin: required by this package, it would mix with the one that checks it.
require_once DevTools::directory().'/vendor-bin/rector/vendor/autoload.php';

/**
 * Each fixture is a file before and after the rule, around `-----`; a fixture without it stays as it is.
 */
#[CoversClass(BenchAnnotationToAttributeRector::class)]
final class BenchAnnotationToAttributeRectorTest extends AbstractRectorTestCase
{
    #[DataProvider('fixtures')]
    public function testTheAnnotationsBecomeAttributes(string $file): void
    {
        $this->doTestFile($file);
    }

    /**
     * @return Iterator<string, array{string}>
     */
    public static function fixtures(): Iterator
    {
        foreach (['every-annotation', 'attribute-present', 'no-equal', 'not-a-benchmark'] as $name) {
            yield $name => [DevTools::directory().'/tests/Fixtures/rector/bench-attributes/'.$name.'.php.inc'];
        }
    }

    public function testTheSharedConfigurationLoadsTheRule(): void
    {
        self::assertStringContainsString('->withRules([BenchAnnotationToAttributeRector::class])', (string) file_get_contents(DevTools::directory().'/config/rector.php'));
    }

    #[Override]
    public function provideConfigFilePath(): string
    {
        return DevTools::directory().'/tests/Fixtures/rector/bench-attributes/rector.php';
    }
}
