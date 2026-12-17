# Real servers

The integration tests of a package run against real servers when their URL is in the environment, and are skipped
otherwise, so that `composer test` and `phil-dev check-packages` pass on a machine without them.

```sh
vendor/bin/phil-dev services up
eval "$(vendor/bin/phil-dev services env)"
composer test:services
vendor/bin/phil-dev services down
```

`resources/compose.yaml` holds the servers, under the project name `phil-dev-tools`, bound to 127.0.0.1, with their data
in tmpfs: they start empty and leave nothing behind. They restart with Docker until `services down`.

| Server | Image | Port | Variable | Value from `services env` |
|---|---|---|---|---|
| MySQL 8 | `mysql:8.4` | 13306 (`PHIL_DEV_MYSQL_PORT`) | `PHIL_TEST_MYSQL_URL` | `mysql://phil:phil@127.0.0.1:13306/<database>?serverVersion=8.4` |
| PostgreSQL 17 | `postgres:17-alpine` | 15432 (`PHIL_DEV_POSTGRESQL_PORT`) | `PHIL_TEST_POSTGRESQL_URL` | `postgresql://phil:phil@127.0.0.1:15432/<database>?serverVersion=17` |
| Gotenberg 9 | `gotenberg/gotenberg:9` | 3011 (`PHIL_DEV_GOTENBERG_PORT`) | `PHIL_GOTENBERG_URL` | `http://127.0.0.1:3011` |
| Valkey 9 | `valkey/valkey:9-alpine` | 16379 (`PHIL_DEV_VALKEY_PORT`) | `PHIL_TEST_VALKEY_URL` | `redis://127.0.0.1:16379/15` |

Port 3999 stays free: a Mercure hub used by tests listens there. A variable already set is kept.

## One database per checkout

`<database>` belongs to the checkout: `phil_test_`, the name of its root directory and a hash of its path, such as
`phil_test_phil_wt_topic_1a2b3c4d`. Two worktrees of one repository run their integration tests side by side without
sharing a table. `services up` creates it on MySQL and PostgreSQL once the servers are healthy, and `services test` and
`services record` create it before running; run from another worktree, they create that worktree's own. A
server whose variable is already set gets nothing: a URL set by hand names its database. The databases go with the
servers' tmpfs at `services down`. Valkey keeps database 15 for every checkout.

## Permanent URLs

`services env --permanent` prints the URLs to keep in a shell profile, once for every checkout: they name `phil_test`
itself, on the fixed ports of the servers.

```sh
export PHIL_TEST_MYSQL_URL='mysql://phil:phil@127.0.0.1:13306/phil_test?serverVersion=8.4'
export PHIL_TEST_POSTGRESQL_URL='postgresql://phil:phil@127.0.0.1:15432/phil_test?serverVersion=17'
```

A permanent URL is never used as it is by the commands that run tests: `services test` and `services record` give it
the database of the checkout, created as above, and `check-packages` the database of each package. A URL that names
another database is passed on as set.

The tests' account of MySQL may create the databases `phil_test_` and a suffix: the image grants it to `phil` when the
server starts, from `resources/services/mysql/grants.sql`, and `services up` grants it again to a server started
before. On PostgreSQL, `phil` owns the server. A test bootstrap can then give each ParaTest process a database of its
own, created when it is missing, since a restarted server is empty.

## One database per package

The integration tests of the packages of a monorepo create, fill and drop tables of the same names. Run at once on one
database, they drop each other's tables in the middle of a test. With a permanent URL, `check-packages` gives the copy
of each package a database of its own, `phil_test_`, the package's name and a hash of the package and the root, such as
`phil_test_audit_bundle_1a2b3c4d`, created on the servers of `services` before its tests. A database that cannot be
created fails the package, its tests not run.

Valkey runs without persistence, neither snapshot nor append-only file. `PHIL_TEST_VALKEY_URL` is a DSN in the
`redis://host:port/database` form that Valkey clients read, and names database 15: a test may empty the database it is
given, and the others stay free for a package's own needs.

The file also holds `frankenphp` (`dunglas/frankenphp:1-php8.5`, port 8090, moved by `PHIL_DEV_FRANKENPHP_PORT`), under
the `bench` profile: `services up` leaves it out, and `phil-dev bench:worker` starts it with the worker script of a
package; see [Benchmarks](benchmarks.md#worker-mode). `frankenphp-ext`, under the `bench-ext` profile, is the same
server on the `bench-ext` image, with PHP extensions, built on demand by `phil-dev bench:worker --ext`; see
[Benchmarks](benchmarks.md#with-a-php-extension).

## In a test

```php
$url = ServiceUrl::first('PHIL_EXAMPLE_TEST_DATABASE_URL', 'PHIL_TEST_POSTGRESQL_URL')
    ?? self::markTestSkipped('No PostgreSQL to test against.');
```

A package that needs a variable of its own — a database of its own, a timestamp authority — names it first, falls back
on the shared one, and documents it in its `doc/testing.md`.

The databases are tested against the containers only. The HTTP services — Gotenberg, a model provider, a geolocation
database — are recorded once against the containers or the real service and replayed offline: see
[HTTP recordings](http-recordings.md).
