<?php

declare(strict_types=1);

/*
 * The vendor/autoload.php of a bundle copied by phil-dev lsp: the workspace's autoloader, then the bundle's namespaces
 * loaded from the copy ahead of it, so that the test kernel registers the copy's files, those Symfony Language Tools
 * reads. autoload.json, next to it, names both.
 */

use Composer\Autoload\ClassLoader;

/** @var array{autoload: string, namespaces: array<string, list<string>>} $copy */
$copy = json_decode((string) file_get_contents(__DIR__.'/autoload.json'), true, flags: \JSON_THROW_ON_ERROR);
$loader = require $copy['autoload'];
$classes = new ClassLoader();

foreach ($copy['namespaces'] as $namespace => $directories) {
    $classes->addPsr4($namespace, $directories);
}

$classes->register(true);

return $loader;
