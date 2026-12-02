<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Command\LintApp;

use Override;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;

/**
 * The applications the script of lint-apps lints in its tests: a translator over the `translations/` directory of
 * the application, without enabled locales, and a cache in the temporary directory the test gives the script.
 */
abstract class TranslationKernel extends Kernel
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
        return sys_get_temp_dir().'/'.hash('xxh128', static::class).'/cache';
    }

    #[Override]
    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/'.hash('xxh128', static::class).'/log';
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'lint-app-test',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => false],
            'translator' => ['default_path' => '%kernel.project_dir%/translations', 'fallbacks' => ['en']],
        ]);
        $container->services()->set('logger', NullLogger::class);
    }

    private function configureRoutes(): void
    {
    }
}
