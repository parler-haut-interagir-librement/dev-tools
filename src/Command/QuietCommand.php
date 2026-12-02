<?php

declare(strict_types=1);

namespace Phil\DevTools\Command;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use JsonException;
use Override;
use Phil\DevTools\Exception\InvalidManifest;
use Phil\DevTools\Files;
use Phil\DevTools\Workspace\Package;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'quiet', description: 'Reports the locked packages without a release for more than 24 months', aliases: ['deps:quiet'], help: <<<'TXT'
    Reads the root's composer.lock — require and require-dev — and reports each package whose locked
    version was released more than 24 months ago (--months), by the release time the lock records: a
    dependency nobody maintains any more is a risk an advisory database does not show. Run composer update
    first: the lock records the time of the version it holds, not of the latest one.

    Left out: the PSR interfaces (psr/*), which are finished by design, the polyfills, whose release follows
    the PHP versions they fill in, the packages of the workspace and the locked packages without a release
    time, such as those of a path repository.

    A package kept on purpose is named in the quiet.ignore of a manifest, with the reason it is kept:

        'quiet' => ['ignore' => ['vendor/package' => 'Finished: the format it reads no longer changes.']],

    An exception without a reason is refused. An exception that names no quiet package is reported, so that
    it is removed once the package releases again or leaves the lock.

    A report rather than a gate: it fails when a quiet package has no exception, and composer gates does
    not run it. --today counts the ages from another day than today, for a report that must not move.
    TXT)]
final class QuietCommand extends WorkspaceCommand
{
    public const int DEFAULT_MONTHS = 24;

    /** @var list<string> */
    private const array FINISHED_VENDORS = ['psr/'];

    #[Override]
    protected function configure(): void
    {
        $this
            ->addOption('months', null, InputOption::VALUE_REQUIRED, 'The age, in months, past which a package is quiet', (string) self::DEFAULT_MONTHS)
            ->addOption('today', null, InputOption::VALUE_REQUIRED, 'The day the ages are counted from, as YYYY-MM-DD; today by default');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $months = self::wholeNumber($input->getOption('months'));

        if (null === $months || $months < 1) {
            $output->writeln('<error>--months takes a whole number of months, 1 or more.</error>');

            return self::INVALID;
        }

        $today = $this->today($input->getOption('today'));

        if (!$today instanceof DateTimeImmutable) {
            $output->writeln('<error>--today takes a day as YYYY-MM-DD.</error>');

            return self::INVALID;
        }

        $workspace = $this->workspace();
        $lock = $workspace->root->path('composer.lock');

        if (!is_file($lock)) {
            $output->writeln('No composer.lock: nothing to report.');

            return self::SUCCESS;
        }

        try {
            $locked = $this->locked($lock);
        } catch (JsonException $jsonException) {
            $output->writeln(\sprintf('<error>%s is not valid JSON: %s</error>', $lock, $jsonException->getMessage()));

            return self::FAILURE;
        }

        $exceptions = $this->exceptions($workspace->analysed());
        $own = array_map(static fn (Package $package): string => $package->name, $workspace->known());
        $limit = $today->modify(\sprintf('-%d months', $months));
        $quiet = 0;
        $excused = [];

        foreach ($locked as $name => [$version, $time]) {
            if (\in_array($name, $own, true) || $this->leftOut($name) || !$time instanceof DateTimeImmutable || $time >= $limit) {
                continue;
            }

            $age = $time->diff($today);
            $line = \sprintf('%s %s: released %s, %d months ago', $name, $version, $time->format('Y-m-d'), $age->y * 12 + $age->m);

            if (isset($exceptions[$name])) {
                $excused[] = $name;
                $output->writeln(\sprintf('[quiet, kept] %s. %s', $line, $exceptions[$name]));

                continue;
            }

            ++$quiet;
            $output->writeln(\sprintf('[quiet] %s.', $line));
        }

        foreach (array_diff(array_keys($exceptions), $excused) as $name) {
            $output->writeln(\sprintf('[stale exception] %s is kept in quiet.ignore, but no package of the lock by that name is quiet.', $name));
        }

        $output->writeln(\sprintf('%d locked packages read: %d quiet for more than %d months without an exception.', \count($locked), $quiet, $months));

        return 0 === $quiet ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Today at midnight in UTC, or the day given; null for a day that is not one.
     */
    private function today(mixed $value): ?DateTimeImmutable
    {
        $utc = new DateTimeZone('UTC');

        if (null === $value) {
            return new DateTimeImmutable('today', $utc);
        }

        $day = \is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d', $value, $utc) : null;

        // A day that PHP reads loosely, such as 2026-2-3 or 2026-02-30, is not the day written: it must read back as given.
        return !$day instanceof DateTimeImmutable || $day->format('Y-m-d') !== $value ? null : $day;
    }

    /**
     * The locked packages, by name: their version and the time their release was made, null when the lock has none.
     *
     * @return array<string, array{string, ?DateTimeImmutable}>
     *
     * @throws JsonException
     */
    private function locked(string $file): array
    {
        $lock = json_decode(Files::read($file), true, flags: \JSON_THROW_ON_ERROR);
        $locked = [];

        foreach (['packages', 'packages-dev'] as $section) {
            $packages = \is_array($lock) && \is_array($lock[$section] ?? null) ? $lock[$section] : [];

            foreach ($packages as $package) {
                if (!\is_array($package) || !\is_string($package['name'] ?? null)) {
                    continue;
                }

                $version = $package['version'] ?? null;
                $locked[$package['name']] = [\is_string($version) ? $version : '?', $this->releasedAt($package['time'] ?? null)];
            }
        }

        ksort($locked);

        return $locked;
    }

    private function releasedAt(mixed $time): ?DateTimeImmutable
    {
        if (!\is_string($time) || '' === $time) {
            return null;
        }

        try {
            return new DateTimeImmutable($time, new DateTimeZone('UTC'));
        } catch (Exception) {
            return null;
        }
    }

    /**
     * The packages kept on purpose, with their reason, from the quiet.ignore of every manifest analysed.
     *
     * @param list<Package> $packages
     *
     * @return array<string, string>
     */
    private function exceptions(array $packages): array
    {
        $exceptions = [];

        foreach ($packages as $package) {
            foreach ($package->manifest->map('quiet', 'ignore') as $name => $reason) {
                if (!\is_string($name) || !\is_string($reason) || '' === trim($reason)) {
                    throw new InvalidManifest(\sprintf('"quiet.ignore" of %s must map each package to the reason it is kept: "%s" has none.', $package->name, $name));
                }

                $exceptions[$name] = trim($reason);
            }
        }

        return $exceptions;
    }

    /**
     * The PSR interfaces and the polyfills, never quiet by this report's measure.
     */
    private function leftOut(string $name): bool
    {
        if (array_any(self::FINISHED_VENDORS, static fn (string $vendor): bool => str_starts_with($name, $vendor))) {
            return true;
        }

        $package = array_last(explode('/', $name));

        return str_starts_with($package, 'polyfill') || str_ends_with($package, '-polyfill') || str_contains($package, 'polyfill-');
    }
}
