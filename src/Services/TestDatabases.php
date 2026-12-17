<?php

declare(strict_types=1);

namespace Phil\DevTools\Services;

use Phil\DevTools\Process\ProcessRunner;

/**
 * Creates databases on the MySQL and PostgreSQL servers of the compose file, from inside their containers: the root
 * account of MySQL creates the database and lets the tests' account create its own `phil_test_*` databases, which
 * a test bootstrap gives each ParaTest process.
 */
final readonly class TestDatabases
{
    public function __construct(private ProcessRunner $runner, private string $directory)
    {
    }

    /**
     * Creates `$database` on each of `$servers`, `mysql` or `postgresql`; a database that already exists is kept.
     *
     * @param list<string> $servers
     *
     * @return list<string> what failed, by server
     */
    public function create(string $database, array $servers): array
    {
        $compose = ['docker', 'compose', '--file', TestServices::composeFile(), '--project-name', TestServices::PROJECT];
        $failures = [];

        foreach ($servers as $server) {
            // The names of databases TestServices makes hold only letters, digits and underscores: no quoting to escape.
            $created = 'mysql' === $server
                ? $this->runner->capture([...$compose, 'exec', '-T', 'mysql', 'mysql', '-uroot', '-pphil', '-e', \sprintf('CREATE DATABASE IF NOT EXISTS `%s`; %s', $database, TestServices::MYSQL_GRANT)], $this->directory, withErrors: true)
                : $this->runner->capture([...$compose, 'exec', '-T', 'postgresql', 'psql', '-U', 'phil', '-d', TestServices::DATABASE, '-c', \sprintf('CREATE DATABASE "%s"', $database)], $this->directory, withErrors: true);

            if (!$created->successful() && !str_contains($created->output, 'already exists')) {
                $failures[] = \sprintf('The database %s could not be created on %s (phil-dev services up starts the servers): %s', $database, $server, trim($created->output));
            }
        }

        return $failures;
    }
}
