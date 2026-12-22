<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

/**
 * The declared dependencies, checked against the package installed on its own. The witnesses import on purpose what
 * the PHPStan rules refuse, and are never loaded; the fixtures are packages of their own.
 */
return new Configuration()
    ->addPathToScan(__DIR__.'/src', isDev: false)
    ->addPathToScan(__DIR__.'/tests', isDev: true)
    ->addPathToExclude(__DIR__.'/tests/Witnesses')
    ->addPathToExclude(__DIR__.'/tests/Fixtures')

    // check-catalogs reads YAML catalogs through the loader of `symfony/translation`, which parses them with
    // `symfony/yaml`: only a test names one of its classes.
    ->ignoreErrorsOnPackage('symfony/yaml', [ErrorType::PROD_DEPENDENCY_ONLY_IN_DEV])

    // The test helpers of `Testing` run inside a package's own tests, which require what they use: the recorder of
    // `symfony/http-client` and `symfony/phpunit-bridge` is suggested, and required here in development only, with the
    // contracts the client brings, and so is `doctrine/dbal`, whose driver the query log wraps.
    ->ignoreErrorsOnPath(__DIR__.'/src/Testing', [ErrorType::DEV_DEPENDENCY_IN_PROD, ErrorType::SHADOW_DEPENDENCY])

    // The rules of `PhpStan` only ever run inside PHPStan, which each project installs in `vendor-bin/phpstan`, with the
    // parser it ships; it is required here in development only, for the tests of those rules.
    ->ignoreErrorsOnPath(__DIR__.'/src/PhpStan', [ErrorType::DEV_DEPENDENCY_IN_PROD, ErrorType::SHADOW_DEPENDENCY])

    // The rule of `Rector` only ever runs inside Rector, in `vendor-bin/rector`, on the parser it ships. Rector is not
    // required here, even in development: its own run loads this package's autoloader, and would mix the two versions.
    ->ignoreErrorsOnPath(__DIR__.'/src/Rector', [ErrorType::SHADOW_DEPENDENCY])
    ->ignoreUnknownClassesRegex('~^Rector\\\\~')

    // Its tests run on the parser PHPUnit brings, for its code coverage.
    ->ignoreErrorsOnPath(__DIR__.'/tests/Unit/Rector', [ErrorType::SHADOW_DEPENDENCY])

    // The tools of `Mate` run inside Symfony AI Mate, which the project installs in development and which brings the
    // attribute and the container of `resources/mate/services.php`; it is required here in development only.
    ->ignoreErrorsOnPath(__DIR__.'/src/Mate', [ErrorType::DEV_DEPENDENCY_IN_PROD])

    // The applications the script of doctrine:audit is tested on load from `vendor-bin/doctrine-doctor`, with Doctrine,
    // in the process the test starts: this package's autoloader never loads them.
    ->ignoreUnknownClassesRegex('~^Phil\\\\DevTools\\\\Fixtures\\\\DoctrineAudit\\\\~')

    // The functions of the container configurator live in the file of its class, which no autoloader maps.
    ->ignoreUnknownFunctions(['Symfony\Component\DependencyInjection\Loader\Configurator\service', 'Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator']);
