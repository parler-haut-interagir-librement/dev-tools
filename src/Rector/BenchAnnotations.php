<?php

declare(strict_types=1);

namespace Phil\DevTools\Rector;

use PhpParser\Comment;
use PhpParser\Comment\Doc;
use PhpParser\Node\Arg;
use PhpParser\Node\Attribute;
use PhpParser\Node\AttributeGroup;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;

/**
 * Writes the annotations of PHPBench of a benchmark as attributes of phil/bench.
 *
 * An annotation phil/bench has no equal for, such as a list of revolutions or `@OutputTimeUnit`, stays as it is, for a
 * person to decide.
 */
final class BenchAnnotations
{
    /**
     * The attributes by their names, never loaded: a project without phil/bench runs the rule too.
     */
    private const string ATTRIBUTES = 'Phil\Bench\Attribute\\';

    private const array NUMBERS = ['Revs', 'Iterations', 'Warmup'];

    private const string ANNOTATION = '/^[ \t]*(?<start>\/\*)?\*[ \t]*@(?:[\w\\\\]+\\\\)?(?<name>Revs|Iterations|Warmup|ParamProviders|BeforeMethods|AfterMethods|Groups)[ \t]*\((?<value>[^()]*)\)[ \t]*(?:(?<end>\*\/)|\n)/m';

    private const string NAMES = '/^\{?\s*"[^"]+"(?:\s*,\s*"[^"]+")*\s*,?\s*\}?$/D';

    /**
     * Whether the class changed.
     */
    public static function convert(Class_ $class): bool
    {
        if (!str_ends_with((string) $class->name, 'Bench')) {
            return false;
        }

        $changed = false;

        foreach ([$class, ...$class->getMethods()] as $documented) {
            $changed = self::convertDoc($documented) || $changed;
        }

        return $changed;
    }

    private static function convertDoc(Class_|ClassMethod $documented): bool
    {
        $doc = $documented->getDocComment()?->getText() ?? '';
        $kept = (string) preg_replace_callback(self::ANNOTATION, static function (array $match) use ($documented): string {
            $arguments = self::arguments($match['name'], $match['value']);

            if ([] === $arguments) {
                return $match[0];
            }

            if (!self::has($documented, $match['name'])) {
                $documented->attrGroups[] = new AttributeGroup([new Attribute(new FullyQualified(self::ATTRIBUTES.$match['name']), $arguments)]);
            }

            // A line that opens or closes the docblock keeps its delimiter; one that does both held nothing else.
            return match (true) {
                '' !== $match['start'] => "/**\n",
                isset($match['end']) => ' */',
                default => '',
            };
        }, $doc);

        if ($kept === $doc) {
            return false;
        }

        self::replaceDoc($documented, $kept);

        return true;
    }

    /**
     * An attribute already there wins, by its full name or by the one an import gives it.
     */
    private static function has(Class_|ClassMethod $documented, string $name): bool
    {
        return array_any(
            $documented->attrGroups,
            static fn (AttributeGroup $group): bool => array_any($group->attrs, static fn (Attribute $present): bool => \in_array($present->name->toString(), [$name, self::ATTRIBUTES.$name], true)),
        );
    }

    /**
     * None when the value is not one the attribute takes.
     *
     * @return list<Arg>
     */
    private static function arguments(string $name, string $value): array
    {
        // A list over several lines carries the asterisks of the docblock.
        $value = trim((string) preg_replace('/\R[ \t]*\*/', '', $value));

        if (\in_array($name, self::NUMBERS, true)) {
            return ctype_digit($value) ? [new Arg(new Int_((int) $value))] : [];
        }

        if (1 !== preg_match(self::NAMES, $value)) {
            return [];
        }

        preg_match_all('/"([^"]+)"/', $value, $names);

        return array_map(static fn (string $method): Arg => new Arg(new String_($method)), $names[1]);
    }

    /**
     * Without the blank lines the annotations leave behind, and without the docblock when nothing else was in it.
     */
    private static function replaceDoc(Class_|ClassMethod $documented, string $doc): void
    {
        $doc = (string) preg_replace(
            ['/(?<=^\/\*\*\n)(?:[ \t]*\*[ \t]*\n)+/', '/(?:^[ \t]*\*[ \t]*\n)+(?=[ \t]*\*\/$)/m', '/(^[ \t]*\*[ \t]*\n)(?:[ \t]*\*[ \t]*\n)+/m'],
            ['', '', '$1'],
            $doc,
        );
        $comments = array_filter($documented->getComments(), static fn (Comment $comment): bool => !$comment instanceof Doc);

        if ('' !== trim($doc, "/* \t\n")) {
            $comments[] = new Doc($doc);
        }

        // PHP-Parser reads the comments by their positions.
        $documented->setAttribute('comments', array_values($comments));
    }
}
