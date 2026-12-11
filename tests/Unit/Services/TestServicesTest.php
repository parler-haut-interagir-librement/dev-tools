<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Services;

use Phil\DevTools\Services\TestServices;
use Phil\DevTools\Testing\ServiceUrl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TestServices::class)]
#[CoversClass(ServiceUrl::class)]
final class TestServicesTest extends TestCase
{
    public function testTheDefaults(): void
    {
        self::assertSame([
            'PHIL_TEST_MYSQL_URL' => 'mysql://phil:phil@127.0.0.1:13306/phil_test?serverVersion=8.4',
            'PHIL_TEST_POSTGRESQL_URL' => 'postgresql://phil:phil@127.0.0.1:15432/phil_test?serverVersion=17',
            'PHIL_GOTENBERG_URL' => 'http://127.0.0.1:3011',
            'PHIL_TEST_VALKEY_URL' => 'redis://127.0.0.1:16379/15',
        ], TestServices::environment([]));
    }

    public function testThePortsAndTheValuesAlreadySet(): void
    {
        self::assertSame([
            'PHIL_TEST_MYSQL_URL' => 'mysql://phil:phil@127.0.0.1:3307/phil_test?serverVersion=8.4',
            'PHIL_TEST_POSTGRESQL_URL' => 'postgresql://elsewhere/db',
            'PHIL_GOTENBERG_URL' => 'http://127.0.0.1:3012',
            'PHIL_TEST_VALKEY_URL' => 'redis://127.0.0.1:6380/15',
        ], TestServices::environment([
            'PHIL_DEV_VALKEY_PORT' => '6380',
            'PHIL_DEV_MYSQL_PORT' => '3307',
            'PHIL_DEV_GOTENBERG_PORT' => '3012',
            'PHIL_TEST_POSTGRESQL_URL' => 'postgresql://elsewhere/db',
            'PHIL_TEST_MYSQL_URL' => '',
        ]));
    }

    public function testTheDatabaseOfACheckout(): void
    {
        $database = TestServices::database('/work/Phil/phil-wt-r116-bc');

        self::assertSame('phil_test_phil_wt_r116_bc_'.substr(hash('sha256', '/work/Phil/phil-wt-r116-bc'), 0, 8), $database);
        self::assertNotSame($database, TestServices::database('/elsewhere/Phil/phil-wt-r116-bc'));
        self::assertSame('phil_test_'.str_repeat('abcdefgh', 4).'_'.substr(hash('sha256', '/'.str_repeat('abcdefgh', 5)), 0, 8), TestServices::database('/'.str_repeat('abcdefgh', 5)));
        // Cut at 32 characters, then trimmed of the underscores at both ends.
        self::assertSame('phil_test_a_long_name_that_goes_on_and_on_'.substr(hash('sha256', '/-A Long Name, that goes on and on and on-'), 0, 8), TestServices::database('/-A Long Name, that goes on and on and on-'));
        self::assertSame([
            'PHIL_TEST_MYSQL_URL' => 'mysql://phil:phil@127.0.0.1:13306/phil_test_x?serverVersion=8.4',
            'PHIL_TEST_POSTGRESQL_URL' => 'postgresql://phil:phil@127.0.0.1:15432/phil_test_x?serverVersion=17',
        ], \array_slice(TestServices::environment([], 'phil_test_x'), 0, 2));
    }

    public function testTheComposeFileReservesNoMercurePort(): void
    {
        $compose = (string) file_get_contents(TestServices::composeFile());

        self::assertStringContainsString('${PHIL_DEV_GOTENBERG_PORT:-3011}:3000', $compose);
        self::assertStringContainsString('image: mysql:8.4', $compose);
        self::assertStringContainsString('image: postgres:17-alpine', $compose);
        self::assertStringContainsString('image: gotenberg/gotenberg:9', $compose);
        self::assertStringContainsString('image: valkey/valkey:9-alpine', $compose);
        self::assertStringContainsString('${PHIL_DEV_VALKEY_PORT:-16379}:6379', $compose);
        self::assertStringNotContainsString(':3999', $compose);
    }

    public function testTheEnvironmentByDefault(): void
    {
        self::assertCount(4, TestServices::environment());
    }

    public function testServiceUrl(): void
    {
        putenv('PHIL_DEV_TEST_A=');
        putenv('PHIL_DEV_TEST_B=b');

        try {
            self::assertSame('b', ServiceUrl::first('PHIL_DEV_TEST_NONE', 'PHIL_DEV_TEST_A', 'PHIL_DEV_TEST_B'));
            self::assertNull(ServiceUrl::first('PHIL_DEV_TEST_NONE', 'PHIL_DEV_TEST_A'));
        } finally {
            putenv('PHIL_DEV_TEST_A');
            putenv('PHIL_DEV_TEST_B');
        }
    }
}
