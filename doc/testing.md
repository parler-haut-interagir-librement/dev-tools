# Testing

## This package's tests

```sh
composer install
composer gates
```

`phil-dev` is checked by its own configurations: `phil-dev.php` at the root lists `src`, `tests`, `config` and
`bin/phil-dev`, and `init` wrote its thin files. The unit suite covers every class and command, with the processes
recorded instead of run, the programs of the `PATH` stood in by empty executables, and the built-in server of PHP
standing in for FrankenPHP; `merge-lot` runs with git itself on throwaway repositories, Composer stood in by a PHP
script; the skeleton and the files `init` writes are compared with the golden copies of `tests/Fixtures/`. The witnesses
of `tests/Witnesses/PhpStan` prove each forbidden call is reported, and Infection holds the code at 100 % of mutants
killed.

On the next PHP of the matrix:

```sh
php bin/phil-dev php next
php bin/phil-dev php next -- php bin/phil-dev infection
```

## Testing with the helpers

`Phil\DevTools\Testing\ServiceUrl::first()` reads the URL of a real server for an integration test skipped without one,
and `Phil\DevTools\Testing\HttpRecording` records and replays the exchanges of an HTTP service: see
[Real servers](services.md) and [HTTP recordings](http-recordings.md). `RouteSmokeTesting` requests every GET route
without a parameter of a test kernel: see [below](#route-smoke-test). A package that uses them requires
`phil/dev-tools` in `require-dev`, with `symfony/http-client` and `symfony/phpunit-bridge` for the recordings.
`FreePort` gives a browser suite the ports of its servers: see [below](#free-ports). `QueryBudget` holds a list page to
a number of queries: see [below](#query-budget).

## Free ports

A test that starts a server of its own — the web server of a browser suite, chromedriver — takes a port no process
listens on, never a fixed one, so that two suites, two checkouts or two packages checked at once never fight over it:

```php
use Phil\DevTools\Testing\FreePort;

$port = FreePort::fromEnvironment(FreePort::SERVER_VARIABLE);       // PHIL_DEV_BROWSER_PORT
$driverPort = FreePort::fromEnvironment(FreePort::DRIVER_VARIABLE); // PHIL_DEV_DRIVER_PORT
```

- `fromEnvironment()` returns the port the variable holds, from 1 to 65535, and refuses any other value; without the
  variable, or with an empty one, it asks the system for a free port. `check-packages` sets both variables for each
  package to ports it found free.
- `pick()` asks the system for a free port on a host, `127.0.0.1` by default: it binds port 0 and closes the probe.
  `several(2)` returns ports that are all different, each probe kept open until the last port is given.
- Another process may take the port between the probe and the server's start; the suite then sees a server that does
  not start.
- Under ParaTest, each process picks its own ports: a port set in the environment would be shared by every process.

## Route smoke test

`Phil\DevTools\Testing\RouteSmokeTesting` is a trait for a `WebTestCase`: every GET route without a parameter of the
test kernel is requested, and fails the test when it answers a server error (a status of 500 or more). A bundle uses it
on the small application it boots for its functional tests, an application on its own kernel:

```php
use Phil\DevTools\Testing\RouteSmokeTesting;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class RouteSmokeTest extends WebTestCase
{
    use RouteSmokeTesting;

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    /**
     * @return list<array<string, string>>
     */
    protected static function smokeRouteParameters(): array
    {
        return [['_locale' => 'fr'], ['_locale' => 'en']];
    }
}
```

A route is requested when it accepts GET, or any method, and every parameter it has no default for is supplied by a set
of `smokeRouteParameters()`: once with no parameter, or once per set that supplies them all and whose values meet the
requirements of the route. A route whose name starts with a prefix of `smokeRouteExclusions()` is left out; by default
`_`, the profiler, the toolbar and the error pages. Each path is requested once, by a test named `GET <path>`, and a
kernel with nothing to request is an error rather than an empty pass.

`Phil\DevTools\Testing\SmokeRoutes::from()` makes that list from a route collection and a URL generator, for a test
that requests the routes another way. The trait needs `symfony/framework-bundle` and `symfony/browser-kit`, and
`SmokeRoutes` needs `symfony/routing`, all three in the `require-dev` of the package that uses them.

## Query budget

`Phil\DevTools\Testing\QueryBudget` is a trait for a `KernelTestCase`: it counts the statements an action sends to the
database, and fails the test when they go over a budget. A bundle that serves a list has one on its list page, so that a
query per row — the N+1 — never comes back. The test kernel adds the DBAL middleware that counts, on every connection:

```php
use Phil\DevTools\Testing\Query\QueryCountingMiddleware;

private function configureContainer(ContainerConfigurator $container): void
{
    // …
    QueryCountingMiddleware::register($container);
}
```

The test then stores more rows than the budget, and asks for the page:

```php
use Phil\DevTools\Testing\QueryBudget;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ArticleListQueriesTest extends WebTestCase
{
    use QueryBudget;

    public function testTheListReadsItsArticlesInTwoQueries(): void
    {
        $client = self::createClient();
        $this->storeArticles(5);

        $this->assertQueryBudget(2, static fn () => $client->request('GET', '/articles'));

        self::assertSelectorCount(5, 'article');
    }
}
```

- With no more rows than the budget, one query per row stays under it, and the test proves nothing.
- The failure lists the shape of each query with its count, the most repeated first. A shape is the SQL without its
  values, its spacing and the length of its `IN` lists, so the query of an N+1 is the first line:

  ```text
  7 queries for a budget of 2:
     5 × SELECT t0.id AS id_1, t0.name AS name_2 FROM author t0 WHERE t0.id = ?
     1 × SELECT count(a0_.id) AS sclr_0 FROM article a0_
     1 × SELECT a0_.id AS id_0, a0_.title AS title_1 FROM article a0_ LIMIT ?
  ```

- A prepared statement counts at each execution, and a write counts as a read does. The start and the end of a
  transaction do not count.
- An action that sends no query fails, rather than pass on a connection nobody counts.
- `assertQueryBudget()` returns what the action returns. A client that restarts the kernel before its request is
  counted too.
- Entities the test wrote stay in the entity manager, which then reads an association without a query: clear it before
  the action when the client keeps the same kernel.

The trait needs `doctrine/dbal`, `symfony/framework-bundle` and `symfony/dependency-injection` in the `require-dev` of
the package that uses it.

### Reading a list with Doctrine

- A query never loads two collections by join: the rows of one are multiplied by those of the other. Load the second
  one in a query of its own, on the identifiers of the first.
- `setMaxResults()` never goes on a query that loads a collection by join: the limit counts the joined rows, not the
  entities, and cuts a collection short. Read the identifiers of the page first, then their collections with `IN`, or
  use the `Paginator` of the ORM.
- A page that only reads sets `Query::HINT_READ_ONLY` on its query: the entities it loads are left out of the changes a
  `flush()` looks for. A change made to one of them is then never saved, so a repository method the write side also
  calls does not set it.
- `#[ORM\Entity(readOnly: true)]` goes on an entity written once and never changed: a reference table, a journal. It can
  still be persisted and removed.
