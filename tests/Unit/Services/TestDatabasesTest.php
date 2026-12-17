<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Services;

use Phil\DevTools\Process\ProcessResult;
use Phil\DevTools\Services\TestDatabases;
use Phil\DevTools\Services\TestServices;
use Phil\DevTools\Tests\Unit\Support\RecordingRunner;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TestDatabases::class)]
final class TestDatabasesTest extends TestCase
{
    public function testEachServerGetsTheDatabase(): void
    {
        $runner = new RecordingRunner();
        $compose = 'docker compose --file '.TestServices::composeFile().' --project-name phil-dev-tools';

        self::assertSame([], new TestDatabases($runner, '/work')->create('phil_test_x', ['mysql', 'postgresql']));
        self::assertSame([
            $compose.' exec -T mysql mysql -uroot -pphil -e CREATE DATABASE IF NOT EXISTS `phil_test_x`; '.TestServices::MYSQL_GRANT,
            $compose.' exec -T postgresql psql -U phil -d phil_test -c CREATE DATABASE "phil_test_x"',
        ], $runner->commands());
        self::assertSame(['/work', '/work'], array_column($runner->runs, 'directory'));
        self::assertSame([true, true], array_column($runner->runs, 'capture'));
        self::assertSame([true, true], array_column($runner->runs, 'withErrors'));
    }

    public function testNoServerNoCommand(): void
    {
        $runner = new RecordingRunner();

        self::assertSame([], new TestDatabases($runner, '/work')->create('phil_test_x', []));
        self::assertSame([], $runner->runs);
    }

    public function testADatabaseThatExistsIsKeptAndAFailureIsReported(): void
    {
        $runner = new RecordingRunner([new ProcessResult(1, "ERROR:  database \"phil_test_x\" already exists\n"), new ProcessResult(1, "  service \"mysql\" is not running\n"), new ProcessResult(1, 'down')]);

        self::assertSame([
            'The database phil_test_x could not be created on mysql (phil-dev services up starts the servers): service "mysql" is not running',
            'The database phil_test_x could not be created on postgresql (phil-dev services up starts the servers): down',
        ], new TestDatabases($runner, '/work')->create('phil_test_x', ['postgresql', 'mysql', 'postgresql']));
        self::assertCount(3, $runner->runs);
    }
}
