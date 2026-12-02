<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Translation;

use Phil\DevTools\Translation\IcuArguments;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(IcuArguments::class)]
final class IcuArgumentsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, list<array{string, string, list<string>}>}>
     */
    public static function messages(): iterable
    {
        yield 'text alone' => ['Hello', []];
        yield 'an empty message' => ['', []];
        yield 'a simple argument' => ['Hello {name}', []];
        yield 'a typed argument' => ['{price, number}', []];
        yield 'a styled argument' => ['{price, number, ::currency/EUR} and {when, date, short}', []];
        yield 'a style with braces' => ['{n, number, {a}{b}} {kind, select, other {x}}', [['kind', 'select', ['other']]]];
        yield 'a plural' => ['{count, plural, =0 {none} one {# item} other {# items}}', [['count', 'plural', ['=0', 'one', 'other']]]];
        yield 'spaces around the name and type' => ['{ count ,  PLURAL , one{a}other{b}}', [['count', 'plural', ['one', 'other']]]];
        yield 'an offset glued' => ['{n, plural, offset:1 one {a} other {b}}', [['n', 'plural', ['one', 'other']]]];
        yield 'an offset apart' => ['{n, plural, offset: 2 one {a} other {b}}', [['n', 'plural', ['one', 'other']]]];
        yield 'an ordinal' => ['{n, selectordinal, one {#st} two {#nd} few {#rd} other {#th}}', [['n', 'selectordinal', ['one', 'two', 'few', 'other']]]];
        yield 'nested' => [
            '{gender, select, female {{n, plural, one {her} other {hers}}} other {{n, plural, other {theirs}}}}',
            [['gender', 'select', ['female', 'other']], ['n', 'plural', ['one', 'other']], ['n', 'plural', ['other']]],
        ];
        yield 'a doubled apostrophe' => ["It''s {n, plural, one {a} other {b}}", [['n', 'plural', ['one', 'other']]]];
        yield 'a quoted brace' => ["'{' {n, plural, one {a} other {b}} '}'", [['n', 'plural', ['one', 'other']]]];
        yield 'a quoted closing brace' => ["'}' {n, plural, other {b}}", [['n', 'plural', ['other']]]];
        yield 'a quoted pipe' => ["'|{x}' {n, plural, other {b}}", [['n', 'plural', ['other']]]];
        yield 'a quote with a doubled apostrophe inside' => ["'{it''s}' {n, plural, other {b}}", [['n', 'plural', ['other']]]];
        yield 'a quoted hash in a plural' => ["{n, plural, other {'#{' #}}", [['n', 'plural', ['other']]]];
        yield 'a hash outside a plural quotes nothing' => ["'#{n, plural, other {b}}", [['n', 'plural', ['other']]]];
        yield 'an apostrophe that quotes nothing' => ["l'a {n, plural, other {b}}", [['n', 'plural', ['other']]]];
        yield 'a quote never closed' => ["'{ {n, plural, other {b}}", []];
        yield 'an apostrophe at the end' => ["end'", []];
        yield 'a doubled apostrophe before an argument' => ["''{n, plural, other {b}}", [['n', 'plural', ['other']]]];
        yield 'a hash quotes nothing in a style' => ["{n, number, '#} {k, select, other {x}}", [['k', 'select', ['other']]]];
        yield 'a quoted brace in a style' => ["{n, number, '}'} {k, select, other {x}}", [['k', 'select', ['other']]]];
        yield 'selectors on lines' => ["{n, plural,\n\tone {a}\r\n  other {b}\n}", [['n', 'plural', ['one', 'other']]]];
    }

    /**
     * @param list<array{string, string, list<string>}> $expected
     */
    #[DataProvider('messages')]
    public function testTheArgumentsOfAMessage(string $message, array $expected): void
    {
        self::assertSame($expected, IcuArguments::read($message));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refused(): iterable
    {
        yield 'a lone closing brace' => ['a } b'];
        yield 'an argument never closed' => ['{name'];
        yield 'a type never closed' => ['{n, plural'];
        yield 'a style never closed' => ['{n, number, ::currency'];
        yield 'selectors never closed' => ['{n, plural, one {a}'];
        yield 'a sub-message never closed' => ['{n, plural, one {a'];
        yield 'a selector without its sub-message' => ['{n, plural, one}'];
        yield 'a selector followed by text' => ['{n, plural, one a}'];
        yield 'a sub-message without its selector' => ['{n, plural, {a}}'];
        yield 'an offset never closed' => ['{n, plural, offset:'];
        yield 'an offset without selectors after it' => ['{n, plural, offset: {a}}'];
        yield 'a closing brace after the end' => ['{n, plural, other {a}}}'];
        yield 'a selector without its sub-message, inside another' => ['{n, plural, one {{b, select, x}}'];
        yield 'a sub-message cut after its brace' => ['{n, select, other {a}'];
    }

    #[DataProvider('refused')]
    public function testAMessageWhoseBracesDoNotBalanceIsRefused(string $message): void
    {
        self::assertNull(IcuArguments::read($message));
    }

    public function testTheDepthIsBounded(): void
    {
        $nested = static fn (int $depth): string => str_repeat('{a, select, other {', $depth).'x'.str_repeat('}}', $depth);

        self::assertCount(IcuArguments::MAX_DEPTH, IcuArguments::read($nested(IcuArguments::MAX_DEPTH)) ?? []);
        self::assertNull(IcuArguments::read($nested(IcuArguments::MAX_DEPTH + 1)));
        self::assertNull(IcuArguments::read(str_repeat('{', 100_000)));
    }

    public function testASimpleArgumentDeepDownCountsToo(): void
    {
        $message = str_repeat('{a, select, other {', IcuArguments::MAX_DEPTH - 1).'{b}'.str_repeat('}}', IcuArguments::MAX_DEPTH - 1);

        self::assertCount(IcuArguments::MAX_DEPTH - 1, IcuArguments::read($message) ?? []);
        self::assertNull(IcuArguments::read(str_repeat('{a, select, other {', IcuArguments::MAX_DEPTH).'{b}'.str_repeat('}}', IcuArguments::MAX_DEPTH)));
    }
}
