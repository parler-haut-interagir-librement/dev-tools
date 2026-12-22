# Benchmarks

`phil-dev bench` measures the subjects of the `*Bench.php` files with phil/bench, which the root requires, or keeps
apart in `vendor-bin/bench`: `vendor/bin/phil-bench` is taken first. It searches the `tests/` directory of the package,
or of each member of a monorepo. `PHIL_DEV_PACKAGES` narrows the members, a path after `--` replaces them, and the
options after `--` are those of `phil-bench run`: `composer bench -- --format=json tests/Benchmark`.

The root requires it, `composer require --dev phil/bench`, so that PHPStan knows the attributes of the benchmarks; the
command fails where it is missing.

| Script | What it runs |
|---|---|
| `composer bench` | The benchmarks. |
| `composer bench:baseline` | The benchmarks, stored as the baseline of this machine. |
| `composer bench:compare` | The benchmarks against the baseline, failing above the threshold. |
| `composer bench:worker` | A page served by FrankenPHP in worker mode; `-- --ext` on the image with PHP extensions. |

None of them is a gate: a timing depends on the machine and on what else runs on it.

## Regressions against a baseline

`phil-dev bench --baseline` stores the run in `var/bench/`. A timing belongs to the machine that measured it, so the
baseline stays on it, made on the commit the comparison starts from, such as the base of a branch. A run of some
packages replaces their subjects and keeps the others.

`phil-dev bench --compare` runs again against that baseline. It fails when a subject sends more SQL queries, or when
both are true of its times: the Mann-Whitney test tells them from the noise, and their mode is slower than the
baseline's by more than the threshold: `--threshold`, else the root's `bench.threshold`, else 5 %, the tolerance
of phil/bench itself. Its documentation says what the test proves.

```php
'bench' => ['threshold' => 15],
```

## From PHPBench

phil/bench refuses the annotations of PHPBench. `BenchAnnotationToAttributeRector`, in the shared Rector configuration,
writes them as attributes in the classes named `*Bench`: `composer rector:fix` turns `@Revs(1000)` into `#[Revs(1000)]`
and `@Groups({"ddd", "doctrine"})` into `#[Groups('ddd', 'doctrine')]`. An annotation without an equal stays for you to
decide: a list of revolutions, `@OutputTimeUnit`, `@Assert`. Then remove `phpbench.json` and `vendor-bin/phpbench`, and
make a new baseline: the two tools do not measure the same memory, and phil/bench turns Xdebug off, which PHPBench leaves
on. Without Xdebug, their times agree; with it, those of PHPBench can be three times longer.

## Worker mode

A package that runs under FrankenPHP in worker mode — a bundle whose services must reset between requests, a
library that keeps a cache in memory — measures a page served by a worker that lives across requests. It declares a
worker script, a front controller that loops on `frankenphp_handle_request()`:

```php
'bench' => [
    'worker' => ['script' => 'tests/Bench/worker.php', 'requests' => 1000, 'warmup' => 50],
],
```

```php
<?php

declare(strict_types=1);

require dirname(__DIR__, 2).'/vendor/autoload.php';

$kernel = new Phil\Example\Tests\Bench\BenchKernel();

while (frankenphp_handle_request(static function () use ($kernel): void {
    echo $kernel->handle();
})) {
    gc_collect_cycles();
}
```

`phil-dev bench:worker [package]` starts the `frankenphp` service of `resources/compose.yaml` with the project
mounted at `/app`, serves the script from its own directory at `/<file name>`, sends `requests` requests after
`warmup` requests, one after the other, prints the requests per second and the 50th, 95th and 99th percentiles, then
stops the service. A request that does not answer 200 fails the run. The port is 8090, moved by
`PHIL_DEV_FRANKENPHP_PORT`; the service has the `bench` profile, so `phil-dev services up` leaves it out.

The root's other path repositories — a neighbouring monorepo whose packages the links of `vendor/` point to — are
mounted read-only where those links lead inside the container. A link that climbs out of `/app` stops at `/`, so a
directory is mounted at its path below the nearest directory it shares with the root: with the root at
`~/code/incubator` and `../public/packages/*` among its repositories, `~/code/public/packages` is
`/public/packages`. The mounts go to `var/phil-dev/bench/compose.neighbours.yaml`, a second Compose file. A repository
inside the root needs no mount; one whose place would hide a directory of the image, such as `/usr` or `/app`, is left
out with a note.

### With a PHP extension

An extension that may make a package faster is measured before it becomes an adapter: the package keeps its pure PHP
path, and the benchmark compares both. `--ext` serves the worker from the `frankenphp-ext` service instead, on the
`bench-ext` image of `resources/bench-ext/Dockerfile`:

| Part | Content |
|---|---|
| Base | FrankenPHP on Debian, with the thread-safe (ZTS) PHP 8.5 it runs |
| Extensions | intl and GD, with JPEG, PNG, WebP and AVIF, besides those of the base image |
| PIE | The extensions `PHIL_DEV_BENCH_EXT_PIE` names, separated by spaces, each as `pie install` takes it: a Composer package name with an optional constraint |
| Settings | Those of production: `php.ini-production`, assertions compiled out, OPcache on |

```sh
PHIL_DEV_BENCH_EXT_PIE="vendor/extension vendor/other:^1.2" vendor/bin/phil-dev bench:worker --ext --build
vendor/bin/phil-dev bench:worker --ext
```

The image is built on demand only: the first `--ext` builds it, and `--build` builds it again after
`PHIL_DEV_BENCH_EXT_PIE` changes. Without an extension it builds in a minute or two; an extension written in Rust or
C++ compiles for longer, so build it on a machine at rest. It never runs in the continuous integration of each commit,
and the tests stay on the pure PHP image of [the version matrix](version-matrix.md). The port and the variables are
those of the `frankenphp` service, which `--ext` replaces for the run; the service has the `bench-ext` profile.

Sequential requests measure what one visitor waits, which is what a change to a package moves; the throughput of many
visitors at once depends on the machine more than on the code.
