<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Translation;

use Phil\DevTools\Translation\PluralCategories;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PluralCategories::class)]
final class PluralCategoriesTest extends TestCase
{
    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function locales(): iterable
    {
        yield 'English' => ['en', ['one', 'other']];
        yield 'French, without the many of a million' => ['fr', ['one', 'other']];
        yield 'Canadian French' => ['fr_CA', ['one', 'other']];
        yield 'Polish, whose other is for fractions only' => ['pl', ['one', 'few', 'many', 'other']];
        yield 'Czech, whose many is for fractions' => ['cs', ['one', 'few', 'other']];
        yield 'Arabic, whose other starts at 100' => ['ar', ['zero', 'one', 'two', 'few', 'many', 'other']];
        yield 'Japanese' => ['ja', ['other']];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('locales')]
    public function testTheCategoriesOfWholeNumbers(string $locale, array $expected): void
    {
        self::assertSame($expected, new PluralCategories()->of($locale));
    }

    public function testTheAnswerIsKeptByTheInstance(): void
    {
        $categories = new PluralCategories();

        self::assertSame($categories->of('pl'), $categories->of('pl'));
        self::assertSame(['one', 'other'], $categories->of('en'));
    }

    public function testTheLastNumberAskedAbout(): void
    {
        // Welsh gives `many` to 6 only and `few` to 3 only: the numbers are asked about one by one, from 0.
        self::assertSame(['zero', 'one', 'two', 'few', 'many', 'other'], new PluralCategories()->of('cy'));
        self::assertSame(1000, PluralCategories::LAST);
    }
}
