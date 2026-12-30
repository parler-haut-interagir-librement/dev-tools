<?php

declare(strict_types=1);

use Phil\DevTools\Config\Tooling;
use Phil\DevTools\Rector\BenchAnnotationToAttributeRector;
use Phil\Rector\PhilSetList;
use Rector\CodeQuality\Rector\Concat\DirnameDirConcatStringToDirectStringPathRector;
use Rector\Config\RectorConfig;
use Rector\Configuration\RectorConfigBuilder;
use Rector\DeadCode\Rector\ClassMethod\RemoveEmptyClassMethodRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveUnusedPublicMethodParameterRector;
use Rector\Php82\Rector\Class_\ReadOnlyClassRector;
use Rector\PHPUnit\CodeQuality\Rector\Class_\PreferPHPUnitThisCallRector;
use Rector\PHPUnit\CodeQuality\Rector\MethodCall\FlipAssertRector;

require_once __DIR__.'/bootstrap.php';

/*
 * The shared Rector configuration. No version number is written here: `withPhpSets()` and `withComposerBased()` read
 * `composer.json`, so the version policy is the package's constraint and the tooling follows it.
 *
 * A project's `rector.php` calls the closure with its own directory; the paths come from the `phil-dev.php` of the
 * root and of each package, and each manifest's `rector.skip` adds its exceptions.
 *
 * @return Closure(string): RectorConfigBuilder
 */
return static function (string $root): RectorConfigBuilder {
    $tooling = Tooling::fromEnvironment($root);
    $models = $tooling->layerPatterns('Domain/Model');

    // A rule skipped on no path at all would be skipped everywhere; a rule a Rector release renamed or dropped is left
    // out rather than refused. From Rector 2.9 on, no set registers the rules that would bring Doctrine collections or
    // DBAL constants into a `Domain` layer: only the rule below needs a layer.
    $layered = array_filter([
        // An entity of `Domain\Model` is never `readonly`, even when all its fields are: the unit of work of
        // Doctrine follows it in place.
        ReadOnlyClassRector::class => $models,
    ], static fn (array $paths, string $rule): bool => [] !== $paths && class_exists($rule), \ARRAY_FILTER_USE_BOTH);

    // The bus calls a handler of phil/ddd-bundle by its attribute, which these two rules do not know: they would take an
    // empty handler, or a message it does not read, for dead code.
    $handlers = $tooling->filesWithAttribute(['AsCommandHandler', 'AsQueryHandler']);
    $handled = [] === $handlers ? [] : [
        RemoveEmptyClassMethodRector::class => $handlers,
        RemoveUnusedPublicMethodParameterRector::class => $handlers,
    ];

    return RectorConfig::configure()
        ->withPaths([...$tooling->directories(), ...$tooling->files(), ...$tooling->configurationFiles()])
        ->withPhpSets()
        ->withComposerBased(doctrine: true, phpunit: true, symfony: true)
        ->withPreparedSets(
            deadCode: true,
            codeQuality: true,
            codingStyle: true,
            typeDeclarations: true,
            privatization: true,
            phpunitCodeQuality: true,
            doctrineCodeQuality: true,
            symfonyCodeQuality: true,
        )
        ->withAttributesSets(symfony: true)
        // The renames of the PHIL packages, each from the installed version it is for, once the project has phil/rector.
        ->withSets(class_exists(PhilSetList::class) ? [PhilSetList::COMPOSER_BASED] : [])
        ->withRules([BenchAnnotationToAttributeRector::class])
        ->withImportNames(importShortClasses: false)
        ->withCache($root.'/var/rector')
        ->withParallel()
        // A skip that no longer matches anything is reported at the end of the run, so that each package's
        // `rector.skip` sheds the exceptions it no longer needs (Rector 2.9.2).
        ->reportUnusedSkips()
        ->withSkip([
            ...$layered,

            // `self::assertSame()` is a choice: the data providers are static, and a suite that always calls the same
            // way reads better than one that mixes `$this->` and `self::`.
            PreferPHPUnitThisCallRector::class,

            // The rule assumes the literal is the actual value; in `assertSame([…], Foo::SUPPORTED)` the literal is
            // what the test expects, and flipping the two would swap the halves of the failure message.
            FlipAssertRector::class,

            // `dirname(__DIR__).'/.env'` is the form of the Symfony Flex recipes; rewriting it makes each file diverge
            // from its recipe, which the next recipe update brings back.
            DirnameDirConcatStringToDirectStringPathRector::class,

            '*/var/*',
            '*/vendor/*',
            '*/vendor-bin/*',
            '*/tests/Fixtures/*',
            '*/tests/Witnesses/*',
            ...array_merge_recursive($handled, $tooling->rectorSkips()),
        ]);
};
