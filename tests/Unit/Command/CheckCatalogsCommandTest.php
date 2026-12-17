<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Command;

use Phil\DevTools\Command\CheckCatalogsCommand;
use Phil\DevTools\Docs\Finding;
use Phil\DevTools\Exception\WorkspaceNotFound;
use Phil\DevTools\Translation\Catalog;
use Phil\DevTools\Translation\CatalogChecker;
use Phil\DevTools\Translation\CatalogReader;
use Phil\DevTools\Translation\IcuArguments;
use Phil\DevTools\Translation\PluralCategories;
use Phil\DevTools\Workspace\MemberAutoloader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(CheckCatalogsCommand::class)]
#[UsesClass(Catalog::class)]
#[UsesClass(CatalogChecker::class)]
#[UsesClass(CatalogReader::class)]
#[UsesClass(Finding::class)]
#[UsesClass(IcuArguments::class)]
#[UsesClass(MemberAutoloader::class)]
#[UsesClass(PluralCategories::class)]
final class CheckCatalogsCommandTest extends CommandTestCase
{
    public function testCleanCatalogsPass(): void
    {
        $tester = $this->tester($this->fixture('catalogs/clean'), 'check-catalogs');

        self::assertSame(0, $tester->execute([]));
        self::assertSame("8 catalogs checked: 0 findings.\n", $tester->getDisplay());
    }

    public function testTheBrokenWitnessCatalogsFail(): void
    {
        $tester = $this->tester($this->fixture('catalogs/broken'), 'check-catalogs');

        self::assertSame(1, $tester->execute([]));
        self::assertStringStartsWith("== phil/catalogs-broken\n[catalog-unreadable] translations/messages.en.yaml: ", $tester->getDisplay());
        self::assertStringContainsString("\n[catalog-choice] translations/legacy.en.php: “places” has no form for %count% = 0 in en.\n", $tester->getDisplay());
        self::assertStringEndsWith("\n3 catalogs checked: 9 findings.\n", $tester->getDisplay());
    }

    public function testTheMembersOfAMonorepoByTheirDirectory(): void
    {
        $root = $this->monorepo();
        $this->put($root.'/packages/alpha/translations/a.en.php', "<?php return ['k' => 'K'];");
        $this->put($root.'/packages/beta/translations/b.en.php', "<?php return ['k' => 'K'];");
        $this->put($root.'/packages/beta/translations/b.fr.php', "<?php return ['k' => 'K'];");
        $tester = $this->tester($root, 'check-catalogs');

        self::assertSame(1, $tester->execute([]));
        self::assertSame(<<<'TEXT'
            == packages/alpha
            [catalog-keys] translations/a.en.php: The domain “a” has no fr catalog.
            3 catalogs checked: 1 finding.

            TEXT, $tester->getDisplay());

        self::assertSame(0, $tester->execute(['packages' => ['phil/beta']]));
        self::assertSame("2 catalogs checked: 0 findings.\n", $tester->getDisplay());
    }

    public function testOneCatalog(): void
    {
        $root = $this->monorepo();
        $this->put($root.'/packages/alpha/translations/a.fr.php', "<?php return ['An English sentence.' => 'Une phrase française.'];");
        $tester = $this->tester($root, 'check-catalogs');

        self::assertSame(0, $tester->execute([]));
        self::assertSame("1 catalog checked: 0 findings.\n", $tester->getDisplay());
    }

    public function testACatalogReadsTheConstantsOfAnotherMember(): void
    {
        $root = $this->monorepo();
        $this->put($root.'/packages/alpha/src/Labels.php', "<?php\n\nnamespace Phil\\CatalogAlpha;\n\nfinal class Labels\n{\n    public const string SAVE = 'label.save';\n}\n");
        $this->put($root.'/packages/beta/translations/b.en.php', "<?php return [\\Phil\\CatalogAlpha\\Labels::SAVE => 'Save'];");
        $this->put($root.'/packages/beta/translations/b.fr.php', "<?php return [\\Phil\\CatalogAlpha\\Labels::SAVE => 'Enregistrer'];");
        $tester = $this->tester($root, 'check-catalogs');
        $before = \count(spl_autoload_functions());

        self::assertSame(0, $tester->execute([]), $tester->getDisplay());
        self::assertSame("2 catalogs checked: 0 findings.\n", $tester->getDisplay());
        self::assertCount($before, spl_autoload_functions());
    }

    public function testTheMemberAutoloaderIsGoneWhenAPackageIsUnknown(): void
    {
        $tester = $this->tester($this->monorepo(), 'check-catalogs');
        $before = \count(spl_autoload_functions());

        try {
            $tester->execute(['packages' => ['phil/unknown']]);
            self::fail('An unknown package is refused.');
        } catch (WorkspaceNotFound) {
            self::assertCount($before, spl_autoload_functions());
        }
    }

    /**
     * A monorepo of two members, `phil/alpha` and `phil/beta`, without catalogs.
     */
    private function monorepo(): string
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', '{"name": "phil/catalogs-monorepo", "type": "project"}');
        $this->put($root.'/phil-dev.php', "<?php return ['packages' => ['packages/*']];");

        foreach (['alpha', 'beta'] as $name) {
            $this->put($root.'/packages/'.$name.'/composer.json', json_encode(['name' => 'phil/'.$name, 'autoload' => ['psr-4' => ['Phil\\Catalog'.ucfirst($name).'\\' => 'src/']]], \JSON_THROW_ON_ERROR));
        }

        return $root;
    }

    public function testTheFindingsAsJson(): void
    {
        $root = $this->monorepo();
        $this->put($root.'/packages/alpha/translations/a.en.php', "<?php return ['k' => 'K'];");
        $tester = $this->tester($root, 'check-catalogs');

        self::assertSame(1, $tester->execute(['--format' => 'json']));
        $document = self::document($tester->getDisplay());
        self::assertSame([['package' => 'phil/alpha', 'file' => 'translations/a.en.php', 'line' => null, 'rule' => 'catalog-keys', 'severity' => 'error', 'message' => 'The domain “a” has no fr catalog.']], $document['findings']);
        self::assertSame(['findings' => 1, 'errors' => 1, 'warnings' => 0, 'notices' => 0, 'catalogs' => 1], $document['summary']);
    }

    public function testCleanCatalogsAsJson(): void
    {
        $tester = $this->tester($this->fixture('catalogs/clean'), 'check-catalogs');

        self::assertSame(0, $tester->execute(['--format' => 'json']));
        $document = self::document($tester->getDisplay());
        self::assertSame(0, $document['exit_code']);
        self::assertSame(8, $document['summary']['catalogs']);
    }
}
