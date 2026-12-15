<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Config;

use Phil\DevTools\Config\DeptracConfig;
use Phil\DevTools\Config\Exclusions;
use Phil\DevTools\Config\Integrations;
use Phil\DevTools\Config\Layer;
use Phil\DevTools\Config\LayerKind;
use Phil\DevTools\Config\NamespaceExpression;
use Phil\DevTools\Config\YamlWriter;
use Phil\DevTools\Exception\InvalidManifest;
use Phil\DevTools\Tests\Unit\Support\TemporaryDirectory;
use Phil\DevTools\Workspace\Workspace;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Randomizer;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Component\Yaml\Yaml;

/**
 * @phpstan-type Collector array{type: string, value: string}|array{type: 'bool', must: list<array{type: string, value: string}>, must_not: list<array{type: string, value: string}>}
 */
#[CoversClass(DeptracConfig::class)]
#[CoversClass(Exclusions::class)]
#[CoversClass(Integrations::class)]
#[CoversClass(Layer::class)]
#[CoversClass(LayerKind::class)]
#[CoversClass(NamespaceExpression::class)]
#[CoversClass(YamlWriter::class)]
final class DeptracConfigTest extends TestCase
{
    use TemporaryDirectory;

    public function testTheLayersOfEveryKnownPackage(): void
    {
        $root = $this->fixture('monorepo');
        $config = new DeptracConfig(Workspace::load($root))->build()['deptrac'];

        self::assertSame([$root.'/src', $root.'/packages/slug/src', $root.'/packages/slug-bundle/src', $root.'/packages/tilttek-dice/src'], $config['paths']);

        $forbidden = ['type' => 'bool', 'must' => [['type' => 'classLike', 'value' => '^(?!Random\\\\)[^\\\\]+\\\\.+']], 'must_not' => [['type' => 'classLike', 'value' => '^(?:Example\\\\.*|Phil\\\\Slug\\\\.*|Phil\\\\SlugBundle\\\\Domain\\\\.*|Phil\\\\SlugBundle\\\\Application\\\\.*|Phil\\\\SlugBundle\\\\Infrastructure\\\\.*'
            .'|Phil\\\\SlugBundle\\\\[^\\\\]+$|Tilttek\\\\Dice\\\\.*|Phil\\\\Resource\\\\.*'
            .'|Symfony\\\\Component\\\\.*|Symfony\\\\Contracts\\\\.*|Symfony\\\\Polyfill\\\\.*|Psr\\\\.*'
            .'|Egulias\\\\EmailValidator\\\\.*|[a-z]+)']]];

        self::assertSame([
            ['name' => 'ExampleApp', 'collectors' => [['type' => 'classLike', 'value' => '^Example\\\\.*']]],
            ['name' => 'PhilSlug', 'collectors' => [['type' => 'classLike', 'value' => '^Phil\\\\Slug\\\\.*']]],
            ['name' => 'PhilSlugBundleDomain', 'collectors' => [['type' => 'classLike', 'value' => '^Phil\\\\SlugBundle\\\\Domain\\\\.*']]],
            ['name' => 'PhilSlugBundleApplication', 'collectors' => [['type' => 'classLike', 'value' => '^Phil\\\\SlugBundle\\\\Application\\\\.*']]],
            ['name' => 'PhilSlugBundleInfrastructure', 'collectors' => [['type' => 'classLike', 'value' => '^Phil\\\\SlugBundle\\\\Infrastructure\\\\.*']]],
            ['name' => 'PhilSlugBundle', 'collectors' => [['type' => 'classLike', 'value' => '^Phil\\\\SlugBundle\\\\[^\\\\]+$']]],
            ['name' => 'TilttekDice', 'collectors' => [['type' => 'classLike', 'value' => '^Tilttek\\\\Dice\\\\.*']]],
            ['name' => 'PhilResource', 'collectors' => [['type' => 'classLike', 'value' => '^Phil\\\\Resource\\\\.*']]],
            ['name' => 'DefaultAllowed', 'collectors' => [
                ['type' => 'classLike', 'value' => '^Symfony\\\\Component\\\\.*'],
                ['type' => 'classLike', 'value' => '^Symfony\\\\Contracts\\\\.*'],
                ['type' => 'classLike', 'value' => '^Symfony\\\\Polyfill\\\\.*'],
                ['type' => 'classLike', 'value' => '^Psr\\\\.*'],
            ]],
            ['name' => 'AllowedEguliasEmailValidator', 'collectors' => [['type' => 'classLike', 'value' => '^Egulias\\\\EmailValidator\\\\.*']]],
            ['name' => 'Allowed2', 'collectors' => [['type' => 'classLike', 'value' => '[a-z]+']]],
            ['name' => 'Forbidden', 'collectors' => [$forbidden]],
        ], $config['layers']);

        foreach ([FrameworkBundle::class => 1, Yaml::class => 0, 'Phil\\SlugBundle\\PhilSlugBundle' => 0, 'Phil\\SlugBundle\\Twig\\Extension' => 1, Randomizer::class => 0, 'DateTimeImmutable' => 0] as $class => $matches) {
            self::assertSame(1 === $matches, self::collects($forbidden, $class), $class);
        }
    }

    public function testTheExclusionsOfForbiddenAreAlternationsOfBoundedLength(): void
    {
        $max = Exclusions::MAX_LENGTH;
        $half = str_repeat('a', intdiv($max, 2));
        $rest = str_repeat('b', $max - \strlen($half) - 1);

        self::assertSame([], Exclusions::of([]));
        self::assertSame(['^(?:'.$half.'|'.$rest.')'], Exclusions::of(['^'.$half, $rest, '^'.$rest]));
        self::assertSame(['^(?:'.$half.')', '^(?:'.$rest.'b|c)'], Exclusions::of([$half, $rest.'b', 'c']));
        self::assertSame(['^(?:c)', '^(?:'.$half.$half.'d)'], Exclusions::of(['c', $half.$half.'d']));

        $thirds = [str_repeat('a', 2_000), str_repeat('b', 2_000), str_repeat('c', $max - 4_002)];
        self::assertSame(['^(?:'.implode('|', $thirds).')'], Exclusions::of($thirds), 'Each separator counts one character.');
    }

    /**
     * In phil, the single expression of negative lookaheads used before reached 38,500 characters with a thousand
     * layers, and PCRE refused it. Five thousand layers still give expressions that compile.
     */
    public function testForbiddenStillCompilesWithThousandsOfLayers(): void
    {
        $regexes = array_map(static fn (int $i): string => \sprintf('^Phil\\\\Package%dBundle\\\\Infrastructure\\\\.*', $i), range(1, 5_000));

        self::assertGreaterThan(38_500, \strlen(implode('', $regexes)));

        $exclusions = Exclusions::of($regexes);

        foreach ($exclusions as $exclusion) {
            self::assertLessThanOrEqual(Exclusions::MAX_LENGTH + \strlen('^(?:)'), \strlen($exclusion));
            self::assertNotFalse(@preg_match('/'.$exclusion.'/i', ''), 'PCRE compiles every exclusion, as Deptrac does.');
        }

        $excluded = static fn (string $class): bool => array_any($exclusions, static fn (string $exclusion): bool => 1 === preg_match('/'.$exclusion.'/i', $class));

        self::assertTrue($excluded('Phil\\Package1Bundle\\Infrastructure\\Thing'));
        self::assertTrue($excluded('Phil\\Package5000Bundle\\Infrastructure\\Thing'));
        self::assertFalse($excluded('Phil\\Package5001Bundle\\Infrastructure\\Thing'));
        self::assertFalse($excluded('Vendor\\Phil\\Package1Bundle\\Infrastructure\\Thing'));
    }

    public function testTheDefaultRules(): void
    {
        $ruleset = new DeptracConfig(Workspace::load($this->fixture('monorepo')))->build()['deptrac']['ruleset'];

        self::assertSame([
            'ExampleApp' => ['DefaultAllowed'],
            'PhilSlug' => ['DefaultAllowed', 'AllowedEguliasEmailValidator', 'PhilResource'],
            'PhilSlugBundleDomain' => ['DefaultAllowed', 'PhilSlug', 'PhilResource'],
            'PhilSlugBundleApplication' => ['PhilSlugBundleDomain', 'DefaultAllowed', 'Forbidden', 'PhilSlug', 'PhilResource', 'AllowedEguliasEmailValidator', 'Allowed2'],
            'PhilSlugBundleInfrastructure' => ['PhilSlugBundleDomain', 'PhilSlugBundleApplication', 'DefaultAllowed', 'Forbidden', 'PhilSlug', 'PhilResource', 'TilttekDice', 'AllowedEguliasEmailValidator', 'Allowed2'],
            'PhilSlugBundle' => ['PhilSlugBundleDomain', 'PhilSlugBundleApplication', 'PhilSlugBundleInfrastructure', 'DefaultAllowed', 'Forbidden', 'PhilSlug', 'PhilResource', 'TilttekDice', 'AllowedEguliasEmailValidator', 'Allowed2'],
            'TilttekDice' => ['DefaultAllowed'],
            'PhilResource' => ['DefaultAllowed', 'AllowedEguliasEmailValidator', 'Allowed2'],
        ], $ruleset);
    }

    public function testALibraryNeverSeesABundle(): void
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', '{"name": "phil/root"}');
        $this->put($root.'/packages/core-bundle/composer.json', '{"name": "phil/core-bundle", "type": "symfony-bundle", "autoload": {"psr-4": {"Phil\\\\CoreBundle\\\\": "src/"}}}');
        $this->put($root.'/packages/lib/composer.json', '{"name": "phil/lib", "autoload": {"psr-4": {"Phil\\\\Lib\\\\": "src/", "Phil\\\\LibExtra\\\\": "extra/"}}}');
        $this->put($root.'/packages/other/composer.json', '{"name": "phil/other", "require": {"phil/core-bundle": "*", "phil/lib": "*"}, "autoload": {"psr-4": {"Phil\\\\Other\\\\": "src/"}}}');
        $this->put($root.'/packages/app-bundle/composer.json', '{"name": "phil/app-bundle", "type": "symfony-bundle", "require": {"phil/core-bundle": "*", "phil/lib": "*", "phil/unknown": "*"}, "require-dev": {"phil/lib": "*"}, "autoload": {"psr-4": {"Phil\\\\AppBundle\\\\": "src/"}}}');

        $config = new DeptracConfig(Workspace::load($root))->build()['deptrac'];
        $ruleset = $config['ruleset'];

        self::assertSame(['DefaultAllowed', 'PhilLib', 'PhilLibExtra'], $ruleset['PhilOther']);
        self::assertSame(['DefaultAllowed', 'PhilCoreBundleDomain', 'PhilLib', 'PhilLibExtra'], $ruleset['PhilAppBundleDomain']);
        self::assertSame(['PhilAppBundleDomain', 'DefaultAllowed', 'Forbidden', 'PhilCoreBundleDomain', 'PhilCoreBundleApplication', 'PhilCoreBundle', 'PhilLib', 'PhilLibExtra'], $ruleset['PhilAppBundleApplication']);
        self::assertSame(['PhilAppBundleDomain', 'PhilAppBundleApplication', 'DefaultAllowed', 'Forbidden', 'PhilCoreBundleDomain', 'PhilCoreBundleApplication', 'PhilCoreBundleInfrastructure', 'PhilCoreBundle', 'PhilLib', 'PhilLibExtra'], $ruleset['PhilAppBundleInfrastructure']);
    }

    public function testTheRootReplacesTheDefaultAndDeclaresItsLayers(): void
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', '{"name": "phil/root", "require": {"phil/lib": "*"}}');
        $this->put($root.'/phil-dev.php', "<?php return ['deptrac' => ['default' => ['^Psr\\\\\\\\Clock\\\\\\\\.*', '^Root\\\\\\\\Value\\\\\\\\.*'], 'allow' => ['^Psr\\\\\\\\Clock\\\\\\\\.*', '^Vendor\\\\\\\\Tool\\\\\\\\.*', '^Vendor\\\\\\\\Tool\\\\\\\\.*'], 'layers' => ['Core' => ['^Root\\\\\\\\Core\\\\\\\\.*', '^Root\\\\\\\\Kernel$'], 'Shared' => '^Root\\\\\\\\Shared\\\\\\\\.*', 'Ui' => '^Root\\\\\\\\Ui\\\\\\\\.*'], 'ruleset' => ['Ui' => ['Nothing', 'Core', 'Ui', 'Core', 'Shared']]]];");
        $this->put($root.'/packages/lib/composer.json', '{"name": "phil/lib", "autoload": {"psr-4": {"Phil\\\\Lib\\\\": "src/"}}}');
        $this->put($root.'/packages/lib/phil-dev.php', "<?php return ['deptrac' => ['allow' => ['^Vendor\\\\\\\\Tool\\\\\\\\.*']]];");

        $config = new DeptracConfig(Workspace::load($root))->build()['deptrac'];

        self::assertSame(['Core', 'Shared', 'Ui', 'PhilLib', 'DefaultAllowed', 'AllowedVendorTool', 'Forbidden'], array_column($config['layers'], 'name'));
        self::assertSame(['^Root\\\\Core\\\\.*', '^Root\\\\Kernel$'], array_column($config['layers'][0]['collectors'], 'value'));
        self::assertSame([
            ['type' => 'classLike', 'value' => '^Psr\\\\Clock\\\\.*'],
            ['type' => 'classLike', 'value' => '^Root\\\\Value\\\\.*'],
        ], $config['layers'][4]['collectors']);
        self::assertSame([
            'Core' => ['DefaultAllowed', 'AllowedVendorTool', 'PhilLib'],
            'Shared' => ['DefaultAllowed', 'AllowedVendorTool', 'PhilLib'],
            'Ui' => ['Core', 'Shared'],
            'PhilLib' => ['DefaultAllowed', 'AllowedVendorTool'],
        ], $config['ruleset']);
    }

    public function testABundleWithTwoNamespaces(): void
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', '{"name": "phil/root", "type": "symfony-bundle", "autoload": {"psr-4": {"A\\\\": "a/", "B\\\\": "b/"}}}');

        $ruleset = new DeptracConfig(Workspace::load($root))->build()['deptrac']['ruleset'];

        self::assertSame(['ADomain', 'BDomain', 'DefaultAllowed', 'Forbidden'], $ruleset['AApplication']);
        self::assertSame(['ADomain', 'BDomain', 'AApplication', 'BApplication', 'DefaultAllowed', 'Forbidden'], $ruleset['BInfrastructure']);
        self::assertSame(['ADomain', 'BDomain', 'AApplication', 'BApplication', 'AInfrastructure', 'BInfrastructure', 'DefaultAllowed', 'Forbidden'], $ruleset['A']);
    }

    public function testABundleKeepsWhatItSuggestsInItsIntegration(): void
    {
        $root = $this->integratingWorkspace();
        $config = new DeptracConfig(Workspace::load($root))->build()['deptrac'];
        $layers = array_column($config['layers'], 'collectors', 'name');
        $ruleset = $config['ruleset'];

        self::assertSame([['type' => 'classLike', 'value' => '^Phil\\\\SearchBundle\\\\Integration\\\\.*']], $layers['PhilSearchBundleIntegration']);
        self::assertSame([['type' => 'classLike', 'value' => '^Loupe\\\\Loupe\\\\.*']], $layers['SuggestedLoupeLoupe']);
        self::assertArrayNotHasKey('SuggestedSymfonyComponentConsole', $layers);
        self::assertArrayNotHasKey('SuggestedPhilOutbox', $layers);
        self::assertFalse(self::collects($layers['Forbidden'][0], 'Phil\\SearchBundle\\Integration\\Loupe\\Indexer'));
        self::assertFalse(self::collects($layers['Forbidden'][0], 'Loupe\\Loupe\\LoupeFactory'));
        self::assertTrue(self::collects($layers['Forbidden'][0], 'Loupe\\Other\\Thing'));

        self::assertSame(['DefaultAllowed', 'PhilCore'], $ruleset['PhilSearchBundleDomain']);
        self::assertSame(['PhilSearchBundleDomain', 'DefaultAllowed', 'Forbidden', 'PhilCore'], $ruleset['PhilSearchBundleApplication']);
        self::assertSame(['PhilSearchBundleDomain', 'PhilSearchBundleApplication', 'DefaultAllowed', 'Forbidden', 'PhilCore', 'PhilTool'], $ruleset['PhilSearchBundleInfrastructure']);
        self::assertSame(['PhilSearchBundleDomain', 'PhilSearchBundleApplication', 'PhilSearchBundleInfrastructure', 'DefaultAllowed', 'Forbidden', 'PhilCore', 'PhilTool', 'PhilOutbox', 'SuggestedLoupeLoupe'], $ruleset['PhilSearchBundleIntegration']);
        self::assertSame(['PhilSearchBundleDomain', 'PhilSearchBundleApplication', 'PhilSearchBundleInfrastructure', 'PhilSearchBundleIntegration', 'DefaultAllowed', 'Forbidden', 'PhilCore', 'PhilTool', 'PhilOutbox', 'SuggestedLoupeLoupe'], $ruleset['PhilSearchBundle']);

        // Another package sees the suggested package where it saw the rest of the world, and never the integration.
        self::assertSame(['PhilOtherBundleDomain', 'PhilOtherBundleApplication', 'DefaultAllowed', 'Forbidden', 'PhilSearchBundleDomain', 'PhilSearchBundleApplication', 'PhilSearchBundleInfrastructure', 'PhilSearchBundle', 'SuggestedLoupeLoupe'], $ruleset['PhilOtherBundleInfrastructure']);
        self::assertSame(['PhilOtherBundleDomain', 'DefaultAllowed', 'Forbidden', 'PhilSearchBundleDomain', 'PhilSearchBundleApplication', 'PhilSearchBundle', 'SuggestedLoupeLoupe'], $ruleset['PhilOtherBundleApplication']);
        self::assertSame(['DefaultAllowed'], $ruleset['PhilOutbox']);
    }

    public function testTheManifestDecidesWhetherABundleIntegrates(): void
    {
        $root = $this->integratingWorkspace();
        $this->put($root.'/packages/search-bundle/phil-dev.php', "<?php return ['deptrac' => ['integrations' => false]];");
        $this->put($root.'/packages/other-bundle/phil-dev.php', "<?php return ['deptrac' => ['integrations' => true, 'ruleset' => ['PhilOtherBundle' => ['DefaultAllowed', 'Forbidden']]]];");
        $config = new DeptracConfig(Workspace::load($root))->build()['deptrac'];
        $names = array_column($config['layers'], 'name');

        self::assertNotContains('PhilSearchBundleIntegration', $names);
        self::assertNotContains('SuggestedLoupeLoupe', $names);
        self::assertContains('PhilOtherBundleIntegration', $names);
        self::assertSame(['PhilSearchBundleDomain', 'PhilSearchBundleApplication', 'DefaultAllowed', 'Forbidden', 'PhilCore', 'PhilOutbox', 'PhilTool'], $config['ruleset']['PhilSearchBundleInfrastructure']);
        self::assertSame(['DefaultAllowed', 'Forbidden'], $config['ruleset']['PhilOtherBundle']);
        self::assertSame(['PhilOtherBundleDomain', 'PhilOtherBundleApplication', 'PhilOtherBundleInfrastructure', 'DefaultAllowed', 'Forbidden', 'PhilSearchBundleDomain', 'PhilSearchBundleApplication', 'PhilSearchBundleInfrastructure', 'PhilSearchBundle'], $config['ruleset']['PhilOtherBundleIntegration']);
    }

    public function testTheManifestListsTheIntegrationDirectories(): void
    {
        $root = $this->integratingWorkspace();
        $this->put($root.'/packages/search-bundle/phil-dev.php', "<?php return ['deptrac' => ['integrations' => ['Infrastructure/Doctrine', 'Infrastructure/HttpKernel', 'Application/Search/Loupe', 'Infrastructure/Doctrine']]];");
        $config = new DeptracConfig(Workspace::load($root))->build()['deptrac'];
        $layers = array_column($config['layers'], 'collectors', 'name');

        self::assertSame([
            ['type' => 'classLike', 'value' => '^Phil\\\\SearchBundle\\\\Infrastructure\\\\Doctrine\\\\.*'],
            ['type' => 'classLike', 'value' => '^Phil\\\\SearchBundle\\\\Infrastructure\\\\HttpKernel\\\\.*'],
            ['type' => 'classLike', 'value' => '^Phil\\\\SearchBundle\\\\Application\\\\Search\\\\Loupe\\\\.*'],
        ], $layers['PhilSearchBundleIntegration']);
        self::assertSame([['type' => 'classLike', 'value' => '^Phil\\\\SearchBundle\\\\Domain\\\\.*']], $layers['PhilSearchBundleDomain']);
        self::assertSame([['type' => 'classLike', 'value' => '^Phil\\\\SearchBundle\\\\(?!Application\\\\Search\\\\Loupe\\\\)Application\\\\.*']], $layers['PhilSearchBundleApplication']);
        self::assertSame([['type' => 'classLike', 'value' => '^Phil\\\\SearchBundle\\\\(?!Infrastructure\\\\Doctrine\\\\)(?!Infrastructure\\\\HttpKernel\\\\)Infrastructure\\\\.*']], $layers['PhilSearchBundleInfrastructure']);

        $infrastructure = '/'.$layers['PhilSearchBundleInfrastructure'][0]['value'].'/';
        $integration = static fn (string $class): bool => array_any($layers['PhilSearchBundleIntegration'], static fn (array $collector): bool => 1 === preg_match('/'.$collector['value'].'/', $class));

        self::assertDoesNotMatchRegularExpression($infrastructure, 'Phil\\SearchBundle\\Infrastructure\\Doctrine\\Type\\SlugType');
        self::assertTrue($integration('Phil\\SearchBundle\\Infrastructure\\Doctrine\\Type\\SlugType'));
        self::assertMatchesRegularExpression($infrastructure, 'Phil\\SearchBundle\\Infrastructure\\DoctrineLike\\Thing');
        self::assertFalse($integration('Phil\\SearchBundle\\Infrastructure\\DoctrineLike\\Thing'));
        self::assertMatchesRegularExpression($infrastructure, 'Phil\\SearchBundle\\Infrastructure\\Messenger\\Handler');
        self::assertFalse(self::collects($layers['Forbidden'][0], 'Phil\\SearchBundle\\Infrastructure\\HttpKernel\\Listener'));
        self::assertFalse(self::collects($layers['Forbidden'][0], 'Phil\\SearchBundle\\Infrastructure\\Messenger\\Handler'));

        self::assertSame(['PhilSearchBundleDomain', 'PhilSearchBundleApplication', 'PhilSearchBundleInfrastructure', 'DefaultAllowed', 'Forbidden', 'PhilCore', 'PhilTool', 'PhilOutbox', 'SuggestedLoupeLoupe'], $config['ruleset']['PhilSearchBundleIntegration']);
        self::assertSame(['PhilSearchBundleDomain', 'PhilSearchBundleApplication', 'DefaultAllowed', 'Forbidden', 'PhilCore', 'PhilTool'], $config['ruleset']['PhilSearchBundleInfrastructure']);
        self::assertSame(['Infrastructure/Doctrine', 'Infrastructure/HttpKernel', 'Application/Search/Loupe'], new Integrations(Workspace::load($root))->directories(Workspace::load($root)->byName('phil/search-bundle') ?? self::fail('phil/search-bundle is unknown.')));
    }

    public function testAnIntegrationDirectoryOnlyLeavesTheLayerItSitsIn(): void
    {
        $root = $this->integratingWorkspace();
        $this->put($root.'/packages/search-bundle/phil-dev.php', "<?php return ['deptrac' => ['integrations' => ['InfrastructureExtra/Doctrine']]];");
        $config = new DeptracConfig(Workspace::load($root))->build()['deptrac'];
        $layers = array_column($config['layers'], 'collectors', 'name');

        self::assertSame([['type' => 'classLike', 'value' => '^Phil\\\\SearchBundle\\\\Infrastructure\\\\.*']], $layers['PhilSearchBundleInfrastructure']);
    }

    public function testTheIntegrationDirectoriesAreAListWhateverTheRepeats(): void
    {
        $root = $this->integratingWorkspace();
        $this->put($root.'/packages/search-bundle/phil-dev.php', "<?php return ['deptrac' => ['integrations' => ['Infrastructure/Doctrine', 'Infrastructure/Doctrine', 'Infrastructure/HttpKernel']]];");

        self::assertSame(['Infrastructure/Doctrine', 'Infrastructure/HttpKernel'], new Integrations(Workspace::load($root))->directories(Workspace::load($root)->byName('phil/search-bundle') ?? self::fail('phil/search-bundle is unknown.')));
    }

    public function testAnEmptyListOfIntegrationDirectoriesMeansNoIntegration(): void
    {
        $root = $this->integratingWorkspace();
        $this->put($root.'/packages/search-bundle/phil-dev.php', "<?php return ['deptrac' => ['integrations' => []]];");
        $names = array_column(new DeptracConfig(Workspace::load($root))->build()['deptrac']['layers'], 'name');

        self::assertNotContains('PhilSearchBundleIntegration', $names);
        self::assertNotContains('SuggestedLoupeLoupe', $names);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function wrongIntegrations(): iterable
    {
        yield 'a string' => ["'Integration'", 'must be a boolean or a list of directories'];
        yield 'a map' => ["['doctrine' => 'Infrastructure/Doctrine']", 'must be a boolean or a list of directories'];
        yield 'a number' => ['[3]', 'lists "int"'];
        yield 'an absolute path' => ["['/Infrastructure/Doctrine']", 'lists "/Infrastructure/Doctrine"'];
        yield 'a trailing slash' => ["['Infrastructure/']", 'lists "Infrastructure/"'];
        yield 'a parent directory' => ["['Infrastructure/../Domain']", 'lists "Infrastructure/../Domain"'];
        yield 'a backslash' => ["['Infrastructure\\\\\\\\Doctrine']", 'which is not a directory of its namespace'];
        yield 'an empty name' => ["['']", 'lists ""'];
        yield 'a digit first' => ["['Infrastructure/2fa']", 'lists "Infrastructure/2fa"'];
        yield 'a line break' => ['["Infrastructure\\n"]', 'which is not a directory of its namespace'];
    }

    #[DataProvider('wrongIntegrations')]
    public function testWrongIntegrationDirectoriesAreRefused(string $integrations, string $message): void
    {
        $root = $this->integratingWorkspace();
        $this->put($root.'/packages/search-bundle/phil-dev.php', "<?php return ['deptrac' => ['integrations' => ".$integrations.']];');

        $this->expectException(InvalidManifest::class);
        $this->expectExceptionMessageIsOrContains($message);

        new DeptracConfig(Workspace::load($root))->build();
    }

    public function testAnOverriddenRuleOfTheBundleClassSeesWhatItSuggests(): void
    {
        $root = $this->integratingWorkspace();
        $this->put($root.'/packages/search-bundle/phil-dev.php', "<?php return ['deptrac' => ['ruleset' => ['PhilSearchBundle' => ['DefaultAllowed', 'Forbidden'], 'PhilSearchBundleDomain' => ['DefaultAllowed']]]];");
        $ruleset = new DeptracConfig(Workspace::load($root))->build()['deptrac']['ruleset'];

        self::assertSame(['DefaultAllowed', 'Forbidden', 'PhilOutbox', 'SuggestedLoupeLoupe'], $ruleset['PhilSearchBundle']);
        self::assertSame(['DefaultAllowed'], $ruleset['PhilSearchBundleDomain']);
    }

    public function testALibraryOrADeclaredPackageNeverIntegrates(): void
    {
        $root = $this->integratingWorkspace();
        $this->put($root.'/packages/core/src/Integration/.keep', '');
        $this->put($root.'/packages/core/phil-dev.php', "<?php return ['deptrac' => ['integrations' => true]];");
        $this->put($root.'/packages/search-bundle/phil-dev.php', "<?php return ['deptrac' => ['integrations' => true, 'layers' => ['Search' => '^Phil\\\\\\\\SearchBundle\\\\\\\\.*']]];");
        $config = new DeptracConfig(Workspace::load($root));

        $names = array_column($config->build()['deptrac']['layers'], 'name');

        self::assertNotContains('PhilCoreIntegration', $names);
        self::assertNotContains('PhilSearchBundleIntegration', $names);
        self::assertFalse(new Integrations(Workspace::load($root))->integrates(Workspace::load($root)->byName('phil/core') ?? self::fail('phil/core is unknown.')));
    }

    public function testWhatTheDefaultAndTheKnownPackagesCoverIsNotSuggestedAgain(): void
    {
        $root = $this->integratingWorkspace();
        $this->put($root.'/packages/search-bundle/composer.json', '{"name": "phil/search-bundle", "type": "symfony-bundle", "require": {"phil/core": "*"}, "suggest": {"psr/log": "x", "phil/outbox": "x", "acme/two": "x"}, "autoload": {"psr-4": {"Phil\\\\SearchBundle\\\\": "src/"}}}');
        $this->put($root.'/vendor/psr/log/composer.json', '{"name": "psr/log", "autoload": {"psr-4": {"Psr\\\\Log\\\\": "src/"}}}');
        $this->put($root.'/vendor/phil/outbox/composer.json', '{"name": "phil/outbox", "autoload": {"psr-4": {"Phil\\\\Outbox\\\\": "src/"}}}');
        $this->put($root.'/vendor/acme/two/composer.json', '{"name": "acme/two", "autoload": {"psr-4": {"Acme\\\\Two\\\\": "src/"}}}');
        $this->put($root.'/phil-dev.php', "<?php return ['deptrac' => ['default' => ['^Symfony\\\\\\\\Component\\\\\\\\.*', '^Acme\\\\\\\\Two\\\\\\\\.*', '^Psr\\\\\\\\.*']]];");
        $names = array_column(new DeptracConfig(Workspace::load($root))->build()['deptrac']['layers'], 'name');

        self::assertNotContains('SuggestedPsrLog', $names);
        self::assertNotContains('SuggestedAcmeTwo', $names);
        self::assertNotContains('SuggestedPhilOutbox', $names);
    }

    public function testSeveralSuggestedLayersAreKeptAndSeenByEveryIntegrationLayer(): void
    {
        $root = $this->integratingWorkspace();
        $this->put($root.'/packages/search-bundle/composer.json', '{"name": "phil/search-bundle", "type": "symfony-bundle", "require": {"phil/core": "*"}, "suggest": {"acme/two": "x", "loupe/loupe": "x"}, "autoload": {"psr-4": {"Phil\\\\SearchBundle\\\\": "src/"}}}');
        $this->put($root.'/vendor/acme/two/composer.json', '{"name": "acme/two", "autoload": {"psr-4": {"Acme\\\\Two\\\\": "src/", "Acme\\\\Three\\\\": "lib/"}}}');
        $config = new DeptracConfig(Workspace::load($root))->build()['deptrac'];
        $names = array_column($config['layers'], 'name');

        self::assertSame(['SuggestedAcmeTwo', 'SuggestedAcmeThree', 'SuggestedLoupeLoupe'], array_values(array_filter($names, static fn (string $name): bool => str_starts_with($name, 'Suggested'))));
        self::assertSame(['PhilSearchBundleDomain', 'PhilSearchBundleApplication', 'PhilSearchBundleInfrastructure', 'PhilSearchBundleIntegration', 'DefaultAllowed', 'Forbidden', 'PhilCore', 'SuggestedAcmeTwo', 'SuggestedAcmeThree', 'SuggestedLoupeLoupe'], $config['ruleset']['PhilSearchBundle']);
        self::assertSame(['PhilOtherBundleDomain', 'DefaultAllowed', 'Forbidden', 'PhilSearchBundleDomain', 'PhilSearchBundleApplication', 'PhilSearchBundle', 'SuggestedAcmeTwo', 'SuggestedAcmeThree', 'SuggestedLoupeLoupe'], $config['ruleset']['PhilOtherBundleApplication']);
    }

    public function testTheIntegrationOfABundleWithTwoNamespacesSeesAllItsLayers(): void
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', '{"name": "phil/root", "type": "symfony-bundle", "autoload": {"psr-4": {"A\\\\": "a/", "B\\\\": "b/"}}}');
        $this->put($root.'/a/Integration/.keep', '');

        $ruleset = new DeptracConfig(Workspace::load($root))->build()['deptrac']['ruleset'];

        self::assertSame(['ADomain', 'BDomain', 'AApplication', 'BApplication', 'AInfrastructure', 'BInfrastructure', 'DefaultAllowed', 'Forbidden'], $ruleset['AIntegration']);
        self::assertSame(['ADomain', 'BDomain', 'AApplication', 'BApplication', 'AInfrastructure', 'BInfrastructure', 'AIntegration', 'BIntegration', 'DefaultAllowed', 'Forbidden'], $ruleset['A']);
    }

    /**
     * Question 104: a bundle that suggests doctrine/orm gets a `SuggestedDoctrineORM` layer, which used to hold the
     * mapping attributes the root's default allows as well; the domain of another bundle, which sees the default and
     * not that layer, was reported for each attribute of its entities.
     */
    public function testASuggestedLayerLeavesOutWhatTheDefaultAllows(): void
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', '{"name": "phil/root"}');
        $this->put($root.'/phil-dev.php', "<?php return ['deptrac' => ['default' => ['^Symfony\\\\\\\\Component\\\\\\\\.*', '^Psr\\\\\\\\.*', '^Doctrine\\\\\\\\ORM\\\\\\\\Mapping\\\\\\\\.*']]];");
        $this->put($root.'/packages/trust-bundle/composer.json', '{"name": "phil/trust-bundle", "type": "symfony-bundle", "suggest": {"doctrine/orm": "x"}, "autoload": {"psr-4": {"Phil\\\\TrustBundle\\\\": "src/"}}}');
        $this->put($root.'/packages/trust-bundle/src/Integration/.keep', '');
        $this->put($root.'/packages/forum-bundle/composer.json', '{"name": "phil/forum-bundle", "type": "symfony-bundle", "autoload": {"psr-4": {"Phil\\\\ForumBundle\\\\": "src/"}}}');
        $this->put($root.'/vendor/doctrine/orm/composer.json', '{"name": "doctrine/orm", "autoload": {"psr-4": {"Doctrine\\\\ORM\\\\": "src/"}}}');
        $config = new DeptracConfig(Workspace::load($root))->build()['deptrac'];
        $layers = array_column($config['layers'], 'collectors', 'name');

        self::assertSame([['type' => 'classLike', 'value' => '^(?!Doctrine\\\\ORM\\\\Mapping\\\\.*)Doctrine\\\\ORM\\\\.*']], $layers['SuggestedDoctrineORM']);
        self::assertSame(['DefaultAllowed'], $this->layersHolding($config['layers'], 'Doctrine\\ORM\\Mapping\\Column'));
        self::assertSame(['SuggestedDoctrineORM'], $this->layersHolding($config['layers'], 'Doctrine\\ORM\\SomeManager'));
        self::assertSame(['Forbidden'], $this->layersHolding($config['layers'], 'Doctrine\\DBAL\\SomeConnection'));
        self::assertSame(['DefaultAllowed'], $config['ruleset']['PhilForumBundleDomain']);
        self::assertContains('SuggestedDoctrineORM', $config['ruleset']['PhilForumBundleInfrastructure']);
    }

    /**
     * Question 21 of round 104: trust-levels-bundle gave up its `Integration` layer, which made `SuggestedDoctrineORM`
     * hold the mapping attributes of every entity of the monorepo. With its manifest as it was — integrations named,
     * its own ruleset, and Doctrine DBAL allowed by another bundle —, the suggested layer leaves out the mapping the
     * root's default allows and the tools another bundle is allowed, and no domain meets a class of it.
     */
    public function testASuggestedLayerLeavesOutTheSubNamespacesAlreadyCovered(): void
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', '{"name": "phil/root"}');
        $this->put($root.'/phil-dev.php', "<?php return ['deptrac' => ['default' => ['^Psr\\\\\\\\Log\\\\\\\\LoggerInterface$', '^Symfony\\\\\\\\Component\\\\\\\\.*', '^Psr\\\\\\\\.*', '^Doctrine\\\\\\\\ORM\\\\\\\\Mapping\\\\\\\\.*']]];");
        $this->put($root.'/packages/trust-levels-bundle/composer.json', '{"name": "phil/trust-levels-bundle", "type": "symfony-bundle", "require": {"doctrine/dbal": "*"}, "suggest": {"doctrine/orm": "x"}, "autoload": {"psr-4": {"Phil\\\\TrustLevelsBundle\\\\": "src/"}}}');
        $this->put($root.'/packages/trust-levels-bundle/phil-dev.php', "<?php return ['deptrac' => ['integrations' => ['Infrastructure/Doctrine'], 'ruleset' => ['PhilTrustLevelsBundleIntegration' => ['PhilTrustLevelsBundleDomain', 'DefaultAllowed', 'Forbidden', 'SuggestedDoctrineORM', 'AllowedDoctrineDBAL']]]];");
        $this->put($root.'/packages/rules-bundle/composer.json', '{"name": "phil/rules-bundle", "type": "symfony-bundle", "autoload": {"psr-4": {"Phil\\\\RulesBundle\\\\": "src/"}}}');
        $this->put($root.'/packages/rules-bundle/phil-dev.php', "<?php return ['deptrac' => ['allow' => ['^Doctrine\\\\\\\\DBAL\\\\\\\\.*', '^Doctrine\\\\\\\\ORM\\\\\\\\Tools\\\\\\\\.*']]];");
        $this->put($root.'/vendor/doctrine/orm/composer.json', '{"name": "doctrine/orm", "autoload": {"psr-4": {"Doctrine\\\\ORM\\\\": "src/"}}}');
        $config = new DeptracConfig(Workspace::load($root))->build()['deptrac'];
        $layers = array_column($config['layers'], 'collectors', 'name');

        self::assertSame([['type' => 'classLike', 'value' => '^(?!Doctrine\\\\ORM\\\\Mapping\\\\.*)(?!Doctrine\\\\ORM\\\\Tools\\\\.*)Doctrine\\\\ORM\\\\.*']], $layers['SuggestedDoctrineORM']);
        self::assertSame(['DefaultAllowed'], $this->layersHolding($config['layers'], 'Doctrine\\ORM\\Mapping\\Entity'));
        self::assertSame(['AllowedDoctrineORMTools'], $this->layersHolding($config['layers'], 'Doctrine\\ORM\\Tools\\SchemaTool'));
        self::assertSame(['SuggestedDoctrineORM'], $this->layersHolding($config['layers'], 'Doctrine\\ORM\\SomeEntityManager'));
        self::assertSame(['SuggestedDoctrineORM'], $this->layersHolding($config['layers'], 'Doctrine\\ORM\\MappingException'));
        self::assertSame(['DefaultAllowed'], $config['ruleset']['PhilTrustLevelsBundleDomain']);
        self::assertSame(['DefaultAllowed', 'AllowedDoctrineDBAL', 'AllowedDoctrineORMTools'], $config['ruleset']['PhilRulesBundleDomain']);
        self::assertSame(['PhilTrustLevelsBundleDomain', 'DefaultAllowed', 'Forbidden', 'SuggestedDoctrineORM', 'AllowedDoctrineDBAL', 'AllowedDoctrineORMTools'], $config['ruleset']['PhilTrustLevelsBundleIntegration']);
    }

    /**
     * Question 105: an `allow` took its namespace out of `Forbidden` for every package, and the layers of the others
     * that saw it through `Forbidden` lost it; an `allow` the default covers made a second layer of the same classes.
     */
    public function testTheAllowedLayersAreSeenByWhatSeesForbidden(): void
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', '{"name": "phil/root"}');
        $this->put($root.'/packages/rules-bundle/composer.json', '{"name": "phil/rules-bundle", "type": "symfony-bundle", "autoload": {"psr-4": {"Phil\\\\RulesBundle\\\\": "src/"}}}');
        $this->put($root.'/packages/rules-bundle/phil-dev.php', "<?php return ['deptrac' => ['allow' => ['^Doctrine\\\\\\\\DBAL\\\\\\\\.*', '^Psr\\\\\\\\Log\\\\\\\\.*', '^Symfony\\\\\\\\.*']]];");
        $this->put($root.'/packages/webhook-bundle/composer.json', '{"name": "phil/webhook-bundle", "type": "symfony-bundle", "autoload": {"psr-4": {"Phil\\\\WebhookBundle\\\\": "src/"}}}');
        $this->put($root.'/packages/lib/composer.json', '{"name": "phil/lib", "autoload": {"psr-4": {"Phil\\\\Lib\\\\": "src/"}}}');
        $config = new DeptracConfig(Workspace::load($root))->build()['deptrac'];
        $layers = array_column($config['layers'], 'collectors', 'name');
        $ruleset = $config['ruleset'];

        self::assertArrayNotHasKey('AllowedPsrLog', $layers);
        self::assertSame(['DefaultAllowed'], $this->layersHolding($config['layers'], 'Psr\\Log\\SomeLogger'));
        self::assertSame([['type' => 'classLike', 'value' => '^(?!Symfony\\\\Component\\\\.*)(?!Symfony\\\\Contracts\\\\.*)(?!Symfony\\\\Polyfill\\\\.*)Symfony\\\\.*']], $layers['AllowedSymfony']);
        self::assertSame(['DefaultAllowed'], $this->layersHolding($config['layers'], 'Symfony\\Component\\Clock\\Clock'));
        self::assertSame(['AllowedSymfony'], $this->layersHolding($config['layers'], FrameworkBundle::class));
        self::assertSame(['AllowedDoctrineDBAL'], $this->layersHolding($config['layers'], 'Doctrine\\DBAL\\SomeConnection'));

        self::assertSame(['DefaultAllowed', 'AllowedDoctrineDBAL', 'AllowedSymfony'], $ruleset['PhilRulesBundleDomain']);
        self::assertSame(['DefaultAllowed'], $ruleset['PhilWebhookBundleDomain']);
        self::assertSame(['DefaultAllowed'], $ruleset['PhilLib']);
        self::assertSame(['PhilWebhookBundleDomain', 'DefaultAllowed', 'Forbidden', 'AllowedDoctrineDBAL', 'AllowedSymfony'], $ruleset['PhilWebhookBundleApplication']);
        self::assertSame(['PhilWebhookBundleDomain', 'PhilWebhookBundleApplication', 'DefaultAllowed', 'Forbidden', 'AllowedDoctrineDBAL', 'AllowedSymfony'], $ruleset['PhilWebhookBundleInfrastructure']);
        self::assertSame(['PhilWebhookBundleDomain', 'PhilWebhookBundleApplication', 'PhilWebhookBundleInfrastructure', 'DefaultAllowed', 'Forbidden', 'AllowedDoctrineDBAL', 'AllowedSymfony'], $ruleset['PhilWebhookBundle']);
    }

    /**
     * Question 106: the integration of a bundle is seen by a package that requires the bundle and requires or suggests
     * one of the packages it integrates, as `IdentifierType` of ddd-bundle is extended by the bundles that use DBAL.
     */
    public function testAnIntegrationIsSeenByThePackagesThatDeclareWhatItIntegrates(): void
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', '{"name": "phil/root"}');
        $this->put($root.'/packages/ddd-bundle/composer.json', '{"name": "phil/ddd-bundle", "type": "symfony-bundle", "require": {"phil/core": "*"}, "suggest": {"doctrine/dbal": "x", "phil/core": "x"}, "autoload": {"psr-4": {"Phil\\\\DddBundle\\\\": "src/"}}}');
        $this->put($root.'/packages/ddd-bundle/phil-dev.php', "<?php return ['deptrac' => ['integrations' => ['Infrastructure/Doctrine']]];");
        $this->put($root.'/packages/core/composer.json', '{"name": "phil/core", "autoload": {"psr-4": {"Phil\\\\Core\\\\": "src/"}}}');
        $bundles = [
            'requiring' => '"require": {"doctrine/dbal": "*", "phil/core": "*", "phil/ddd-bundle": "*"}',
            'suggesting' => '"require": {"phil/ddd-bundle": "*"}, "suggest": {"doctrine/dbal": "x"}',
            'plain' => '"require": {"phil/ddd-bundle": "*", "phil/core": "*"}, "suggest": {"loupe/loupe": "x"}',
            'sealed' => '"require": {"phil/ddd-bundle": "*"}, "suggest": {"doctrine/dbal": "x"}',
            'dev' => '"require-dev": {"phil/ddd-bundle": "*", "doctrine/dbal": "*"}',
        ];

        foreach ($bundles as $name => $dependencies) {
            $namespace = 'Phil\\\\'.ucfirst($name).'Bundle\\\\';
            $this->put($root.'/packages/'.$name.'-bundle/composer.json', '{"name": "phil/'.$name.'-bundle", "type": "symfony-bundle", '.$dependencies.', "autoload": {"psr-4": {"'.$namespace.'": "src/"}}}');
        }

        $this->put($root.'/packages/sealed-bundle/src/Integration/.keep', '');
        $ruleset = new DeptracConfig(Workspace::load($root))->build()['deptrac']['ruleset'];
        $sees = static fn (string $layer): bool => \in_array('PhilDddBundleIntegration', $ruleset[$layer], true);

        self::assertSame([false, false, true, true], array_map($sees, ['PhilRequiringBundleDomain', 'PhilRequiringBundleApplication', 'PhilRequiringBundleInfrastructure', 'PhilRequiringBundle']));
        // Without an integration of its own, a package that suggests the integrated package touches it from its
        // infrastructure.
        self::assertSame([false, true, true], array_map($sees, ['PhilSuggestingBundleApplication', 'PhilSuggestingBundleInfrastructure', 'PhilSuggestingBundle']));
        self::assertSame([false, false, false], array_map($sees, ['PhilPlainBundleApplication', 'PhilPlainBundleInfrastructure', 'PhilPlainBundle']));
        self::assertSame([false, true, true], array_map($sees, ['PhilSealedBundleInfrastructure', 'PhilSealedBundleIntegration', 'PhilSealedBundle']));
        self::assertSame([false, false], array_map($sees, ['PhilDevBundleInfrastructure', 'PhilDevBundle']));
        self::assertNotContains('PhilDddBundleIntegration', $ruleset['PhilDddBundleInfrastructure']);
    }

    public function testTheNamespaceAnExpressionStartsWith(): void
    {
        self::assertSame('League\\Uri', NamespaceExpression::namespaceOf('^League\\\\Uri\\\\.*'));
        self::assertSame('Psr\\Log', NamespaceExpression::namespaceOf('^Psr\\\\Log\\\\LoggerInterface$'));
        self::assertSame('League', NamespaceExpression::namespaceOf('^League\\\\(Uri|Csv)\\\\.*'));
        self::assertNull(NamespaceExpression::namespaceOf('League\\\\Uri\\\\.*'));
        self::assertNull(NamespaceExpression::namespaceOf('^League.*'));
    }

    public function testAnExpressionNarrowedByThoseInsideIt(): void
    {
        $others = ['^Doctrine\\\\ORM\\\\Mapping\\\\.*', '^Doctrine\\\\ORMX\\\\.*', '^Doctrine\\\\.*', '[a-z]+', '^Doctrine\\\\ORM\\\\.*', '^Doctrine\\\\ORM\\\\Tools$'];

        self::assertSame('^(?!Doctrine\\\\ORM\\\\Mapping\\\\.*)(?!Doctrine\\\\ORM\\\\Tools$)Doctrine\\\\ORM\\\\.*', NamespaceExpression::narrowed('^Doctrine\\\\ORM\\\\.*', $others));
        self::assertSame('[a-z]+', NamespaceExpression::narrowed('[a-z]+', $others));
        self::assertSame('^Loupe\\\\Loupe\\\\.*', NamespaceExpression::narrowed('^Loupe\\\\Loupe\\\\.*', $others));
        self::assertTrue(NamespaceExpression::covers(['^Psr\\\\.*'], 'Psr\\Log'));
        self::assertFalse(NamespaceExpression::covers(['^Psr\\\\Log\\\\.*'], 'Psr'));
    }

    public function testTheNameOfASuggestedLayer(): void
    {
        self::assertSame('SuggestedLoupeLoupe', Integrations::name('Loupe\\Loupe'));
    }

    public function testTheNamesOfAllowedLayers(): void
    {
        self::assertSame('AllowedLeagueUri', DeptracConfig::allowedName('^League\\\\Uri\\\\.*', 1));
        self::assertSame('AllowedLeague', DeptracConfig::allowedName('^League\\\\(Uri|Csv)\\\\.*', 2));
        self::assertSame('Allowed3', DeptracConfig::allowedName('League\\\\Uri\\\\.*', 3));
        self::assertSame('Allowed4', DeptracConfig::allowedName('^League.*', 4));
    }

    public function testTheExtraConfigurationsOfTheRoot(): void
    {
        $root = $this->fixture('monorepo');

        self::assertSame([$root.'/deptrac-contexts.yaml'], new DeptracConfig(Workspace::load($root))->extraConfigurations());
    }

    public function testTheYaml(): void
    {
        $yaml = new DeptracConfig(Workspace::load($this->fixture('monorepo')))->yaml();

        self::assertStringStartsWith("# Generated by phil-dev from the composer.json and phil-dev.php of each package.\n# Do not edit", $yaml);
        self::assertStringContainsString("  layers:\n    - name: 'ExampleApp'\n      collectors:\n        - type: 'classLike'\n          value: '^Example\\\\.*'\n", $yaml);
        self::assertStringContainsString("  ruleset:\n    ExampleApp:\n      - 'DefaultAllowed'\n", $yaml);
    }

    public function testTwoPackagesCannotDeclareTheSameLayer(): void
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', '{"name": "phil/root", "autoload": {"psr-4": {"Phil\\\\Lib\\\\": "src/"}}}');
        $this->put($root.'/packages/lib/composer.json', '{"name": "phil/lib", "autoload": {"psr-4": {"Phil\\\\Lib\\\\": "src/"}}}');

        $this->expectException(InvalidManifest::class);
        $this->expectExceptionMessageIsOrContains('The layer "PhilLib" of phil/lib is already declared by another package.');

        new DeptracConfig(Workspace::load($root))->build();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function wrongSections(): iterable
    {
        yield 'layers not a map' => ["['layers' => 'x']"];
        yield 'layer without a name' => ["['layers' => ['^x']]"];
        yield 'layer of a number' => ["['layers' => ['A' => 3]]"];
        yield 'layer holding a number' => ["['layers' => ['A' => ['^a', 3]]]"];
        yield 'ruleset not a list' => ["['ruleset' => ['A' => 'B']]"];
        yield 'ruleset holding a number' => ["['ruleset' => ['A' => ['B', 3]]]"];
        yield 'ruleset without a layer' => ["['ruleset' => [['B']]]"];
    }

    #[DataProvider('wrongSections')]
    public function testAWrongSectionIsRefused(string $section): void
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', '{"name": "phil/root"}');
        $this->put($root.'/phil-dev.php', "<?php return ['deptrac' => ".$section.'];');

        $this->expectException(InvalidManifest::class);

        new DeptracConfig(Workspace::load($root))->build();
    }

    /**
     * A bundle that suggests a known package it also has in `require-dev`, a known package it requires, an installed
     * package, a package the default covers and a package that is not installed; another bundle that requires it.
     */
    private function integratingWorkspace(): string
    {
        $root = $this->temporaryDirectory();
        $this->put($root.'/composer.json', '{"name": "phil/root"}');
        $this->put($root.'/packages/core/composer.json', '{"name": "phil/core", "autoload": {"psr-4": {"Phil\\\\Core\\\\": "src/"}}}');
        $this->put($root.'/packages/outbox/composer.json', '{"name": "phil/outbox", "autoload": {"psr-4": {"Phil\\\\Outbox\\\\": "src/"}}}');
        $this->put($root.'/packages/tool/composer.json', '{"name": "phil/tool", "autoload": {"psr-4": {"Phil\\\\Tool\\\\": "src/"}}}');
        $this->put($root.'/packages/search-bundle/composer.json', '{"name": "phil/search-bundle", "type": "symfony-bundle", "require": {"phil/core": "*"}, "require-dev": {"phil/outbox": "*", "phil/tool": "*"}, "suggest": {"phil/outbox": "x", "phil/core": "x", "loupe/loupe": "x", "symfony/console": "x", "vendor/absent": "x", "ext-intl": "x"}, "autoload": {"psr-4": {"Phil\\\\SearchBundle\\\\": "src/"}}}');
        $this->put($root.'/packages/search-bundle/src/Integration/Outbox/.keep', '');
        $this->put($root.'/packages/other-bundle/composer.json', '{"name": "phil/other-bundle", "type": "symfony-bundle", "require": {"phil/search-bundle": "*"}, "autoload": {"psr-4": {"Phil\\\\OtherBundle\\\\": "src/"}}}');
        $this->put($root.'/vendor/loupe/loupe/composer.json', '{"name": "loupe/loupe", "autoload": {"psr-4": {"Loupe\\\\Loupe\\\\": "src/"}}}');
        $this->put($root.'/vendor/symfony/console/composer.json', '{"name": "symfony/console", "autoload": {"psr-4": {"Symfony\\\\Component\\\\Console\\\\": ""}}}');

        return $root;
    }

    /**
     * The generated layers whose collectors match a class.
     *
     * @param list<array{name: string, collectors: list<Collector>}> $layers
     *
     * @return list<string>
     */
    private function layersHolding(array $layers, string $class): array
    {
        $names = [];

        foreach ($layers as $layer) {
            if (array_any($layer['collectors'], static fn (array $collector): bool => self::collects($collector, $class))) {
                $names[] = $layer['name'];
            }
        }

        return $names;
    }

    /**
     * Whether a collector takes a class, as Deptrac's `classLike` and `bool` collectors do.
     *
     * @param Collector $collector
     */
    private static function collects(array $collector, string $class): bool
    {
        if (isset($collector['must'], $collector['must_not'])) {
            return array_all($collector['must'], static fn (array $must): bool => self::collects($must, $class))
                && !array_any($collector['must_not'], static fn (array $mustNot): bool => self::collects($mustNot, $class));
        }

        return 1 === preg_match('{'.$collector['value'].'}', $class);
    }

    public function testTheLayerName(): void
    {
        self::assertSame('TilttekQuestsBundle', DeptracConfig::name('Tilttek\\QuestsBundle'));
    }

    public function testWhatEachKindIsSeenBy(): void
    {
        $seen = static fn (LayerKind $kind): array => [new Layer('A', [], $kind)->seenByDomains(), new Layer('A', [], $kind)->seenByApplications()];

        self::assertSame([true, true], $seen(LayerKind::Library));
        self::assertSame([true, true], $seen(LayerKind::Domain));
        self::assertSame([false, true], $seen(LayerKind::Application));
        self::assertSame([false, false], $seen(LayerKind::Infrastructure));
        self::assertSame([false, true], $seen(LayerKind::Bundle));
        self::assertSame([false, false], $seen(LayerKind::Integration));
        self::assertFalse(new Layer('A', [], LayerKind::Integration)->seenByOthers());
        self::assertTrue(new Layer('A', [], LayerKind::Bundle)->seenByOthers());
        self::assertTrue(new Layer('A', [], LayerKind::Infrastructure)->seenByOthers());
    }
}
