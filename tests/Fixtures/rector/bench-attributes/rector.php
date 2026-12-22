<?php

declare(strict_types=1);

use Phil\DevTools\Rector\BenchAnnotationToAttributeRector;
use Rector\Config\RectorConfig;

return RectorConfig::configure()->withRules([BenchAnnotationToAttributeRector::class]);
