<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Workspace;

use Phil\DevTools\Workspace\BranchAlias;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(BranchAlias::class)]
final class BranchAliasTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function noAliases(): iterable
    {
        yield 'a branch' => ['dev-main'];
        yield 'a release' => ['0.9.0'];
        yield 'a major only' => ['1.x-dev'];
        yield 'text around it' => [' 0.9.x-dev'];
        yield 'text after it' => ['0.9.x-dev '];
        yield 'a final line feed' => ["0.9.x-dev\n"];
        yield 'empty' => [''];
    }

    #[DataProvider('noAliases')]
    public function testOnlyAMinorBranchAliasIsRead(string $alias): void
    {
        self::assertNull(BranchAlias::parse($alias));
    }

    public function testTheAliasIsKept(): void
    {
        self::assertSame('0.9.x-dev', BranchAlias::parse('0.9.x-dev')?->alias);
    }

    /**
     * @return iterable<string, array{string, string, bool|null}>
     */
    public static function constraints(): iterable
    {
        yield 'a caret on the minor' => ['0.9.x-dev', '^0.9@dev', true];
        yield 'a caret on the minor before' => ['0.9.x-dev', '^0.8@dev', false];
        yield 'a caret on the minor after' => ['0.9.x-dev', '^0.10@dev', false];
        yield 'a caret on a patch' => ['0.9.x-dev', '^0.9.3', true];
        yield 'a caret with a pre-release' => ['0.9.x-dev', '^0.9.0-alpha', true];
        yield 'a caret on a major' => ['1.4.x-dev', '^1.2', true];
        yield 'a caret on the major before' => ['2.0.x-dev', '^1.2', false];
        yield 'a caret above the minor' => ['1.1.x-dev', '^1.2', false];
        yield 'a caret on the major alone' => ['0.9.x-dev', '^0', true];
        yield 'a caret on zeros' => ['0.1.x-dev', '^0.0', false];
        yield 'a caret on a zero minor' => ['0.0.x-dev', '^0.0.3', false];
        yield 'a tilde on the minor' => ['1.7.x-dev', '~1.2', true];
        yield 'a tilde on the major before' => ['2.0.x-dev', '~1.2', false];
        yield 'a tilde on the major' => ['1.7.x-dev', '~1', true];
        yield 'a tilde past the major' => ['2.0.x-dev', '~1', false];
        yield 'a tilde on a patch' => ['1.2.x-dev', '~1.2.3', true];
        yield 'a tilde on a patch, the minor after' => ['1.3.x-dev', '~1.2.3', false];
        yield 'a wildcard' => ['0.9.x-dev', '0.9.*', true];
        yield 'a wildcard on another minor' => ['0.10.x-dev', '0.9.*', false];
        yield 'a wildcard on the major' => ['1.4.x-dev', '1.*', true];
        yield 'a wildcard on the major after' => ['2.0.x-dev', '1.*', false];
        yield 'anything' => ['0.9.x-dev', '*', true];
        yield 'anything at dev' => ['0.9.x-dev', '*@dev', true];
        yield 'a floor' => ['0.9.x-dev', '>=0.8.0-alpha', true];
        yield 'a floor with a space' => ['0.9.x-dev', '>= 0.10', false];
        yield 'a floor and a ceiling' => ['0.9.x-dev', '>=0.5.0-alpha <1.0', true];
        yield 'a floor and a ceiling, by a comma' => ['0.9.x-dev', '>=0.5,<0.9', false];
        yield 'above' => ['0.9.x-dev', '>0.9', true];
        yield 'below or at' => ['0.9.x-dev', '<=0.9.5', false];
        yield 'not' => ['0.9.x-dev', '!=0.9.1', true];
        yield 'an exact release' => ['0.9.x-dev', '0.9.3', false];
        yield 'an exact release by an equal sign' => ['0.9.x-dev', '=0.9.3', false];
        yield 'an exact release with a v' => ['0.9.x-dev', '==v0.9', false];
        yield 'either minor' => ['0.2.x-dev', '^0.1@dev || ^0.2@dev', true];
        yield 'either minor, by one bar' => ['0.2.x-dev', '^0.1|^0.2', true];
        yield 'neither minor' => ['0.3.x-dev', '^0.1@dev || ^0.2@dev', false];
        yield 'a branch' => ['0.9.x-dev', 'dev-main', null];
        yield 'a hyphen range' => ['0.9.x-dev', '0.5 - 1.0', null];
        yield 'a branch or the minor before' => ['0.9.x-dev', 'dev-main || ^0.8', null];
        yield 'the minor before or a branch' => ['0.9.x-dev', '^0.8 || dev-main', null];
        yield 'a branch or the minor' => ['0.9.x-dev', 'dev-main || ^0.9', true];
        yield 'the minor and a branch' => ['0.9.x-dev', '^0.9 dev-main', null];
        yield 'a branch and the minor before' => ['0.9.x-dev', 'dev-main ^0.8', null];
        yield 'the minor before and a floor' => ['0.9.x-dev', '^0.8 >=0.1', false];
        yield 'empty' => ['0.9.x-dev', '', null];
        yield 'a caret with text after it' => ['0.9.x-dev', '^0.9x', null];
        yield 'a caret on four parts' => ['0.9.x-dev', '^0.9.3.4', null];
        yield 'a wildcard with text after it' => ['0.9.x-dev', '0.9.*x', null];
        yield 'a wildcard with text before it' => ['0.9.x-dev', 'v0.9.*', null];
        yield 'a wildcard on a patch' => ['0.9.x-dev', '0.9.3.*', null];
        yield 'a comparison with text before it' => ['0.9.x-dev', 'x>=0.1', null];
        yield 'a comparison with text after it' => ['0.9.x-dev', '>=0.1x', null];
        yield 'the alias itself, as Composer normalizes it' => ['0.9.x-dev', '>=0.9.9999999.9999999-dev', true];
        yield 'past the alias' => ['0.9.x-dev', '>=0.9.9999999.9999999', false];
        yield 'spaces around' => ['0.9.x-dev', ' ^0.9 ', true];
    }

    #[DataProvider('constraints')]
    public function testAConstraintAcceptsTheAliasAsComposerWould(string $alias, string $constraint, ?bool $expected): void
    {
        $branch = BranchAlias::parse($alias);

        self::assertNotNull($branch);
        self::assertSame($expected, $branch->satisfies($constraint));
    }
}
