<?php

declare(strict_types=1);

namespace Phil\DevTools\Services;

use Phil\DevTools\DevTools;

/**
 * The real servers of `resources/compose.yaml` and the environment variables the integration tests read to reach them.
 *
 * | Variable | Server | Default from `phil-dev services env` |
 * |---|---|---|
 * | `PHIL_TEST_MYSQL_URL` | MySQL 8 | `mysql://phil:phil@127.0.0.1:13306/<database>?serverVersion=8.4` |
 * | `PHIL_TEST_POSTGRESQL_URL` | PostgreSQL 17 | `postgresql://phil:phil@127.0.0.1:15432/<database>?serverVersion=17` |
 * | `PHIL_GOTENBERG_URL` | Gotenberg 9 | `http://127.0.0.1:3011` |
 * | `PHIL_TEST_VALKEY_URL` | Valkey 9 | `redis://127.0.0.1:16379/15` |
 *
 * `<database>` is the checkout's own, from database(): two worktrees running their integration tests side by side
 * never share tables. The permanent URLs, those `phil-dev services env --permanent` prints to keep in a shell profile,
 * name `phil_test` itself: a command that runs tests replaces it by the database of its checkout or of its package.
 */
final class TestServices
{
    public const string PROJECT = 'phil-dev-tools';

    public const string MYSQL = 'PHIL_TEST_MYSQL_URL';

    public const string POSTGRESQL = 'PHIL_TEST_POSTGRESQL_URL';

    public const string GOTENBERG = 'PHIL_GOTENBERG_URL';

    public const string VALKEY = 'PHIL_TEST_VALKEY_URL';

    /** The database the compose file creates, which the servers start with. */
    public const string DATABASE = 'phil_test';

    /**
     * Lets the tests' account create the databases `phil_test_` and a suffix — of a checkout, a package, a ParaTest
     * process — on MySQL, where it owns only `phil_test` otherwise. On PostgreSQL, the account is the server's owner.
     */
    public const string MYSQL_GRANT = "GRANT ALL PRIVILEGES ON `phil\\_test\\_%`.* TO 'phil'@'%';";

    /** The database name of a URL: after the authority, before the query. */
    private const string URL_DATABASE = '~^([a-z][a-z0-9+]*://[^/?#]+/)([A-Za-z0-9_]+)(.*)$~sD';

    /** The SQL servers of the compose file, by the variable of their URL. */
    public const array SQL_SERVERS = [self::MYSQL => 'mysql', self::POSTGRESQL => 'postgresql'];

    public static function composeFile(): string
    {
        return DevTools::resource('compose.yaml');
    }

    /**
     * The database of the checkout at `$root`: `phil_test_`, its directory's name and a hash of its path, such as
     * `phil_test_phil_wt_r116_topic_1a2b3c4d`, within the 63 characters of a PostgreSQL name.
     */
    public static function database(string $root): string
    {
        $name = trim(substr((string) preg_replace('/[^a-z0-9]+/', '_', strtolower(basename($root))), 0, 32), '_');

        return self::DATABASE.'_'.$name.'_'.substr(hash('sha256', $root), 0, 8);
    }

    /**
     * The database of a package checked on its own from the checkout at `$root`, such as `phil_test_audit_bundle_1a2b3c4d`
     * for `phil/audit-bundle`: two packages, or one package checked from two checkouts at once, never share tables.
     */
    public static function packageDatabase(string $root, string $package): string
    {
        $name = trim(substr((string) preg_replace('/[^a-z0-9]+/', '_', strtolower(basename($package))), 0, 32), '_');

        return self::DATABASE.'_'.$name.'_'.substr(hash('sha256', $root."\0".$package), 0, 8);
    }

    /**
     * Whether `$url` is a permanent URL: one that names `phil_test` itself, which a run replaces by a database of its own.
     */
    public static function isPermanent(string $url): bool
    {
        return 1 === preg_match(self::URL_DATABASE, $url, $parts) && self::DATABASE === $parts[2];
    }

    /**
     * `$url` naming `$database` instead of its own database; unchanged when it names none.
     */
    public static function withDatabase(string $url, string $database): string
    {
        return 1 === preg_match(self::URL_DATABASE, $url, $parts) ? $parts[1].$database.$parts[3] : $url;
    }

    /**
     * The variables of the tests, each from the environment when it is set, else pointing at the servers of the compose
     * file on their ports, MySQL and PostgreSQL at `$database`. A permanent URL is given `$database` too.
     *
     * @param array<string, string> $environment the environment to read, `getenv()` by default
     *
     * @return array<string, string>
     */
    public static function environment(?array $environment = null, string $database = self::DATABASE): array
    {
        $environment ??= getenv();
        $port = static fn (string $variable, string $default): string => $environment[$variable] ?? $default;

        $defaults = [
            self::MYSQL => 'mysql://phil:phil@127.0.0.1:'.$port('PHIL_DEV_MYSQL_PORT', '13306').'/'.$database.'?serverVersion=8.4',
            self::POSTGRESQL => 'postgresql://phil:phil@127.0.0.1:'.$port('PHIL_DEV_POSTGRESQL_PORT', '15432').'/'.$database.'?serverVersion=17',
            self::GOTENBERG => 'http://127.0.0.1:'.$port('PHIL_DEV_GOTENBERG_PORT', '3011'),
            self::VALKEY => 'redis://127.0.0.1:'.$port('PHIL_DEV_VALKEY_PORT', '16379').'/15',
        ];

        $variables = [];

        foreach ($defaults as $name => $default) {
            $value = $environment[$name] ?? '';
            $variables[$name] = match (true) {
                '' === $value => $default,
                isset(self::SQL_SERVERS[$name]) && self::isPermanent($value) => self::withDatabase($value, $database),
                default => $value,
            };
        }

        return $variables;
    }
}
