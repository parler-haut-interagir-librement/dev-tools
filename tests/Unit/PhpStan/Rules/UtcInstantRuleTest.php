<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\PhpStan\Rules;

use Override;
use Phil\DevTools\DevTools;
use Phil\DevTools\PhpStan\Rules\UtcInstantRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * @extends RuleTestCase<UtcInstantRule>
 */
#[CoversClass(UtcInstantRule::class)]
final class UtcInstantRuleTest extends RuleTestCase
{
    private const string TIP = 'A wall time kept next to its timezone is no instant: ignore phil.utcInstant on its line, with the reason.';

    public function testAccepted(): void
    {
        $this->analyse([$this->fixture('accepted')], []);
    }

    public function testRefused(): void
    {
        $this->analyse([$this->fixture('refused')], [
            [$this->message('datetime_immutable'), 15, self::TIP],
            [$this->message('datetime_immutable'), 18, self::TIP],
            [$this->message('datetimetz_immutable'), 21, self::TIP],
            [$this->message('datetime_immutable'), 24, self::TIP],
            [$this->message('datetime_immutable'), 28, self::TIP],
            [$this->message('datetime_immutable'), 41, self::TIP],
            [$this->message('datetimetz_immutable'), 42, self::TIP],
            [$this->message('datetime_immutable'), 43, self::TIP],
            [$this->message('datetime_immutable'), 44, self::TIP],
            [$this->message('datetime_immutable'), 45, self::TIP],
            [$this->message('datetime_immutable'), 46, self::TIP],
            [$this->message('datetime_immutable'), 47, self::TIP],
            [$this->message('datetimetz_immutable'), 48, self::TIP],
            [$this->message('datetime_immutable'), 50, self::TIP],
            [$this->message('datetimetz_immutable'), 50, self::TIP],
            [$this->message('datetime_immutable'), 59, self::TIP],
            [$this->message('datetime_immutable'), 67, self::TIP],
            [$this->message('datetimetz_immutable'), 67, self::TIP],
            [$this->message('datetime_immutable'), 69, self::TIP],
            [$this->message('datetimetz_immutable'), 69, self::TIP],
        ]);
    }

    public function testTheSharedConfigurationLoadsTheRuleBehindItsSwitch(): void
    {
        $configuration = (string) file_get_contents(DevTools::directory().'/config/phpstan.neon');

        self::assertStringContainsString(UtcInstantRule::class.":\n        phpstan.rules.rule: %phil.utcInstants%", $configuration);
        self::assertStringContainsString("utcInstants: false\n", $configuration);
        self::assertStringContainsString('- '.UtcInstantRule::class, (string) file_get_contents(DevTools::directory().'/config/phpstan-witnesses.neon'));
    }

    public function testTheIdentifierIsStable(): void
    {
        self::assertSame('phil.utcInstant', UtcInstantRule::IDENTIFIER);
    }

    #[Override]
    protected function getRule(): Rule
    {
        return new UtcInstantRule();
    }

    private function message(string $type): string
    {
        return \sprintf('An instant is stored as "%s": use Types::DATETIME_UTC_IMMUTABLE, which writes and reads it in UTC.', $type);
    }

    private function fixture(string $name): string
    {
        return DevTools::directory().'/tests/Fixtures/phpstan/utc-instant-'.$name.'.php';
    }
}
