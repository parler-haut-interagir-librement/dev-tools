<?php

declare(strict_types=1);

namespace Phil\DevTools\Command;

use Override;
use Phil\DevTools\Services\TestDatabases;
use Phil\DevTools\Services\TestServices;
use Phil\DevTools\Testing\HttpRecording;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'services', description: 'Starts, stops and points the tests at MySQL 8, PostgreSQL 17, Gotenberg 9 and Valkey 9', help: <<<'TXT'
    up    starts the servers of resources/compose.yaml, waits until they are healthy, and creates the database
          of this checkout;
    down  stops them, leaving nothing behind;
    env   prints the variables the integration tests read, as shell exports; --permanent prints the URLs
          to keep in a shell profile, which name phil_test itself;
    test  creates the database of this checkout, then runs the Integration suite with those variables;
    record runs it with SYMFONY_HTTP_RECORDER=record as well, rewriting the HAR files of the tests marked
          #[UseRecord] from the real services.

    PHIL_TEST_MYSQL_URL, PHIL_TEST_POSTGRESQL_URL, PHIL_GOTENBERG_URL and PHIL_TEST_VALKEY_URL point at the
    servers on their ports — 13306, 15432, 3011 and 16379, moved by PHIL_DEV_MYSQL_PORT,
    PHIL_DEV_POSTGRESQL_PORT, PHIL_DEV_GOTENBERG_PORT and PHIL_DEV_VALKEY_PORT —, unless they are already set.
    MySQL and PostgreSQL are given the database of the checkout, phil_test_ followed by the name and a hash of
    its root, so that the worktrees of a repository never share tables; it is created on the server whose URL
    is not already set. A permanent URL, one that names phil_test itself, is given the database of the checkout
    as well, created the same way; a URL that names another database is kept as set. PHIL_TEST_VALKEY_URL names
    database 15.

    The servers restart with Docker, until services down: the permanent URLs keep pointing at them. Their data
    lives in tmpfs, so a restarted server is empty; the tests' account of MySQL may create the databases
    phil_test_*, which a test bootstrap creates when they are missing.
    TXT)]
final class ServicesCommand extends WorkspaceCommand
{
    /** @var list<string> */
    private const array ACTIONS = ['up', 'down', 'env', 'test', 'record'];

    #[Override]
    protected function configure(): void
    {
        $this
            ->addArgument('action', InputArgument::REQUIRED, 'up, down, env, test or record')
            ->addArgument('arguments', InputArgument::IS_ARRAY, 'For test and record: more arguments for PHPUnit, after --')
            ->addOption('permanent', null, InputOption::VALUE_NONE, 'For env: the URLs to keep in a shell profile, naming phil_test');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $action = $input->getArgument('action');
        $root = $this->root();

        if (!\is_string($action) || !\in_array($action, self::ACTIONS, true)) {
            $output->writeln(\sprintf('The action is one of %s.', implode(', ', self::ACTIONS)));

            return self::INVALID;
        }

        $compose = ['docker', 'compose', '--file', TestServices::composeFile(), '--project-name', TestServices::PROJECT];
        $database = TestServices::database((string) realpath($root));

        if ('down' === $action) {
            return $this->runner->run([...$compose, 'down', '--volumes'], $root)->exitCode;
        }

        if ('env' === $action) {
            return $this->printEnvironment($output, true === $input->getOption('permanent') ? TestServices::DATABASE : $database);
        }

        if ('up' === $action) {
            $up = $this->runner->run([...$compose, 'up', '--detach', '--wait'], $root)->exitCode;

            return self::SUCCESS === $up ? $this->createDatabase($output, $root, $database) : $up;
        }

        if (self::SUCCESS !== $this->createDatabase($output, $root, $database)) {
            return self::FAILURE;
        }

        /** @var list<string> $arguments */
        $arguments = $input->getArgument('arguments');
        $recording = 'record' === $action ? [HttpRecording::MODE_VARIABLE => 'record'] : [];

        return $this->runner->run([$root.'/vendor/bin/phpunit', '--testsuite=Integration', ...$arguments], $root, [...$this->testEnvironment(), ...TestServices::environment(null, $database), ...$recording])->exitCode;
    }

    /**
     * Creates the database of the checkout on MySQL and PostgreSQL, unless their URL names another: a URL set by hand
     * names a database of its own, on a server these containers may not be.
     */
    private function createDatabase(OutputInterface $output, string $root, string $database): int
    {
        $servers = [];

        foreach (TestServices::SQL_SERVERS as $variable => $server) {
            $url = getenv($variable);

            if (!\is_string($url) || '' === $url || TestServices::isPermanent($url)) {
                $servers[] = $server;
            }
        }

        $failures = new TestDatabases($this->runner, $root)->create($database, $servers);

        foreach ($failures as $failure) {
            $output->writeln($failure);
        }

        return [] === $failures ? self::SUCCESS : self::FAILURE;
    }

    private function printEnvironment(OutputInterface $output, string $database): int
    {
        foreach (TestServices::environment(null, $database) as $name => $value) {
            $output->writeln(\sprintf("export %s='%s'", $name, str_replace("'", "'\\''", $value)));
        }

        return self::SUCCESS;
    }
}
