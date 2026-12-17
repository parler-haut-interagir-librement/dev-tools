<?php

declare(strict_types=1);

namespace Phil\DevTools\Fixtures\DoctrineAudit;

use Override;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;

/**
 * An application without DoctrineBundle: the script of doctrine:audit skips it.
 */
final class PlainKernel extends Kernel
{
    use MicroKernelTrait;

    /**
     * @return iterable<FrameworkBundle>
     */
    #[Override]
    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
    }

    #[Override]
    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/'.hash('xxh128', self::class).'/cache';
    }

    #[Override]
    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/'.hash('xxh128', self::class).'/log';
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', ['secret' => 'doctrine-audit-test', 'test' => true, 'http_method_override' => false]);
        $container->services()->set('logger', NullLogger::class);
    }

    private function configureRoutes(): void
    {
    }
}
