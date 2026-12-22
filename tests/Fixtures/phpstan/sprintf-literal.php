<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Fixtures\PhpStan;

use function PHPStan\Testing\assertType;

/**
 * @param literal-string       $literal
 * @param literal-string|int   $mixed
 * @param list<literal-string> $list
 */
function sprintfLiteral(string $literal, string|int $mixed, int $number, string $string, ?float $float, array $list, callable $callable): void
{
    assertType('literal-string&non-falsy-string', sprintf('SELECT %s FROM t', $literal));
    assertType('literal-string&non-falsy-string', SPRINTF('SELECT %d', $number));
    assertType('literal-string&non-falsy-string', sprintf('SELECT %s', $mixed));
    assertType('literal-string&non-falsy-string', sprintf('SELECT %s', sprintf('a%s', $literal)));
    assertType("'SELECT b'", sprintf('SELECT %s', 'b'));

    assertType('non-falsy-string', sprintf('SELECT %s, %s', $literal, $string));
    assertType('non-falsy-string', sprintf('SELECT %f', $float));
    assertType('string', sprintf($string, $literal));
    assertType('string', sprintf('%s', ...$list));
    assertType('mixed', $callable('SELECT %s', $literal));
    assertType('non-falsy-string', vsprintf('SELECT %s', [$literal, $string]));
    assertType('Closure(string, bool|float|int|string|null ...): string', sprintf(...));
}
