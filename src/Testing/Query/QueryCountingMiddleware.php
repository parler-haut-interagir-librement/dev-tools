<?php

declare(strict_types=1);

namespace Phil\DevTools\Testing\Query;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Middleware;
use Override;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * The DBAL middleware of a test kernel that writes each executed statement in the {@see QueryLog}.
 */
final readonly class QueryCountingMiddleware implements Middleware
{
    public function __construct(private QueryLog $log)
    {
    }

    /**
     * Adds the log and the middleware to a test kernel, on every connection of DoctrineBundle.
     */
    public static function register(ContainerConfigurator $container): void
    {
        $services = $container->services();
        $services->set(QueryLog::class)->public();
        $services->set(self::class)->args([service(QueryLog::class)])->tag('doctrine.middleware');
    }

    #[Override]
    public function wrap(Driver $driver): Driver
    {
        return new CountingDriver($driver, $this->log);
    }
}
