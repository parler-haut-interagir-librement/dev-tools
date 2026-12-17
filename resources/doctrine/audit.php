<?php

declare(strict_types=1);

/*
 * Runs doctrine:doctor:analyze of ahmed-bhs/doctrine-doctor in a functional test application, with the autoloader of
 * the workspace: phil-dev doctrine:audit runs it once per kernel, in a process of its own.
 *
 *     php audit.php vendor/autoload.php 'Vendor\Bundle\Tests\Functional\App\TestKernel' . check baseline.json info packages/x/src
 *     php audit.php vendor/autoload.php 'Vendor\Bundle\Tests\Functional\App\TestKernel' . generate found.json info packages/x/src
 *
 * The test kernels do not register Doctrine Doctor: the script adds its bundle to those the kernel registers, before
 * the container is built, and points the analyzers that read code at the package's source directories. The findings
 * name their files relative to the root of the workspace, and their IDs, which hash those names, are the same in every
 * checkout: a baseline written in one matches in another. The kernel boots with debug off, so that Symfony does not
 * write the reference.php and schema.json of the application again with Doctrine Doctor in them. A kernel
 * without DoctrineBundle is skipped, as is one not built from an environment and a debug flag alone. In check mode, the
 * findings of the baseline, when the file exists, are ignored, and a finding of the fail-on severity or above fails;
 * in generate mode, every finding is written to the file given.
 */
if ($argc < 8 || !in_array($argv[4], ['check', 'generate'], true)) {
    echo "Usage: php audit.php <autoload.php> <kernel class> <root directory> check|generate <baseline> <fail-on> <source directory>...\n";

    exit(2);
}

[, $autoload, $class, $root, $mode, $baseline, $failOn] = $argv;
$sources = array_slice($argv, 7);

if (!is_file($autoload)) {
    echo "Run composer install first: {$autoload} does not exist.\n";

    exit(1);
}

require $autoload;

if (!class_exists($class) || !is_subclass_of($class, Symfony\Component\HttpKernel\Kernel::class)) {
    echo "{$class} is not a kernel: skipped.\n";

    exit(0);
}

// The kernel is built as Symfony's: its constructor takes $environment and $debug first, and nothing else it needs.
$reflection = new ReflectionClass($class);
$parameters = $reflection->getConstructor()?->getParameters() ?? [];
$builds = $reflection->isInstantiable()
    && 'environment' === ($parameters[0] ?? null)?->getName()
    && 'debug' === ($parameters[1] ?? null)?->getName()
    && [] === array_filter(array_slice($parameters, 2), static fn (ReflectionParameter $parameter): bool => !$parameter->isOptional());

if (!$builds) {
    echo "{$class} is not built from an environment and a debug flag alone: skipped.\n";

    exit(0);
}

if (!class_exists(AhmedBhs\DoctrineDoctor\DoctrineDoctorBundle::class) || !class_exists(Symfony\Bundle\FrameworkBundle\Console\Application::class)) {
    echo "Require ahmed-bhs/doctrine-doctor and symfony/framework-bundle in require-dev first.\n";

    exit(1);
}

/**
 * Reads the package as Doctrine Doctor would read an application: the directory its findings are relative to, and
 * which holds the source directories, is the root of the workspace, not the test application's.
 *
 * Without the ORM, Doctrine Doctor 2.25 removes the analyzer of raw SQL queries but keeps the one of their sources,
 * which needs it, and the container does not compile: the pass removes both first.
 */
final class PhilDoctrineAuditBundle extends Symfony\Component\HttpKernel\Bundle\Bundle
{
    public static string $root = '';

    /** @var list<string> */
    public static array $sources = ['src'];

    public function build(Symfony\Component\DependencyInjection\ContainerBuilder $container): void
    {
        $container->loadFromExtension('doctrine_doctor', ['analysis' => ['source_dirs' => self::$sources]]);
        $container->addCompilerPass(new class implements Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface {
            public function process(Symfony\Component\DependencyInjection\ContainerBuilder $container): void
            {
                foreach ([AhmedBhs\DoctrineDoctor\Command\AnalyzeCommand::class, AhmedBhs\DoctrineDoctor\Analyzer\Helper\ProjectSourceScanner::class] as $service) {
                    $container->getDefinition($service)->setArgument('$projectDir', PhilDoctrineAuditBundle::$root);
                }

                if (!$container->has('doctrine.orm.entity_manager')) {
                    $container->removeDefinition(AhmedBhs\DoctrineDoctor\Analyzer\Security\SQLInjectionInRawQueriesAnalyzer::class);
                    $container->removeDefinition(AhmedBhs\DoctrineDoctor\Analyzer\Security\SQLInjectionInRawQueriesSourceAnalyzer::class);
                }
            }
        }, Symfony\Component\DependencyInjection\Compiler\PassConfig::TYPE_BEFORE_OPTIMIZATION, 1000);
    }
}

$output = new Symfony\Component\Console\Output\ConsoleOutput();

try {
    $kernel = $reflection->newInstance('test', false);
    PhilDoctrineAuditBundle::$root = (string) realpath($root);
    PhilDoctrineAuditBundle::$sources = array_map(static fn (string $source): string => relativePath(PhilDoctrineAuditBundle::$root, (string) realpath($source)), $sources);

    // Kernel::boot() builds the container only when there is none: the bundles are registered and the container
    // built here first, with Doctrine Doctor among them. The closure runs in the kernel's scope, where they are
    // protected. The list of bundles Symfony caches next to the container would leave them out: phil-dev runs each
    // kernel with a TMPDIR of its own, which the test kernels build their cache directories from.
    $loaded = (function (): bool {
        $this->initializeBundles();

        if (!isset($this->bundleClasses['DoctrineBundle'])) {
            return false;
        }

        $classes = $this->bundleClasses;

        foreach ([new AhmedBhs\DoctrineDoctor\DoctrineDoctorBundle(), new PhilDoctrineAuditBundle()] as $bundle) {
            $this->bundles[$bundle->getName()] = $bundle;
            $classes[$bundle->getName()] = $bundle::class;
        }

        // A hooked property: it takes a whole array, never an element.
        $this->bundleClasses = $classes;
        $this->initializeContainer();

        return true;
    })->call($kernel);

    if (!$loaded) {
        $output->writeln("{$class} does not register DoctrineBundle: skipped.");

        exit(0);
    }

    $kernel->boot();
    $application = new Symfony\Bundle\FrameworkBundle\Console\Application($kernel);
    $application->setAutoExit(false);

    // A container compiled before, without the bundle, and still fresh would not have the command.
    if (!$application->has('doctrine:doctor:analyze')) {
        $output->writeln("{$class}: Doctrine Doctor is not in its container; clear the kernel's cache directory, {$kernel->getCacheDir()}.");

        exit(1);
    }

    $run = ['command' => 'doctrine:doctor:analyze'];

    if ('generate' === $mode) {
        $run['--generate-baseline'] = $baseline;
    } else {
        $run['--fail-on'] = $failOn;

        if (is_file($baseline)) {
            $run['--baseline'] = $baseline;
        }
    }

    exit(0 === $application->run(new Symfony\Component\Console\Input\ArrayInput($run), $output) ? 0 : 1);
} catch (Throwable $exception) {
    $output->writeln(sprintf('%s does not boot: %s', $class, $exception->getMessage()));

    exit(1);
}

/**
 * The path of a directory from another, both absolute: `packages/x/src` from a monorepo to the sources of a member.
 */
function relativePath(string $from, string $to): string
{
    $from = explode('/', trim($from, '/'));
    $to = explode('/', trim($to, '/'));

    while ([] !== $from && [] !== $to && $from[0] === $to[0]) {
        array_shift($from);
        array_shift($to);
    }

    return implode('/', [...array_fill(0, count($from), '..'), ...$to]) ?: '.';
}
