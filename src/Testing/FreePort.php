<?php

declare(strict_types=1);

namespace Phil\DevTools\Testing;

use Phil\DevTools\Exception\InvalidPort;

/**
 * A TCP port no process listens on, for a test that starts a server of its own — a web server for a browser suite,
 * chromedriver — so that two suites, two checkouts or two packages checked at once never fight over a fixed port:
 *
 * ```php
 * $port = FreePort::fromEnvironment(FreePort::SERVER_VARIABLE);
 * $driverPort = FreePort::fromEnvironment(FreePort::DRIVER_VARIABLE);
 * ```
 *
 * The variable, when it is set, fixes the port — `phil-dev check-packages` sets both for each package, to ports it
 * found free —; else the system gives a free one. The system picks the port when the probe binds port 0, then the probe
 * closes it: another process may take it in between, which the suite sees as a server that does not start.
 */
final class FreePort
{
    /** The port of the web server a browser suite starts. */
    public const string SERVER_VARIABLE = 'PHIL_DEV_BROWSER_PORT';

    /** The port of the browser driver a browser suite starts, such as chromedriver. */
    public const string DRIVER_VARIABLE = 'PHIL_DEV_DRIVER_PORT';

    private const int HIGHEST = 65_535;

    /**
     * A port free on this host now, given by the system.
     */
    public static function pick(string $host = '127.0.0.1'): int
    {
        return self::several(1, $host)[0];
    }

    /**
     * Ports free on this host now, all different: each probe stays open until the last port is given.
     *
     * @param positive-int $count
     *
     * @return non-empty-list<int>
     */
    public static function several(int $count, string $host = '127.0.0.1'): array
    {
        $address = str_contains($host, ':') ? '['.$host.']' : $host;
        $probes = [];

        try {
            $ports = [self::probe($address, $host, $probes)];

            for ($i = 1; $i < $count; ++$i) {
                $ports[] = self::probe($address, $host, $probes);
            }
        } finally {
            foreach ($probes as $probe) {
                fclose($probe);
            }
        }

        return $ports;
    }

    /**
     * Binds port 0, keeps the probe open among the others, and returns the port the system gave.
     *
     * @param list<resource> $probes
     */
    private static function probe(string $address, string $host, array &$probes): int
    {
        $probe = @stream_socket_server('tcp://'.$address.':0', $code, $message);

        if (false === $probe) {
            throw new InvalidPort(\sprintf('No free port on %s: %s', $host, '' === $message ? 'error '.$code : $message));
        }

        $probes[] = $probe;
        $name = (string) stream_socket_get_name($probe, false);

        return (int) substr($name, (int) strrpos($name, ':') + 1);
    }

    /**
     * The port the variable holds, or a free one when it is not set or empty.
     */
    public static function fromEnvironment(string $variable, string $host = '127.0.0.1'): int
    {
        $value = getenv($variable);

        if (!\is_string($value) || '' === trim($value)) {
            return self::pick($host);
        }

        $value = trim($value);

        if (1 !== preg_match('/^[1-9]\d{0,4}$/', $value) || (int) $value > self::HIGHEST) {
            throw new InvalidPort(\sprintf('%s must be a port from 1 to %d, not "%s".', $variable, self::HIGHEST, $value));
        }

        return (int) $value;
    }
}
