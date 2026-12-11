<?php

declare(strict_types=1);

namespace Phil\DevTools\Command;

use Override;
use Phil\DevTools\Services\TestServices;
use Phil\DevTools\Testing\HttpRecording;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'services', description: 'Starts, stops and points the tests at MySQL 8, PostgreSQL 17, Gotenberg 9 and Valkey 9', help: <<<'TXT'
    up    starts the servers of resources/compose.yaml, waits until they are healthy, and creates the database
          of this checkout;
    down  stops them, leaving nothing behind;
    env   prints the variables the integration tests read, as shell exports;
    test  creates the database of this checkout, then runs the Integration suite with those variables;
    record runs it with SYMFONY_HTTP_RECORDER=record as well, rewriting the HAR files of the tests marked
          #[UseRecord] from the real services.

    PHIL_TEST_MYSQL_URL, PHIL_TEST_POSTGRESQL_URL, PHIL_GOTENBERG_URL and PHIL_TEST_VALKEY_URL point at the
    servers on their ports — 13306, 15432, 3011 and 16379, moved by PHIL_DEV_MYSQL_PORT,
    PHIL_DEV_POSTGRESQL_PORT, PHIL_DEV_GOTENBERG_PORT and PHIL_DEV_VALKEY_PORT —, unless they are already set.
    MySQL and PostgreSQL are given the database of the checkout, phil_test_ followed by the name and a hash of
    its root, so that the worktrees of a repository never share tables; it is created on the server whose URL
    is not already set. PHIL_TEST_VALKEY_URL names database 15.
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
            ->addArgument('arguments', InputArgument::IS_ARRAY, 'For test and record: more arguments for PHPUnit, after --');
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
            return $this->printEnvironment($output, $database);
        }

        if ('up' === $action) {
            $up = $this->runner->run([...$compose, 'up', '--detach', '--wait'], $root)->exitCode;

            return self::SUCCESS === $up ? $this->createDatabase($output, $compose, $root, $database) : $up;
        }

        if (self::SUCCESS !== $this->createDatabase($output, $compose, $root, $database)) {
            return self::FAILURE;
        }

        /** @var list<string> $arguments */
        $arguments = $input->getArgument('arguments');
        $recording = 'record' === $action ? [HttpRecording::MODE_VARIABLE => 'record'] : [];

        return $this->runner->run([$root.'/vendor/bin/phpunit', '--testsuite=Integration', ...$arguments], $root, [...$this->testEnvironment(), ...TestServices::environment(null, $database), ...$recording])->exitCode;
    }

    /**
     * Creates the database of the checkout on MySQL and PostgreSQL, unless their URL is already set: a URL set by
     * hand names a database of its own, on a server these containers may not be.
     *
     * @param non-empty-list<string> $compose
     */
    private function createDatabase(OutputInterface $output, array $compose, string $root, string $database): int
    {
        $status = self::SUCCESS;

        foreach (TestServices::SQL_SERVERS as $variable => $service) {
            if (!\in_array(getenv($variable), [false, ''], true)) {
                continue;
            }

            // The names of databases database() makes hold only letters, digits and underscores: no quoting to escape.
            $created = 'mysql' === $service
                ? $this->runner->capture([...$compose, 'exec', '-T', 'mysql', 'mysql', '-uroot', '-pphil', '-e', \sprintf("CREATE DATABASE IF NOT EXISTS `%1\$s`; GRANT ALL PRIVILEGES ON `%1\$s`.* TO 'phil'@'%%';", $database)], $root, withErrors: true)
                : $this->runner->capture([...$compose, 'exec', '-T', 'postgresql', 'psql', '-U', 'phil', '-d', TestServices::DATABASE, '-c', \sprintf('CREATE DATABASE "%s"', $database)], $root, withErrors: true);

            if (!$created->successful() && !str_contains($created->output, 'already exists')) {
                $output->writeln(\sprintf('The database %s could not be created on %s (phil-dev services up starts the servers): %s', $database, $service, trim($created->output)));
                $status = self::FAILURE;
            }
        }

        return $status;
    }

    private function printEnvironment(OutputInterface $output, string $database): int
    {
        foreach (TestServices::environment(null, $database) as $name => $value) {
            $output->writeln(\sprintf("export %s='%s'", $name, str_replace("'", "'\\''", $value)));
        }

        return self::SUCCESS;
    }
}
