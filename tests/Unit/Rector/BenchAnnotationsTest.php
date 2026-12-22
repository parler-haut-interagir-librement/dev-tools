<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Rector;

use Phil\DevTools\Rector\BenchAnnotations;
use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(BenchAnnotations::class)]
final class BenchAnnotationsTest extends TestCase
{
    #[TestWith(['@Revs(1000)', 'Revs(1000)'])]
    #[TestWith(['@Iterations( 5 )', 'Iterations(5)'])]
    #[TestWith(['@Warmup(0)', 'Warmup(0)'])]
    #[TestWith(['@ParamProviders("sizes")', "ParamProviders('sizes')"])]
    #[TestWith(['@ParamProviders({"sizes", "caches"})', "ParamProviders('sizes', 'caches')"])]
    #[TestWith(["@ParamProviders({\n *     \"sizes\",\n *     \"caches\",\n * })", "ParamProviders('sizes', 'caches')"])]
    #[TestWith(["@Revs(\n * 7\n * )", 'Revs(7)'])]
    #[TestWith(['@BeforeMethods("setUp")', "BeforeMethods('setUp')"])]
    #[TestWith(['@AfterMethods({"tearDown"})', "AfterMethods('tearDown')"])]
    #[TestWith(['@Groups({"ddd"})', "Groups('ddd')"])]
    #[TestWith(['@Bench\Revs(30)', 'Revs(30)'])]
    #[TestWith(['@\PhpBench\Attributes\Revs(30)', 'Revs(30)'])]
    public function testAnAnnotationBecomesAnAttributeAndLeavesNoDocblock(string $annotation, string $attribute): void
    {
        $class = "#[\\Phil\\Bench\\Attribute\\{$attribute}]\nfinal class PageBench\n{\n}";

        self::assertSame($class, $this->convert("/**\n * {$annotation}\n */\nfinal class PageBench {}"));
        self::assertSame($class, $this->convert("/** {$annotation} */\nfinal class PageBench {}"));
    }

    #[TestWith(['@Revs({1, 8, 64})'])]
    #[TestWith(['@Iterations(-1)'])]
    #[TestWith(['@Revs(REVS)'])]
    #[TestWith(['@Groups()'])]
    #[TestWith(['@Groups("a" "b")'])]
    #[TestWith(['@Groups(NAME, "b")'])]
    #[TestWith(['@Groups("b", NAME)'])]
    #[TestWith(['@BeforeMethods(self::SETUP)'])]
    #[TestWith(['@OutputTimeUnit("milliseconds")'])]
    #[TestWith(['@Reversed(3)'])]
    #[TestWith(['See @Revs(3) in the text.'])]
    #[TestWith(['@Revs(3) in a sentence.'])]
    public function testWhatHasNoEqualStays(string $line): void
    {
        self::assertNull($this->convert("/**\n * {$line}\n */\nfinal class PageBench {}"));
    }

    public function testTheMethodsAreReadAfterAClassThatHasNothing(): void
    {
        self::assertSame(
            "class PageBench\n{\n    #[\\Phil\\Bench\\Attribute\\Revs(1)]\n    function benchA()\n    {\n    }\n    function benchB()\n    {\n    }\n}",
            $this->convert("class PageBench {\n    /**\n     * @Revs(1)\n     */\n    function benchA() {}\n    function benchB() {}\n}"),
        );
    }

    public function testTheRestOfTheDocblockStaysWithoutTheBlankLinesOfTheAnnotations(): void
    {
        self::assertSame(
            "/**\n * The page.\n *\n * @see Page\n */\n#[\\Phil\\Bench\\Attribute\\Revs(1)]\n#[\\Phil\\Bench\\Attribute\\Warmup(2)]\n#[\\Phil\\Bench\\Attribute\\Groups('a')]\nclass PageBench\n{\n}",
            $this->convert("/**\n * @Revs(1)\n *\n *\n * The page.\n *\n * @Warmup(2)\n *\n * @see Page\n *\n *\n * @Groups(\"a\")\n */\nclass PageBench {}"),
        );
    }

    #[TestWith(["/** @Revs(1)\n * The page.\n */"])]
    #[TestWith(["/**\n * The page.\n * @Revs(1) */"])]
    public function testTheLinesThatOpenAndCloseTheDocblockKeepTheirDelimiters(string $doc): void
    {
        self::assertSame("/**\n * The page.\n */\n#[\\Phil\\Bench\\Attribute\\Revs(1)]\nclass PageBench\n{\n}", $this->convert($doc."\nclass PageBench {}"));
    }

    public function testTheOtherCommentsStay(): void
    {
        self::assertSame(
            "// Measured apart.\n// On a quiet machine.\n#[\\Phil\\Bench\\Attribute\\Revs(1)]\nclass PageBench\n{\n}",
            $this->convert("// Measured apart.\n/** @Revs(1) */\n// On a quiet machine.\nclass PageBench {}"),
        );
        self::assertSame(
            "// Measured apart.\n/**\n * The page.\n */\n#[\\Phil\\Bench\\Attribute\\Revs(1)]\nclass PageBench\n{\n}",
            $this->convert("// Measured apart.\n/**\n * The page.\n *\n * @Revs(1)\n */\nclass PageBench {}"),
        );
    }

    #[TestWith(['Revs(50)'])]
    #[TestWith(['\Phil\Bench\Attribute\Revs(50)'])]
    #[TestWith(['Other, Revs(50)'])]
    public function testAnAttributeAlreadyThereWins(string $attributes): void
    {
        self::assertSame("#[{$attributes}]\nclass PageBench\n{\n}", $this->convert("/** @Revs(1000) */\n#[{$attributes}]\nclass PageBench {}"));
    }

    public function testAnotherAttributeDoesNotReplaceOne(): void
    {
        self::assertSame("#[Other]\n#[\\Phil\\Bench\\Attribute\\Revs(1000)]\nclass PageBench\n{\n}", $this->convert("/** @Revs(1000) */\n#[Other]\nclass PageBench {}"));
    }

    #[TestWith(['class Page'])]
    #[TestWith(['class BenchPage'])]
    #[TestWith(['new class'])]
    public function testOnlyABenchmarkIsRead(string $class): void
    {
        $body = " {\n    /** @Groups({\"read\"}) */\n    function name() {}\n}";

        self::assertNull($this->convert(str_starts_with($class, 'new') ? $class.$body.';' : $class.$body));
    }

    /**
     * The class as printed after the conversion, null when nothing changed.
     */
    private function convert(string $code): ?string
    {
        $class = new NodeFinder()->findFirstInstanceOf(new ParserFactory()->createForHostVersion()->parse("<?php\n".$code) ?? [], Class_::class);
        self::assertInstanceOf(Class_::class, $class);

        $changed = BenchAnnotations::convert($class);
        self::assertTrue(array_is_list($class->getComments()));

        return $changed ? new Standard()->prettyPrint([$class]) : null;
    }
}
