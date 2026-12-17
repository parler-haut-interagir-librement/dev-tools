<?php

declare(strict_types=1);

namespace Phil\DevTools\Tests\Unit\Command;

use Closure;
use Phil\DevTools\Command\ServicesCommand;
use Phil\DevTools\Process\ProcessResult;
use Phil\DevTools\Services\TestServices;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ServicesCommand::class)]
final class ServicesCommandTest extends CommandTestCase
{
    public function testUpCreatesTheDatabaseOfTheCheckout(): void
    {
        $root = $this->temporaryDirectory();
        $compose = 'docker compose --file '.TestServices::composeFile().' --project-name phil-dev-tools';
        $database = TestServices::database($root);

        self::assertSame(0, $this->withoutDatabaseUrls(fn (): int => $this->tester($root, 'services')->execute(['action' => 'up'])));
        self::assertSame([
            $compose.' up --detach --wait',
            $compose.' exec -T mysql mysql -uroot -pphil -e CREATE DATABASE IF NOT EXISTS `'.$database.'`; '.TestServices::MYSQL_GRANT,
            $compose.' exec -T postgresql psql -U phil -d phil_test -c CREATE DATABASE "'.$database.'"',
        ], $this->runner->commands());
        self::assertSame([false, true, true], array_column($this->runner->runs, 'capture'));
        self::assertSame([false, true, true], array_column($this->runner->runs, 'withErrors'));
        self::assertSame([$root, $root, $root], array_column($this->runner->runs, 'directory'));
    }

    public function testUpFails(): void
    {
        $root = $this->temporaryDirectory();

        self::assertSame(2, $this->tester($root, 'services', [new ProcessResult(2)])->execute(['action' => 'up']));
        self::assertCount(1, $this->runner->runs);
    }

    public function testDown(): void
    {
        $root = $this->temporaryDirectory();

        self::assertSame(0, $this->tester($root, 'services')->execute(['action' => 'down']));
        self::assertSame(['docker compose --file '.TestServices::composeFile().' --project-name phil-dev-tools down --volumes'], $this->runner->commands());
        self::assertSame($root, $this->runner->runs[0]['directory']);
    }

    public function testADatabaseThatAlreadyExists(): void
    {
        $root = $this->temporaryDirectory();
        $results = [new ProcessResult(0), new ProcessResult(0), new ProcessResult(1, 'ERROR:  database "x" already exists')];

        $tester = $this->tester($root, 'services', $results);

        self::assertSame(0, $this->withoutDatabaseUrls(static fn (): int => $tester->execute(['action' => 'up'])));
        self::assertSame('', $tester->getDisplay());
    }

    public function testTheServersAreNotUp(): void
    {
        $root = $this->temporaryDirectory();
        $database = TestServices::database($root);
        $results = [new ProcessResult(1, "service \"mysql\" is not running\n"), new ProcessResult(0)];
        $tester = $this->tester($root, 'services', $results);

        self::assertSame(1, $this->withoutDatabaseUrls(static fn (): int => $tester->execute(['action' => 'test'])));
        self::assertSame('The database '.$database.' could not be created on mysql (phil-dev services up starts the servers): service "mysql" is not running'."\n", $tester->getDisplay());
        self::assertCount(2, $this->runner->runs);
    }

    public function testAUrlSetByHandCreatesNoDatabase(): void
    {
        $root = $this->temporaryDirectory();
        $tester = $this->tester($root, 'services');

        $this->withEnvironment('PHIL_TEST_MYSQL_URL', 'mysql://elsewhere/db', fn (): int => $this->withEnvironment('PHIL_TEST_POSTGRESQL_URL', 'postgresql://elsewhere/db', static fn (): int => $tester->execute(['action' => 'test'])));

        self::assertSame([$root.'/vendor/bin/phpunit --testsuite=Integration'], $this->runner->commands());
    }

    public function testOnlyTheServerWithoutAUrlGetsTheDatabase(): void
    {
        $root = $this->temporaryDirectory();
        $tester = $this->tester($root, 'services');

        $this->withEnvironment('PHIL_TEST_MYSQL_URL', 'mysql://elsewhere/db', fn (): int => $this->withEnvironment('PHIL_TEST_POSTGRESQL_URL', '', static fn (): int => $tester->execute(['action' => 'test'])));

        self::assertCount(2, $this->runner->runs);
        self::assertStringContainsString(' exec -T postgresql psql ', $this->runner->commands()[0]);
    }

    public function testAPermanentUrlIsGivenTheDatabaseOfTheCheckout(): void
    {
        $root = $this->temporaryDirectory();
        $database = TestServices::database($root);
        $tester = $this->tester($root, 'services');

        $this->withEnvironment('PHIL_TEST_MYSQL_URL', 'mysql://phil:phil@127.0.0.1:13306/phil_test?serverVersion=8.4', fn (): int => $this->withEnvironment('PHIL_TEST_POSTGRESQL_URL', 'postgresql://elsewhere/db', static fn (): int => $tester->execute(['action' => 'test'])));

        self::assertCount(2, $this->runner->runs);
        self::assertStringContainsString(' exec -T mysql mysql ', $this->runner->commands()[0]);
        self::assertSame('mysql://phil:phil@127.0.0.1:13306/'.$database.'?serverVersion=8.4', $this->runner->runs[1]['environment']['PHIL_TEST_MYSQL_URL']);
        self::assertSame('postgresql://elsewhere/db', $this->runner->runs[1]['environment']['PHIL_TEST_POSTGRESQL_URL']);
    }

    public function testEnvPrintsThePermanentUrls(): void
    {
        $root = $this->temporaryDirectory();
        $tester = $this->tester($root, 'services');

        $this->withoutDatabaseUrls(static fn (): int => $tester->execute(['action' => 'env', '--permanent' => true]));

        self::assertStringContainsString("export PHIL_TEST_MYSQL_URL='mysql://phil:phil@127.0.0.1:13306/phil_test?serverVersion=8.4'\n", $tester->getDisplay());
        self::assertStringContainsString("export PHIL_TEST_POSTGRESQL_URL='postgresql://phil:phil@127.0.0.1:15432/phil_test?serverVersion=17'\n", $tester->getDisplay());
        self::assertSame([], $this->runner->runs);
    }

    public function testEnv(): void
    {
        $root = $this->temporaryDirectory();
        putenv("PHIL_GOTENBERG_URL=http://it's:1");

        try {
            $tester = $this->tester($root, 'services');
            $this->withoutDatabaseUrls(static fn (): int => $tester->execute(['action' => 'env']));
        } finally {
            putenv('PHIL_GOTENBERG_URL');
        }

        self::assertStringContainsString("export PHIL_TEST_MYSQL_URL='mysql://phil:phil@127.0.0.1:13306/".TestServices::database($root)."?serverVersion=8.4'", $tester->getDisplay());
        self::assertStringContainsString("export PHIL_GOTENBERG_URL='http://it'\\''s:1'", $tester->getDisplay());
        self::assertSame([], $this->runner->runs);
    }

    public function testTest(): void
    {
        $root = $this->temporaryDirectory();
        $tester = $this->tester($root, 'services');

        self::assertSame(0, $this->withoutDatabaseUrls(static fn (): int => $tester->execute(['action' => 'test', 'arguments' => ['--filter=Mysql', '--stop-on-failure']])));
        self::assertCount(3, $this->runner->runs);
        self::assertSame($root.'/vendor/bin/phpunit --testsuite=Integration --filter=Mysql --stop-on-failure', $this->runner->commands()[2]);
        self::assertSame(['TMPDIR' => $root.'/var/tmp', ...TestServices::environment(null, TestServices::database($root))], $this->runner->runs[2]['environment']);
    }

    public function testRecord(): void
    {
        $root = $this->temporaryDirectory();
        $tester = $this->tester($root, 'services');

        self::assertSame(0, $this->withoutDatabaseUrls(static fn (): int => $tester->execute(['action' => 'record', 'arguments' => ['--filter=Gotenberg', '--debug']])));
        self::assertSame($root.'/vendor/bin/phpunit --testsuite=Integration --filter=Gotenberg --debug', $this->runner->commands()[2]);
        self::assertSame(['TMPDIR' => $root.'/var/tmp', ...TestServices::environment(null, TestServices::database($root)), 'SYMFONY_HTTP_RECORDER' => 'record'], $this->runner->runs[2]['environment']);
    }

    /**
     * Runs `$test` with neither database URL set, as on a machine where only `phil-dev services` sets them.
     *
     * @param Closure(): int $test
     */
    private function withoutDatabaseUrls(Closure $test): int
    {
        return $this->withEnvironment('PHIL_TEST_MYSQL_URL', null, fn (): int => $this->withEnvironment('PHIL_TEST_POSTGRESQL_URL', null, $test));
    }

    public function testAnUnknownAction(): void
    {
        $tester = $this->tester($this->temporaryDirectory(), 'services');

        self::assertSame(2, $tester->execute(['action' => 'restart']));
        self::assertSame("The action is one of up, down, env, test, record.\n", $tester->getDisplay());
    }
}
