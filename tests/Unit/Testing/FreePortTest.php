<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Testing;

use Override;
use Phil\DevTools\Exception\InvalidPort;
use Phil\DevTools\Testing\FreePort;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(FreePort::class)]
final class FreePortTest extends TestCase
{
    private const string VARIABLE = 'PHIL_DEV_FREE_PORT_TEST';

    #[Override]
    protected function tearDown(): void
    {
        putenv(self::VARIABLE);
    }

    public function testThePortPickedCanBeListenedOn(): void
    {
        $port = FreePort::pick();

        self::assertGreaterThan(0, $port);
        self::assertLessThanOrEqual(65_535, $port);
        $server = stream_socket_server('tcp://127.0.0.1:'.$port);
        self::assertNotFalse($server);
        fclose($server);
    }

    public function testAPortInUseIsNeverPicked(): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        self::assertNotFalse($server);
        $name = (string) stream_socket_get_name($server, false);
        $taken = (int) substr($name, (int) strrpos($name, ':') + 1);

        try {
            foreach (FreePort::several(5) as $port) {
                self::assertNotSame($taken, $port);
            }
        } finally {
            fclose($server);
        }
    }

    public function testSeveralPortsAreAllDifferent(): void
    {
        $ports = FreePort::several(4);

        self::assertCount(4, $ports);
        self::assertSame($ports, array_values(array_unique($ports)));
        self::assertCount(1, FreePort::several(1));
    }

    public function testAnIpv6Host(): void
    {
        if (false === @stream_socket_server('tcp://[::1]:0')) {
            self::markTestSkipped('No IPv6 loopback on this machine.');
        }

        self::assertGreaterThan(0, FreePort::pick('::1'));
    }

    public function testAHostThatIsNotLocalIsRefused(): void
    {
        $this->expectException(InvalidPort::class);
        $this->expectExceptionMessageIsOrContains('No free port on 192.0.2.1: ');

        FreePort::pick('192.0.2.1');
    }

    public function testTheVariableFixesThePort(): void
    {
        putenv(self::VARIABLE.'= 9191 ');

        self::assertSame(9191, FreePort::fromEnvironment(self::VARIABLE));
    }

    public function testTheHighestPortIsAccepted(): void
    {
        putenv(self::VARIABLE.'=65535');

        self::assertSame(65_535, FreePort::fromEnvironment(self::VARIABLE));
    }

    public function testWithoutTheVariableAFreePortIsPicked(): void
    {
        putenv(self::VARIABLE.'=  ');

        self::assertGreaterThan(0, FreePort::fromEnvironment(self::VARIABLE));

        putenv(self::VARIABLE);

        self::assertGreaterThan(0, FreePort::fromEnvironment(self::VARIABLE));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notPorts(): iterable
    {
        yield 'zero' => ['0'];
        yield 'a leading zero' => ['0919'];
        yield 'too high' => ['65536'];
        yield 'six digits' => ['919100'];
        yield 'a word' => ['port'];
        yield 'negative' => ['-1'];
        yield 'with a suffix' => ['9191x'];
    }

    #[DataProvider('notPorts')]
    public function testAVariableThatHoldsNoPortIsRefused(string $value): void
    {
        putenv(self::VARIABLE.'='.$value);

        $this->expectException(InvalidPort::class);
        $this->expectExceptionMessageIsOrContains(self::VARIABLE.' must be a port from 1 to 65535, not "'.$value.'".');

        FreePort::fromEnvironment(self::VARIABLE);
    }

    public function testTheVariableNames(): void
    {
        self::assertSame('PHIL_DEV_BROWSER_PORT', FreePort::SERVER_VARIABLE);
        self::assertSame('PHIL_DEV_DRIVER_PORT', FreePort::DRIVER_VARIABLE);
    }
}
