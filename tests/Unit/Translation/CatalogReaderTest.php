<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Translation;

use Phil\DevTools\Docs\Finding;
use Phil\DevTools\Tests\Unit\Support\TemporaryDirectory;
use Phil\DevTools\Translation\Catalog;
use Phil\DevTools\Translation\CatalogReader;
use Phil\DevTools\Workspace\Package;
use Phil\DevTools\Workspace\PackageRole;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\PhpFileLoader;

#[CoversClass(CatalogReader::class)]
#[UsesClass(Catalog::class)]
#[UsesClass(Finding::class)]
final class CatalogReaderTest extends TestCase
{
    use TemporaryDirectory;

    public function testTheCatalogsOfAPackage(): void
    {
        [$catalogs, $findings] = new CatalogReader()->read($this->package('catalogs/clean'));
        $read = array_map(static fn (Catalog $catalog): array => [$catalog->file, $catalog->domain, $catalog->locale, $catalog->icu], $catalogs);

        self::assertSame([], $findings);
        self::assertSame([
            ['translations/labels.en.json', 'labels', 'en', false],
            ['translations/labels.fr.json', 'labels', 'fr', false],
            ['translations/messages.en.yaml', 'messages', 'en', false],
            ['translations/messages.fr.yaml', 'messages', 'fr', false],
            ['translations/phil_example+intl-icu.en.php', 'phil_example', 'en', true],
            ['translations/phil_example+intl-icu.fr.php', 'phil_example', 'fr', true],
            ['translations/validators.en.php', 'validators', 'en', false],
            ['translations/validators.fr.php', 'validators', 'fr', false],
        ], $read);
        self::assertSame(['label.save' => 'Save'], $catalogs[0]->messages);
        self::assertSame(['title' => 'Bibliothèque', 'list.empty' => 'Rien ici'], $catalogs[3]->messages);
        self::assertSame(['inbox.unread', 'greeting', 'quoted', 'nested.by.gender'], array_keys($catalogs[4]->messages));
    }

    public function testTheNamesItReads(): void
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', '{"name": "phil/names"}');

        foreach (['a.en_CA.yml', 'b+intl-icu.fr-CA.yaml', 'c.pt_BR.json', 'd.zh_Hant_TW.json', 'e.EN.yaml', 'f.e.yaml', 'g.en.xlf', 'h.en.yaml.dist', 'i+other.en.yaml', 'j..en.yaml'] as $name) {
            $this->put($root.'/translations/'.$name, str_ends_with($name, '.json') ? '{"k": "v"}' : "k: v\n");
        }

        [$catalogs] = new CatalogReader()->read(Package::fromDirectory($root, '', PackageRole::Root));

        self::assertSame(
            [['a', 'en_CA', false], ['b', 'fr-CA', true], ['c', 'pt_BR', false], ['d', 'zh_Hant_TW', false]],
            array_map(static fn (Catalog $catalog): array => [$catalog->domain, $catalog->locale, $catalog->icu], $catalogs),
        );
    }

    public function testAJsonCatalogIsReadAsJson(): void
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', '{"name": "phil/json"}');
        // A surrogate pair of JSON is an emoji for its loader, and not for YAML's.
        $this->put($root.'/translations/emoji.en.json', '{"k": "\\ud83d\\ude00"}');

        [$catalogs, $findings] = new CatalogReader()->read(Package::fromDirectory($root, '', PackageRole::Root));

        self::assertSame([], $findings);
        self::assertSame(['k' => "\u{1F600}"], $catalogs[0]->messages);
    }

    public function testAMessageThatIsNoStringIsReadAsOne(): void
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', '{"name": "phil/numbers"}');
        $this->put($root.'/translations/numbers.en.php', "<?php return ['one' => 1, '2' => 'two', 'yes' => true];");

        [$catalogs] = new CatalogReader()->read(Package::fromDirectory($root, '', PackageRole::Root));

        self::assertSame(['one' => '1', 2 => 'two', 'yes' => '1'], $catalogs[0]->messages);
    }

    public function testACatalogThatDoesNotLoadIsAFinding(): void
    {
        [$catalogs, $findings] = new CatalogReader()->read($this->package('catalogs/broken'));

        self::assertSame(['translations/legacy.en.php', 'translations/phil_example+intl-icu.en.php', 'translations/phil_example+intl-icu.fr.php'], array_map(static fn (Catalog $catalog): string => $catalog->file, $catalogs));
        self::assertSame([
            '[catalog-unreadable] translations/messages.en.yaml: The file "translations/messages.en.yaml" does not contain valid YAML: Malformed inline YAML string at line 2.',
            '[catalog-unreadable] translations/unreadable.en.php: '.PhpFileLoader::class.'::loadResource(): Return value must be of type array, int returned',
        ], array_map(strval(...), $findings));
    }

    public function testAPackageWithoutCatalogs(): void
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', '{"name": "phil/none"}');

        self::assertSame([[], []], new CatalogReader()->read(Package::fromDirectory($root, '', PackageRole::Root)));
    }

    private function package(string $fixture): Package
    {
        return Package::fromDirectory($this->fixture($fixture), '', PackageRole::Root);
    }
}
