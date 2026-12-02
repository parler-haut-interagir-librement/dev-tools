<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Translation;

use Phil\DevTools\Docs\Finding;
use Phil\DevTools\Tests\Unit\Support\TemporaryDirectory;
use Phil\DevTools\Translation\Catalog;
use Phil\DevTools\Translation\CatalogChecker;
use Phil\DevTools\Translation\CatalogReader;
use Phil\DevTools\Translation\IcuArguments;
use Phil\DevTools\Translation\PluralCategories;
use Phil\DevTools\Workspace\Package;
use Phil\DevTools\Workspace\PackageRole;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\PhpFileLoader;

#[CoversClass(CatalogChecker::class)]
#[UsesClass(Catalog::class)]
#[UsesClass(CatalogReader::class)]
#[UsesClass(Finding::class)]
#[UsesClass(IcuArguments::class)]
#[UsesClass(PluralCategories::class)]
final class CatalogCheckerTest extends TestCase
{
    use TemporaryDirectory;

    public function testCleanCatalogsPass(): void
    {
        self::assertSame([8, []], new CatalogChecker()->check(Package::fromDirectory($this->fixture('catalogs/clean'), '', PackageRole::Root)));
    }

    public function testTheBrokenWitnessCatalogsFail(): void
    {
        [$read, $findings] = new CatalogChecker()->check(Package::fromDirectory($this->fixture('catalogs/broken'), '', PackageRole::Root));

        self::assertSame(3, $read);
        self::assertSame([
            '[catalog-unreadable] translations/messages.en.yaml: The file "translations/messages.en.yaml" does not contain valid YAML: Malformed inline YAML string at line 2.',
            '[catalog-unreadable] translations/unreadable.en.php: '.PhpFileLoader::class.'::loadResource(): Return value must be of type array, int returned',
            '[catalog-choice] translations/legacy.en.php: “places” has no form for %count% = 0 in en.',
            '[catalog-icu-outside] translations/legacy.en.php: “icu.here” holds the ICU plural “count”, and the domain is not +intl-icu: the translator prints it as it is.',
            '[catalog-icu] translations/phil_example+intl-icu.en.php: “unbalanced” does not compile: MessageFormatter::__construct(): pattern syntax error (parse error at offset 15, after "{count, plural,", before or at " one {# item} o").',
            '[catalog-plural] translations/phil_example+intl-icu.en.php: “lacks.one”: the plural of “count” lacks one, which en needs.',
            '[catalog-keys] translations/legacy.en.php: The domain “legacy” has no fr catalog.',
            '[catalog-keys] translations/phil_example+intl-icu.en.php: One key of the domain “phil_example” not in fr: “only.en”',
            '[catalog-keys] translations/phil_example+intl-icu.fr.php: One key of the domain “phil_example” not in en: “only.fr”',
        ], array_map(strval(...), $findings));
    }

    public function testThePluralCategoriesOfTheLocale(): void
    {
        $findings = $this->check([
            'p+intl-icu.pl.php' => [
                'files' => '{n, plural, one {# plik} other {# pliku}}',
                'nested' => '{g, select, a {{n, plural, one {x} other {y}}} other {{n, plural, one {x} other {y}}}}',
                'two' => '{n, plural, one {x} other {y}} {m, plural, one {x} few {x} many {x} other {y}}',
                'ordinal' => '{n, selectordinal, other {#.}}',
                'select' => '{g, select, other {x}}',
            ],
        ]);

        self::assertSame([
            '[catalog-plural] translations/p+intl-icu.pl.php: “files”: the plural of “n” lacks few, many, which pl needs.',
            '[catalog-plural] translations/p+intl-icu.pl.php: “nested”: the plural of “n” lacks few, many, which pl needs.',
            '[catalog-plural] translations/p+intl-icu.pl.php: “two”: the plural of “n” lacks few, many, which pl needs.',
        ], $findings);
    }

    public function testEachPluralLackingACategoryIsReportedOnceByName(): void
    {
        self::assertSame([
            '[catalog-plural] translations/m+intl-icu.en.php: “two”: the plural of “a” lacks one, which en needs.',
            '[catalog-plural] translations/m+intl-icu.en.php: “two”: the plural of “b” lacks one, which en needs.',
        ], $this->check(['m+intl-icu.en.php' => ['two' => '{a, plural, other {x}} {b, plural, other {y}} {a, plural, other {z}}'], 'm+intl-icu.fr.php' => ['two' => 'x']]));
    }

    public function testAKeyWithANoBreakSpaceIsASentence(): void
    {
        self::assertSame([], $this->check(['nb.fr.php' => ["Une\u{00A0}phrase." => 'Une phrase.']]));
    }

    public function testAMessageWithAPipeIsFormattedWithEachNumber(): void
    {
        $findings = $this->check([
            'c.en.php' => [
                'standard' => 'One apple|%count% apples',
                'one' => '{1}One',
                'fraction' => '{0}None|{1}One|{2}Two|[3,Inf[Many',
                'large' => '[0,999]Some|{1}One',
                'escaped' => 'Day || night',
                'plain' => 'No pipe',
            ],
            'c.fr.php' => ['standard' => 'Une pomme|%count% pommes', 'one' => '{1}Une', 'fraction' => '{0}Aucune|{1}Une|{2}Deux|[3,Inf[Plusieurs', 'large' => '[0,999]Quelques|{1}Une', 'escaped' => 'Jour || nuit', 'plain' => 'Sans barre'],
        ]);

        self::assertSame([
            '[catalog-choice] translations/c.en.php: “fraction” has no form for %count% = 1.5 in en.',
            '[catalog-choice] translations/c.en.php: “large” has no form for %count% = 1000000 in en.',
            '[catalog-choice] translations/c.fr.php: “fraction” has no form for %count% = 1.5 in fr.',
            '[catalog-choice] translations/c.fr.php: “large” has no form for %count% = 1000000 in fr.',
        ], $findings);
    }

    public function testEachNumberThatFailsIsAFinding(): void
    {
        self::assertSame([
            '[catalog-choice] translations/d.en.php: “some” has no form for %count% = 0 in en.',
            '[catalog-choice] translations/d.en.php: “some” has no form for %count% = 2 in en.',
            '[catalog-choice] translations/d.en.php: “some” has no form for %count% = 1.5 in en.',
            '[catalog-choice] translations/d.en.php: “some” has no form for %count% = 1000000 in en.',
        ], $this->check(['d.en.php' => ['some' => '{1}One|{3}Three'], 'd.fr.php' => ['some' => '[0,Inf[Toutes']]));
    }

    public function testAnIcuSelectOutsideAnIcuCatalog(): void
    {
        self::assertSame(
            ['[catalog-icu-outside] translations/s.en.php: “g” holds the ICU select “gender”, and the domain is not +intl-icu: the translator prints it as it is.'],
            $this->check(['s.en.php' => ['g' => '{gender, select, other {x|y}}', 'name' => 'Hello {name}'], 's.fr.php' => ['g' => 'x', 'name' => 'Bonjour {name}']]),
        );
    }

    public function testTheKeysOfTheEnglishAndFrenchCatalogs(): void
    {
        $findings = $this->check([
            'k.en.php' => ['a' => 'A', 'b' => 'B', 'An English sentence.' => 'An English sentence.'],
            'k+intl-icu.en.php' => ['c' => 'C'],
            'k.fr.php' => ['a' => 'A', 'This value is wrong.' => 'Cette valeur est fausse.', 'd' => 'D', 'e' => 'E'],
            'k.de.php' => ['z' => 'Z'],
            'only+intl-icu.fr.php' => ['x' => 'X', 'Tab	sentence' => 'Phrase'],
            'sentences.fr.php' => ['This value is wrong.' => 'Cette valeur est fausse.'],
            'german.de.php' => ['z' => 'Z'],
            '42.en.php' => ['7' => 'Seven'],
            '42.fr.php' => ['7' => 'Sept'],
        ]);

        self::assertSame([
            '[catalog-keys] translations/k.en.php: 3 keys of the domain “k” not in fr: “c”, “b”, “An English sentence.”',
            '[catalog-keys] translations/k.fr.php: 2 keys of the domain “k” not in en: “d”, “e”',
            '[catalog-keys] translations/only+intl-icu.fr.php: One key of the domain “only” not in en: “x”',
        ], $findings);
    }

    public function testADomainWithoutItsFrenchCatalog(): void
    {
        self::assertSame(
            ['[catalog-keys] translations/n+intl-icu.en.php: The domain “n” has no fr catalog.'],
            $this->check(['n+intl-icu.en.php' => ['a' => 'A']]),
        );
    }

    /**
     * The findings of a package holding these catalogs.
     *
     * @param array<string, array<array-key, string>> $catalogs
     *
     * @return list<string>
     */
    private function check(array $catalogs): array
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', '{"name": "phil/checked"}');

        foreach ($catalogs as $name => $messages) {
            $this->put($root.'/translations/'.$name, '<?php return '.var_export($messages, true).';');
        }

        return array_map(strval(...), new CatalogChecker()->check(Package::fromDirectory($root, '', PackageRole::Root))[1]);
    }
}
