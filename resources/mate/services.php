<?php

declare(strict_types=1);

use Phil\DevTools\Mate\DevToolsCapabilities;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;

// Loaded by Symfony AI Mate, through extra.ai-mate.includes of composer.json, into its own container.
return static function (ContainerConfigurator $container): void {
    $container->services()
        ->set(DevToolsCapabilities::class)
        ->public()
        ->arg('$rootDir', param('mate.root_dir'));
};
