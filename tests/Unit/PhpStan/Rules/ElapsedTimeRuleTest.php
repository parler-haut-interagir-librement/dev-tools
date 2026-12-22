<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\PhpStan\Rules;

use Override;
use Phil\DevTools\DevTools;
use Phil\DevTools\PhpStan\Rules\ElapsedTimeRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * @extends RuleTestCase<ElapsedTimeRule>
 */
#[CoversClass(ElapsedTimeRule::class)]
final class ElapsedTimeRuleTest extends RuleTestCase
{
    private const string MESSAGE = "%s given hours, minutes or seconds is wrong when the clocks change: add or subtract a new DateInterval('PT…S').";

    private const string TIP = 'add() and sub() count elapsed time in every timezone; a negative number of seconds is subtracted, since PT-5S is refused.';

    public function testAccepted(): void
    {
        $this->analyse([$this->fixture('accepted')], []);
    }

    public function testRefused(): void
    {
        $this->analyse([$this->fixture('refused')], [
            ...array_map(static fn (int $line): array => [\sprintf(self::MESSAGE, 'modify()'), $line, self::TIP], range(16, 30)),
            [\sprintf(self::MESSAGE, 'DateInterval::createFromDateString()'), 31, self::TIP],
        ]);
    }

    public function testTheSharedConfigurationsLoadTheRule(): void
    {
        foreach (['phpstan.neon', 'phpstan-witnesses.neon'] as $file) {
            self::assertStringContainsString('    - '.ElapsedTimeRule::class."\n", (string) file_get_contents(DevTools::directory().'/config/'.$file));
        }
    }

    public function testTheIdentifierIsStable(): void
    {
        self::assertSame('phil.elapsedTime', ElapsedTimeRule::IDENTIFIER);
    }

    #[Override]
    protected function getRule(): Rule
    {
        return new ElapsedTimeRule();
    }

    private function fixture(string $name): string
    {
        return DevTools::directory().'/tests/Fixtures/phpstan/elapsed-time-'.$name.'.php';
    }
}
