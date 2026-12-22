<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\PhpStan\Rules;

use Override;
use Phil\DevTools\DevTools;
use Phil\DevTools\PhpStan\Rules\RegexEndAnchorRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * @extends RuleTestCase<RegexEndAnchorRule>
 */
#[CoversClass(RegexEndAnchorRule::class)]
final class RegexEndAnchorRuleTest extends RuleTestCase
{
    private const string MESSAGE = 'A pattern anchored by $ without the modifier D accepts a final line feed: add D, or end it with \z.';

    public function testAccepted(): void
    {
        $this->analyse([$this->fixture('accepted')], []);
    }

    public function testRefused(): void
    {
        $this->analyse([$this->fixture('refused')], array_map(
            static fn (int $line): array => [self::MESSAGE, $line],
            [12, 15, 16, 19, 22, ...range(27, 36)],
        ));
    }

    public function testTheSharedConfigurationLoadsTheRuleBehindItsSwitch(): void
    {
        $configuration = (string) file_get_contents(DevTools::directory().'/config/phpstan.neon');

        self::assertStringContainsString(RegexEndAnchorRule::class.":\n        phpstan.rules.rule: %phil.regexEndAnchors%", $configuration);
        self::assertStringContainsString("regexEndAnchors: false\n", $configuration);
        self::assertStringContainsString('- '.RegexEndAnchorRule::class, (string) file_get_contents(DevTools::directory().'/config/phpstan-witnesses.neon'));
    }

    public function testTheIdentifierIsStable(): void
    {
        self::assertSame('phil.regexEndAnchor', RegexEndAnchorRule::IDENTIFIER);
    }

    #[Override]
    protected function getRule(): Rule
    {
        return new RegexEndAnchorRule();
    }

    private function fixture(string $name): string
    {
        return DevTools::directory().'/tests/Fixtures/phpstan/regex-end-anchor-'.$name.'.php';
    }
}
