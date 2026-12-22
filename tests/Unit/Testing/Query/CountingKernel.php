<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Testing\Query;

use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\DriverManager;
use Override;
use Phil\DevTools\Testing\Query\QueryCountingMiddleware;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;

use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

/**
 * An application with one in-memory SQLite connection, given the middlewares of the tag of DoctrineBundle, which this
 * package does not require. Without the middleware, it is the kernel that forgot to register it.
 */
final class CountingKernel extends Kernel
{
    use MicroKernelTrait;

    public function __construct(private readonly bool $counting = true)
    {
        parent::__construct($counting ? 'test' : 'uncounted', false);
    }

    /**
     * One per process, removed after the tests: a kernel without debug never compiles its container again, and a leftover
     * would hide what registers the count.
     */
    public static function directory(): string
    {
        return sys_get_temp_dir().'/phil-dev-query-budget/'.hash('xxh128', __FILE__).'-'.getmypid();
    }

    /**
     * @param iterable<Middleware> $middlewares
     */
    public static function connect(iterable $middlewares): Connection
    {
        return DriverManager::getConnection(
            ['driver' => 'pdo_sqlite', 'memory' => true],
            new Configuration()->setMiddlewares([...$middlewares]),
        );
    }

    /**
     * @return iterable<FrameworkBundle>
     */
    #[Override]
    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
    }

    #[Override]
    public function getProjectDir(): string
    {
        return __DIR__;
    }

    #[Override]
    public function getCacheDir(): string
    {
        return self::directory().'/'.$this->environment.'/cache';
    }

    #[Override]
    public function getLogDir(): string
    {
        return self::directory().'/'.$this->environment.'/log';
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', ['secret' => 'test', 'test' => true]);
        $container->services()->set('logger', NullLogger::class);
        $container->services()->set(Connection::class)
            ->factory(self::connect(...))
            ->args([tagged_iterator('doctrine.middleware')])
            ->public();

        if ($this->counting) {
            QueryCountingMiddleware::register($container);
        }
    }
}
