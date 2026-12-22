<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\PhpStan;

use Override;
use Phil\DevTools\DevTools;
use Phil\DevTools\PhpStan\SprintfLiteralStringExtension;
use PHPStan\Testing\TypeInferenceTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(SprintfLiteralStringExtension::class)]
final class SprintfLiteralStringExtensionTest extends TypeInferenceTestCase
{
    private const string FIXTURES = __DIR__.'/../../Fixtures/phpstan/';

    /**
     * Gathered in the test, not in a data provider: PHPUnit counts the coverage of the test alone.
     */
    public function testTheTypes(): void
    {
        $asserts = self::gatherAssertTypes(self::FIXTURES.'sprintf-literal.php');
        self::assertCount(12, $asserts);

        foreach ($asserts as $assert) {
            $this->assertFileAsserts(...$assert);
        }
    }

    public function testTheSharedConfigurationLoadsIt(): void
    {
        self::assertStringContainsString(
            'class: '.SprintfLiteralStringExtension::class."\n        tags: [phpstan.broker.expressionTypeResolverExtension]",
            (string) file_get_contents(DevTools::directory().'/config/phpstan.neon'),
        );
    }

    /**
     * @return list<string>
     */
    #[Override]
    public static function getAdditionalConfigFiles(): array
    {
        return [self::FIXTURES.'sprintf-literal.neon'];
    }
}
