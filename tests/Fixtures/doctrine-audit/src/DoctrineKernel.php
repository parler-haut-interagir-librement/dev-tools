<?php

declare(strict_types=1);

namespace Phil\DevTools\Fixtures\DoctrineAudit;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Override;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\BundleInterface;
use Symfony\Component\HttpKernel\Kernel;

/**
 * The application the script of doctrine:audit analyses in its tests: DoctrineBundle on an SQLite database in memory,
 * the entities of `Entity/` mapped by attributes, and a cache in the temporary directory the test gives the script.
 */
class DoctrineKernel extends Kernel
{
    use MicroKernelTrait;

    /**
     * @return iterable<BundleInterface>
     */
    #[Override]
    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new DoctrineBundle();
    }

    #[Override]
    public function getProjectDir(): string
    {
        return __DIR__;
    }

    #[Override]
    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/'.hash('xxh128', static::class).'/cache';
    }

    #[Override]
    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/'.hash('xxh128', static::class).'/log';
    }

    /**
     * @return array<string, mixed>
     */
    protected function doctrine(): array
    {
        return [
            'dbal' => ['url' => 'sqlite:///:memory:'],
            'orm' => [
                'mappings' => [
                    'Audit' => ['type' => 'attribute', 'dir' => __DIR__.'/Entity', 'prefix' => __NAMESPACE__.'\\Entity', 'is_bundle' => false],
                ],
            ],
        ];
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'doctrine-audit-test',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => false],
        ]);
        $container->services()->set('logger', NullLogger::class);
        $container->extension('doctrine', $this->doctrine());
    }

    private function configureRoutes(): void
    {
    }
}
