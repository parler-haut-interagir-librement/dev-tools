# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/dev-tools` will be documented in this file.

Updates follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles, and versions follow
[Semantic Versioning](https://semver.org/).

## Unreleased

The next version is 0.11.0-alpha.

### Added

- The shared Rector configuration takes the rules of `phil/rector`, which upgrade a project from one version of a PHIL
  package to the next, once the project requires it. See `doc/quality-gates.md`.

### Fixed

- `phil-dev merge-lot` also removes the temporary directories the tests of the worktree left under `/tmp`, once the
  worktree is removed. See `doc/workflow.md`.
- `phil-dev check-packages` removes the copy of a package when a step throws, and the copies left by a run that was
  killed. See `doc/commands.md`.

## 0.10.0-alpha - 2026-12-26

### Added

- `BenchAnnotationToAttributeRector`, in the shared Rector configuration: the annotations of PHPBench in the classes named
  `*Bench` become attributes of phil/bench, which refuses them. See `doc/benchmarks.md`.

### Changed

- **Break.** `phil-dev bench` runs phil/bench, in `vendor/` or in `vendor-bin/bench`, and no longer PHPBench: without
  phil/bench, the command fails and says what to install. The threshold of `--compare` is 5 % by default, it was 10. See
  `doc/benchmarks.md`.

### Removed

- `config/phpbench.json`, and the `phpbench.json` and `vendor-bin/phpbench` that `phil-dev init` wrote: PHPBench requires
  `doctrine/annotations`, which is abandoned.

## 0.9.0-alpha - 2026-12-22

### Added

- `SprintfLiteralStringExtension`: PHPStan keeps `literal-string` through `sprintf()` of a literal format and of literal
  strings or integers. See `doc/quality-gates.md`.
- `resources/phpstan/dbal.stub`, loaded with `phil.sqlLiteral`: the placeholders of the DBAL query builder, a quoted
  identifier and the SQL of a platform are `literal-string`. A project that kept its own `phpstan-dbal.stub` removes it.
- `phil-dev infection --changed` takes files and directories of source code after `--`, and keeps only the changed files
  they hold; the initial test run loads Xdebug when PHP loads no coverage driver and Xdebug is installed. See
  `doc/commands.md`.
- `hygiene.maxFileSize` in the root's `phil-dev.php`: `staged hygiene` refuses a staged file over that size; no limit by
  default. See `doc/commands.md`.
- `UtcInstantRule` (`phil.utcInstant`): an instant goes to the database as `datetime_utc_immutable`. The rule reports
  `Types::DATETIME_IMMUTABLE` and `Types::DATETIMETZ_IMMUTABLE`, the names `datetime_immutable` and
  `datetimetz_immutable` given to the methods of DBAL that take a type or held in an array (the `input` option of a
  Symfony form excepted), a `#[Column]` that names them, and a `#[Column]` without a type on a `\DateTimeImmutable` or
  `\DateTimeInterface` property. Behind the switch `phil.utcInstants`, off in `config/phpstan.neon`, on in this package;
  witness `UtcInstant.php`. See `doc/quality-gates.md`.
- `phil-dev utc:convert <table.column…> --from=<timezone>` rewrites the rows a column wrote as the wall time of a
  timezone as the same instants in UTC, for the packages that move to `datetime_utc_immutable`: a Doctrine URL of
  MySQL, MariaDB, PostgreSQL or SQLite from `--url` or `DATABASE_URL`, nothing written without `--force`, one
  transaction per column, no primary key needed, repeated and skipped wall times counted. Requires `ext-pdo`. See
  `doc/commands.md`.
- `QueryBudget`, a trait for a `KernelTestCase`: `assertQueryBudget()` fails when an action sends the database more
  queries than its budget, and lists them by shape, the most repeated first. `QueryCountingMiddleware::register()` adds
  the DBAL middleware that counts to a test kernel. `doc/testing.md` also gives the rules for reading a list with
  Doctrine: one collection by join at most, none under `setMaxResults()`, and the read-only hint.
- `ElapsedTimeRule` (`phil.elapsedTime`): hours, minutes or seconds given to `modify()` or to
  `DateInterval::createFromDateString()` are an hour off around a change of time; `add()` and `sub()` with an interval
  of the constructor are not. On for every project, tests excepted; witness `ElapsedTime.php`. See
  `doc/quality-gates.md`.
- `RegexEndAnchorRule` (`phil.regexEndAnchor`): a pattern anchored from `^` to `$` without the modifier `D` accepts a
  final line feed. Behind the switch `phil.regexEndAnchors`, off in `config/phpstan.neon`, on in this package; witness
  `RegexEndAnchor.php`. See `doc/quality-gates.md`.

### Changed

- `phil-dev bench` runs phil/bench where it is installed, in `vendor/` or in `vendor-bin/bench`, and keeps its options:
  the baseline goes to `var/bench`, and `--compare` fails on more SQL queries, or on a slowdown above the threshold that
  the Mann-Whitney test tells from the noise. A path after `--` replaces the `tests/` directories. Without phil/bench,
  PHPBench runs as before. See `doc/benchmarks.md`.
- `phil-dev test` starts ParaTest, or PHPUnit without it, with a `memory_limit` of 3 GB; the workers of ParaTest keep the
  one of `php.ini`. The suite of a monorepo of 80,000 tests ran out of 1 GB after its last test.
- `phil-dev witnesses` checks the witnesses of this package in a workspace that has none, instead of passing without
  checking anything, and fails when a witness directory holds no PHP file.
- `phil.doctrineMutableDate` also reports `datetime_utc` (`Types::DATETIME_UTC_MUTABLE`), the mutable UTC type, and
  proposes `Types::DATETIME_UTC_IMMUTABLE`.

### Fixed

- The shared Rector configuration skips `RemoveEmptyClassMethodRector` and `RemoveUnusedPublicMethodParameterRector` on
  the classes with `#[AsCommandHandler]` or `#[AsQueryHandler]`, whose message the bus passes whether they read it or not.
- `phil-dev merge-lot` removes the caches of the test kernels of the worktree after a rebase that moved the branch: a
  container compiled before it named templates and classes the new `main` had removed, and the tests failed.
- The names, versions, URLs and options this package reads refuse a final line feed, and a YAML key that ends with one is
  quoted.

## 0.8.0-alpha - 2026-12-18

### Added

- `phil-dev lsp` also checks each package with a functional test kernel, `tests/Functional/App/TestKernel.php`, every
  code blocking as for an application. The bundle is copied outside the repository, under the system's temporary
  directory, with FrameworkBundle in `require` and a `vendor/` whose autoloader loads the bundle from the copy, and a
  generated `.symfony-lsp.json` names the kernel in the `test` environment under the bundle's path (`LspBundleCopy`). A
  kernel that does not boot is checked again with `--source-only`, with a note. `PHIL_DEV_PACKAGES` narrows the packages
  checked. See `doc/quality-gates.md`.
- A Symfony AI Mate extension, through `extra.ai-mate` of `composer.json`: the tools `phil-dev-check-packages` and
  `phil-dev-check-docs` return the JSON report of their command, and `phil-dev-merge-lock` the state of the merge lock
  (`MergeLock::inspect()`). `symfony/ai-mate` is suggested, 1.0 beta or later. See `doc/commands.md`.
- `--format=json` on `check-packages`, `check-docs`, `check-config`, `check-catalogs`, `check-translations`,
  `lint-docs`, `audit`, `bc` and `merge-lot`: one JSON document on the standard output, one object per finding (package,
  file, line, rule, severity, message) and a summary, the exit code unchanged; the output of the commands they run goes
  to the error output. The summary of `merge-lot` gives the gates passed and failed with their duration, the lock and
  the merge commit. The text stays the default. See `doc/commands.md`.
- `phil-dev doctrine:audit`, and the `doctrine:audit` script `init` writes, run `doctrine:doctor:analyze` of
  `ahmed-bhs/doctrine-doctor` in each functional test application of the packages that require `doctrine/orm` or
  `doctrine/doctrine-bundle`, with Doctrine Doctor added to the bundles the kernel registers. The first run of a package
  writes its baseline, `tests/doctrine-doctor-baseline.json`, with the findings of all its kernels; the next runs fail on
  a finding it does not hold, from the severity `doctrine.fail_on` of the root's `phil-dev.php` up, `info` by default.
  `--generate-baseline` writes the baselines again, `doctrine.skip` leaves a kernel out and `'gates' => ['doctrine' =>
  false]` turns the script off. The findings name their files relative to the root of the workspace, so that a baseline
  matches in every checkout. See `doc/quality-gates.md`.
- `phil-dev merge-lot --processes=<n>` runs the tests of the gates with `n` ParaTest processes instead of one per core,
  through `PHIL_DEV_TEST_PROCESSES`, which `phil-dev test` now reads: a merge during the day leaves the machine to its
  user. See `doc/workflow.md`.
- The gitleaks workflow of a monorepo, `.github/workflows/gitleaks.yml` with its `.gitleaks.toml`, which
  `phil-dev split --security-files` copies to the root when they are missing: gitleaks 8.30.1, pinned by version and
  checked against the SHA-256 of its release, looks for secrets in the commits of each push to `main` and each pull
  request, `tests/` left out. See `doc/workflow.md`.
- Permanent test URLs: `phil-dev services env --permanent` prints the `PHIL_TEST_MYSQL_URL` and
  `PHIL_TEST_POSTGRESQL_URL` to keep in a shell profile, which name `phil_test` itself. `services test` and
  `services record` give a permanent URL the database of the checkout, and `check-packages` gives the copy of each
  package a database of its own, `phil_test_` with the package's name and a hash, created before its tests: two
  packages never drop each other's tables. The servers of `services` restart with Docker until `services down`. See
  `doc/services.md`.

### Security

- `phil-dev staged hygiene`, the first action of the `captainhook.json` that `init` writes, runs at every commit and
  refuses what the index adds of a conflict marker, anywhere, and outside `tests/` of a file of secrets by its name
  (`.env.local`, `*.pem`, `*.key`, `*.p12`, `*.pfx`, SSH keys), a new `.env` and a line holding a private key or a
  token in one of ten published formats. A finding names the file, the line and the kind of secret, never the secret.
  See `doc/commands.md`.
- `phil-dev new` refuses a directory, `--dir` or the default, that is absolute, climbs with `..`, or leads out of the
  root through a symbolic link, before writing anything: the lesson of the path traversal Copier 9.15.2 fixed.

- The development requirements of this repository on `symfony/browser-kit`, `symfony/http-client`,
  `symfony/http-foundation`, `symfony/http-kernel` and `symfony/routing` start at 8.2.2, and the lock installs Symfony
  8.2.2, which fixes the advisories `composer audit` reports against 8.2.0, such as CVE-2026-151737 of the HTTP
  client.

### Fixed

- The tests' account of MySQL may create the databases `phil_test_*`, granted when the server starts and again by
  `services up`: a test bootstrap that gives each ParaTest process its own database no longer falls back on a shared
  one, where the integration tests of several packages dropped each other's tables.
- `check-docs` takes `X-Hub-Signature-256` and `X-Hub-Signature`, GitHub's webhook headers, written as GitHub writes
  them, for no use of a forbidden term `Hub`.

## 0.7.0-alpha - 2026-12-15

### Added

- `phil-dev check-packages` fails a member of a monorepo when a constraint of the root's `require` or `require-dev`
  refuses its branch alias, such as `^0.8@dev` once the alias is `0.9.x-dev`: the root's require-dev left behind by
  `phil/ux-kit` at the release of 2026-12-11 went through. It reads carets, tildes, wildcards and comparisons
  (`BranchAlias`) and leaves to Composer a constraint it cannot read.

### Fixed

- The `Forbidden` layer that `phil-dev deptrac` generates is a `bool` collector: every class in a namespace, but those
  of the expressions in `must_not`, the expressions of the other layers joined into alternations of at most 8,000
  characters (`Exclusions::MAX_LENGTH`). The single expression of negative lookaheads it used to be grew
  with each layer, and PCRE no longer compiled it beyond about 38,000 characters, a thousand layers: Deptrac stopped
  on "Invalid regex pattern" as soon as one more package came into phil. An expression holding an alternation of its
  own no longer escapes the anchor at the start of the class name either.

## 0.6.0-alpha - 2026-12-11

### Changed

- `phil.sqlLiteral` accepts a case of `SortDirection`, which the ORM query builder's `orderBy()` takes, and a string
  put together, by concatenation, interpolation, `sprintf()` or `implode()`, from accepted parts and from the SQL
  Doctrine writes: the `getSQL()` of the DBAL query builder and the `getDQL()` of the ORM one, an identifier that
  `quoteIdentifier()` or `quoteSingleIdentifier()` of the connection or the platform quotes, the `getTableName()` and
  `getColumnName()` of `ClassMetadata`, and a `get…SQL()`, a `get…Expression()` or `modifyLimitQuery()` of
  `AbstractPlatform` given accepted arguments. A class string or an integer concatenated to a literal string no longer
  needs an `@var literal-string`. A table or a column read from the configuration still goes through a validator that
  returns a `literal-string`. See `doc/quality-gates.md`.
- `phil-dev fuzz` names every target after its package, in a single package as in a monorepo, so that a split
  repository keeps the names of its monorepo: the `merge-lock` target of `phil/dev-tools` is `dev-tools:merge-lock`,
  worked on under `var/phil-dev/fuzz/dev-tools/merge-lock/`. Its own name still designates it when a single package
  declares it.
- `phil-dev normalize` normalizes every `composer.json` in one PHP process, with the normalizer, the schema and the
  printer of composer-normalize, when `vendor-bin/composer-normalize` also requires `composer/semver`: the plugin
  booted Composer for each file, about 0.65 s apiece, some three minutes for a monorepo of 250 members. Without
  `composer/semver`, Composer runs the plugin once per file, as before. `phil-dev init` adds `composer/semver` to
  `vendor-bin/composer-normalize`.
- The `composer.lock` of this repository is committed, for reproducible builds of the tool; the packages still commit
  none.
- `phil-dev staged phpstan` reads the root's PHPStan configuration through `var/phil-dev/phpstan-staged.neon`, with
  `reportUnmatchedIgnoredErrors: false`: on the staged files alone, an exception that only the whole project matches,
  such as one of the type coverage, no longer fails the commit as unneeded. The full analysis still reports it.
- `phil-dev bc` compares each member of a monorepo with the highest tag of its split repository, its
  `split.repository` or the new `bc.repository` of the root, where `{package}` stands for the member's directory: a
  scratch repository under `var/phil-dev/bc/` fetches the tag and commits the member at `HEAD` on top of it.
  `--package` narrows the members. A monorepo used to pass without a check.
- `phil-dev services` gives MySQL and PostgreSQL a database of the checkout, `phil_test_` followed by the name and a
  hash of its root, instead of the shared `phil_test`: two worktrees run their integration tests side by side without
  sharing a table. `services up`, `services test` and `services record` create it, unless the URL of the server is
  already set.

### Fixed

- `phil-dev bc` runs in a worktree: it read the root of the repository from a `.git` directory, which a worktree has as
  a file, and now asks `git rev-parse --show-toplevel`.
- `phil-dev check-packages` installs each copy with `COMPOSER_ROOT_VERSION` set to the package's branch alias: without
  git, Composer took the copy for 1.0.0, and a sibling the package requires for its tests that requires it back
  (`phil/commerce-catalog-bundle` and `phil/commerce-quick-order-bundle`) could not be installed.

- `phil-dev fuzz` fails a target that crashed. php-fuzzer exits with 0 after its crashes, after a seed that crashes, and
  a run stopped at the end of its budget succeeded: the command runs the fuzzer through `resources/fuzz/php-fuzzer.php`,
  which exits with 1 after a crash it prints, and fails a target whose crash file was written during the run.
- php-fuzzer 0.0.11 runs under PHP 8.5: its mutator packed a float as an integer once its sum passed `PHP_INT_MAX`,
  PHP 8.5 warned about the cast, and the fuzzer died outside the target, filing its last input as a crash of the
  target (`almanac:rule-parser`). `phil-dev fuzz` loads a copy of the mutator that saturates the integer, written under
  `var/phil-dev/fuzz/php-fuzzer/`.

### Upgrading

- Add `"composer/semver": "^3.4"` to `vendor-bin/composer-normalize/composer.json` for the single process of
  `phil-dev normalize`.
- The inputs a single package's fuzzer found move from `var/phil-dev/fuzz/<name>/corpus/` to
  `var/phil-dev/fuzz/<package>/<name>/corpus/`; the committed seeds do not move.
- A `reportUnmatched => false` a `phil-dev.php` set only for the pre-commit hook can go: `phil-dev staged phpstan` no
  longer reports the exceptions that match nothing, and the full analysis should.
- A monorepo whose members are split by another tool sets `bc.repository` at its root for `phil-dev bc`. Run
  `phil-dev services up` once in each worktree, or let `services test` create its database; `services env` prints the
  worktree's URLs.

## 0.5.0-alpha - 2026-12-08

### Added

- `phil.systemTime` in `config/phpstan-disallowed.neon`: the production code reads the time from a PSR-20 clock,
  never from the system — `time()`, `microtime()`, `new DateTimeImmutable()` and `new DateTime()` without a moment or
  with `now`, `date()` and `gmdate()` without a timestamp, `strtotime()` without a base timestamp, `date_create()` and
  `date_create_immutable()` without a moment are reported outside the test suites, the benchmarks and the fuzz
  targets. A duration is measured with `hrtime()`. Six witnesses under `tests/Witnesses/PhpStan` prove the rules still
  fire. A project that kept its own copy of these rules can drop it. See `doc/quality-gates.md`.
- A bundle that requires another bundle sees its integration layer when it requires or suggests one of the packages that
  bundle integrates — suggested and not required: from its infrastructure, its integration and its bundle class when it
  requires that package, from its integration and its bundle class only when it suggests it and has an integration of
  its own. The `Infrastructure/Doctrine` integration of a bundle that suggests `doctrine/dbal` can hold a base type the
  bundles using DBAL extend. See `doc/dependencies.md`.
- `SqlLiteralRule` (`phil.sqlLiteral`): the SQL or DQL given to Doctrine is a literal string, an integer, a class
  string, null or an expression object — the query of `Connection::prepare()`, `executeQuery()`,
  `executeCacheQuery()`, `executeStatement()`, `fetch*()` and `iterate*()`, the table and the keys of the data and
  criteria of `insert()`, `update()` and `delete()`, the DQL and native SQL of an entity manager, and the fragments of
  the query builders of DBAL and the ORM that the `literalString` stubs of phpstan-doctrine leave out. The rule and
  `doctrine.literalString` wait behind one switch, `phil.sqlLiteral`, off in `config/phpstan.neon`: a project turns it
  on once each validator of names it keeps declares `@return literal-string`, with no baseline. This package turns it
  on. Its witness is `tests/Witnesses/PhpStan/SqlLiteral.php`. See `doc/quality-gates.md`.
- `phil-dev taint` loads `resources/psalm/sql.phpstub`, the SQL sinks the Doctrine plugin of Psalm leaves out: every
  fragment given to the query builders of DBAL and the ORM, and the DQL and native SQL of an entity manager; an
  identifier the connection or its platform quotes escapes the taint. It also loads
  `resources/psalm/request-input.phpstub`, which makes the query, the form body, the cookies and the raw body of a
  Symfony request a taint source: Psalm's own Symfony plugin is never enabled, since Psalm reads the `composer.json`
  beside the generated configuration. An integration test proves that a value of the request given to `orderBy()`,
  `where()`, `createQuery()`, `createNativeQuery()` or `fetchOne()` is reported as `TaintedSql`, and that a sort
  picked among literals, a bound parameter and a quoted identifier are not. See `doc/security.md`.
- `phil-dev test --timezone=<name>`, repeatable, and `--timezones`, which adds the `timezones` of
  `config/matrix.json`, America/Toronto and Asia/Kathmandu: the tests run once in each, with `date.timezone` set by
  ParaTest for its workers or by PHPUnit for itself; every pass runs, and the command fails naming the timezones that
  failed. `Matrix::timezones()` reads them, each checked against the timezones PHP knows. The `test:timezones`
  Composer script, which `phil-dev init` writes, runs every suite this way, once a night. See `doc/commands.md` and
  `doc/version-matrix.md`.

### Changed

- `phil.processState` forbids `header_remove()` and `setrawcookie()` too, beside `header()` and `setcookie()`: they
  write around the Response as well. Each has its witness under `tests/Witnesses/PhpStan`. See
  `doc/quality-gates.md`.
- `composer gates` runs `catalogs`, `phil-dev check-catalogs`, after `js`: `Initializer::GATES` holds it, and
  `phil-dev init --force` writes it in the `gates` of a project; a project that keeps its own `gates` adds
  `@catalogs` there.
- `phil-dev infection` runs Infection with `XDEBUG_MODE=coverage`: without it, Xdebug 3 collected no coverage and
  Infection stopped before the first mutant. PCOV ignores the variable. See `doc/commands.md`.
- Every Deptrac layer that sees `Forbidden` — an application, an infrastructure, an integration, a bundle class — sees
  every `Allowed…` layer too: the `allow` of one package took its namespace out of `Forbidden` for every package, and
  the infrastructure of the others, which saw it there, was reported for each use (2,832 violations of Doctrine DBAL in
  the public monorepo). The five `allow` of DBAL and the one of `Psr\Log` can then go.
- `phil-dev taint` prints what Psalm wrote when it gives no JSON report — an error, or the report of another
  `--output-format` given after `--` — before it fails: the message used to send the reader to run it again.

- `phil-dev staged phpstan` runs PHPStan with `--memory-limit=1G`, its parallel workers too: under the 128 MB a
  `php.ini` often sets, a worker crashed and the pre-commit hook failed. The `phpstan` Composer script `phil-dev init`
  writes passes the same limit to the full analysis.
- `phil-dev check-docs` lets a CHANGELOG that dates a release, such as `## [8.2.0] - 2026-11-29` or
  `## 0.4.0-alpha - 2026-12-02`, use every section without `docs.public`: a published template, WebSymfony or
  WebSkeleton at 8.2.0, lists its changes under "Changed" and "Security".
- The `dev-main` branch alias is `0.5.x-dev`: it said `0.2.x-dev`, which a `^0.4` constraint refuses.
- `vendor-bin/psalm`, and the one `phil-dev init` writes, require `vimeo/psalm` `^7.29`: the `request_host` model
  takes the headers of a response out with `@psalm-taint-source none`, which the earlier releases do not read.
- `phpunit/phpunit` is held at 13.4 in `require-dev`: PHPUnit 13.5 breaks ParaTest 7.30.0
  (`ReorderPipeline::fromConfiguration()` takes four arguments), and `composer test` failed. The bound goes once
  ParaTest follows.
- In a monorepo, `phil-dev fuzz` names each target after its package, without the vendor: `text-diff:three-way-merge`,
  worked on under `var/phil-dev/fuzz/text-diff/three-way-merge/`; its corpus stays in its package under the target's own
  name. Two members may both declare a `merge` target, where the last one replaced the other. An argument names a target
  in full, or by its own name when a single package declares it. See `doc/security.md`.
- `phil-dev infection` no longer lets Infection show the mutants: `--show-mutations=0`, and on a failed run the text log
  `var/infection/infection.log` is printed as it is. See `doc/commands.md`.
- `PHIL_DEV_ROOT` must name a directory, `COMPOSER_BINARY` a file, and the base ref of `infection --changed` must not
  start with a dash; each check carries the `@psalm-taint-escape` of what it makes safe, and `composer taint` finds no
  tainted path in this package, down from 89. See `doc/security.md`.

### Fixed

- A `Suggested…` Deptrac layer leaves out what the default and every `allow` cover, and an `Allowed…` layer what the
  default covers, so that a class sits in one generated layer only: a bundle that suggests `doctrine/orm` made a
  `SuggestedDoctrineORM` layer that also held the `Doctrine\ORM\Mapping` attributes a root allows by default, and the
  domain of every other bundle, which does not see that layer, was reported for the attributes of its entities. An
  `allow` the default already covers, such as `^Psr\\Log\\.*`, no longer creates a layer. Two regression tests build
  those workspaces, one with the manifest trust-levels-bundle had — integrations named, a ruleset of its own, and a
  sub-namespace of `Doctrine\ORM` another bundle allows: the bundle can keep its `Integration` layer. See
  `doc/dependencies.md`.
- `phil-dev fuzz` never writes the committed corpus of a target: php-fuzzer deleted an input once it found a shorter
  one with the same features, a named seed among them. The fuzzer works on a copy, `var/phil-dev/fuzz/<name>/corpus/`,
  refreshed from the seeds before each run, where the inputs it finds serve the next runs. An integration test runs
  the real php-fuzzer on a target that reduces every seed, and checks the named seeds of the corpus are all still
  there, unchanged, while the copy lost one. The projects that saw seeds deleted ran 0.4.0-alpha, which had no copy.
  See `doc/security.md`.
- The `request_host` taint of `phil-dev taint` no longer comes from the headers of a response:
  `resources/psalm/request-host.phpstub` put its source on `HeaderBag::get()`, which `ResponseHeaderBag` inherits, and
  a `Host` header an application read back from its own response — or any header read by a variable name — became a
  host chosen by the client. `ResponseHeaderBag::get()` opts out with `@psalm-taint-source none`; a call through
  `HeaderBag`, the type of `Request::$headers`, is still a source. The taint fixture proves both. See
  `doc/security.md`.
- `phil-dev staged phpstan` leaves out the configuration files at the root of each package — `phil-dev.php`,
  `rector.php`, `arkitect.php`, `.php-cs-fixer.dist.php`, `composer-dependency-analyser.php` —, as the full analysis
  does: they load the tools' own classes, and a staged `phil-dev.php` that skips a Rector rule by its class failed the
  pre-commit hook with `class.notFound`. Given only such files, it passes without running PHPStan. See
  `doc/commands.md`.
- `phil-dev bench` follows `PHIL_DEV_PACKAGES` in a monorepo: PHPBench reads the `tests/` directories of the members it
  names instead of the `runner.path` of `phpbench.json`, and a run whose members have none measures nothing. See
  `doc/benchmarks.md`.
- A command whose output `phil-dev` reads runs at the normal verbosity: under `-q`, Symfony Console exports
  `SHELL_VERBOSITY=-1`, PHPStan then wrote no JSON report, and `phil-dev witnesses -q`, so `composer -q phpstan`,
  failed.
- `phil-dev infection` stopped on `Incorrectly nested style tag found` while showing an escaped mutant whose line held a
  character of more than one byte and a tag such as `<error>`: Infection's colouring placed its tags by bytes where it
  counted characters.
- `phil-dev infection` on a package without a source directory, such as a package of data, wrote `"source": []`, which
  Infection's schema refuses: it now has nothing to mutate and passes, and the generated configuration always holds
  `source` as an object.
- Two members of a monorepo that declared a fuzz target of the same name: the last one replaced the other without a
  word. Two members whose names match without their vendor, and that declare the same target, now fail the run.
- `composer -q test` left with code 2 and nothing on screen: ParaTest read the `SHELL_VERBOSITY=-1` that `phil-dev -q`
  exports. The tests run at the normal verbosity, and `-q` passes `--no-progress`.
- `phil-dev normalize` runs Composer with `--no-interaction`: it never waits on a standard input left open.
- Four lines over 120 characters in `doc/commands.md`, `doc/quality-gates.md` and their mirrors failed `docs:lint`.

## 0.4.0-alpha - 2026-12-02

### Added

- `phil-dev check-catalogs` checks the translation catalogs under `translations/` of each package — PHP, YAML and JSON,
  read by the loaders of Symfony — as a translator uses them: each ICU message compiles with the `MessageFormatter` of
  intl (`catalog-icu`); each plural argument has the categories its locale needs for whole numbers, asked of ICU, `=0`
  and `=1` never standing for one (`catalog-plural`); an ICU plural or select sits in a `+intl-icu` domain
  (`catalog-icu-outside`); a message with a pipe formats with `%count%` set to 0, 1, 2, 1.5 and 1000000
  (`catalog-choice`); the English and the French catalogs of a domain hold the same keys, an English sentence used as a
  key aside (`catalog-keys`); a catalog that does not load is `catalog-unreadable`. Every finding fails. The
  `catalogs` Composer script runs it, and `phil-dev init` writes it. `Translation\CatalogReader`,
  `Translation\CatalogChecker`, `Translation\PluralCategories` and `Translation\IcuArguments`, the reader of ICU
  arguments, with its fuzz target `icu-arguments`. See `doc/quality-gates.md`.
- `lint-apps` runs `lint:translations` on each functional test application with a translator, in the locales it
  enables, else in `en` and `fr`: a message the translator cannot translate fails the gate. See `doc/quality-gates.md`.
- `phil-dev quiet`, or `composer deps:quiet`, reports the packages of `composer.lock` whose locked version was released
  more than 24 months ago (`--months`, `--today`), by the release time the lock records; the PSR interfaces, the
  polyfills, the packages of the workspace and those without a release time are left out. A package kept on purpose is
  named under `quiet.ignore` of a manifest with its reason, required; an exception that names no quiet package is
  reported. A report, not a gate: it fails while a quiet package has no exception, and `composer gates` does not run
  it. `phil-dev init` writes the `deps:quiet` script. See `doc/commands.md` and `doc/configuration.md`.
- `phil-dev test --random[=SEED]` runs the tests in random order with PHPUnit, in one process, and prints the seed
  first; `--random=<seed>` replays that order, and the default order does not change. `phil-dev init` writes the
  `test:random` script, the Unit suite in random order, for a nightly run. See `doc/commands.md`.
- `Testing\FreePort` gives a test that starts a server of its own — a browser suite's web server, chromedriver — a port
  no process listens on: `fromEnvironment()` reads `PHIL_DEV_BROWSER_PORT` or `PHIL_DEV_DRIVER_PORT`, else asks the
  system, and `several()` returns ports that are all different. `check-packages` sets both variables for the tests of
  each package to ports it found free. See `doc/testing.md`.

### Changed

- `phil.processState` forbids, besides `setlocale()`, `putenv()` and `date_default_timezone_set()`: `exit` and `die`,
  since an exit stops the worker, not the request; `header()`, `setcookie()`, `http_response_code()` and
  `session_start()`, which write around the Response; `ini_set()`; `register_shutdown_function()`, which runs when the
  worker stops; and the superglobals `$_GET`, `$_POST`, `$_COOKIE`, `$_FILES`, `$_REQUEST`, `$_SESSION`, `$_SERVER`
  and `$_ENV`. The test suites allow them, and so do `tests/Browser`, `tests/Worker` and `tests/Conformance`, whose
  front controllers serve the tests. A script under `bin/` may exit and read `$_SERVER` and `$_ENV`, and so may a
  console command, a subclass of `Command` or a class with `#[AsCommand]`, read them. Each rule has its witness under
  `tests/Witnesses/PhpStan`. See `doc/quality-gates.md`.
- `phil/dev-tools` requires `ext-intl`, `symfony/translation` and `symfony/yaml`, for `check-catalogs`.
- `PHIL_DEV_PACKAGES` narrows the tests too: `phil-dev test` leaves out the suites and the source of the members it
  does not name, Unit included, as Infection does. A member is also named by its Composer name with a dash for the
  slash (`tilttek-quests` for `tilttek/quests`), and the root by its Composer name either way.
- `merge-lot` removes `vendor/`, the `vendor/` of each `vendor-bin/` tool and every `.DS_Store` from the worktree
  before `git worktree remove`, which refused a worktree where the Finder had left a `.DS_Store`.
  `Files::removeDirectory()` removes a symbolic link without following it.

### Fixed

- `infection --changed`, and `test` narrowed by `PHIL_DEV_PACKAGES`, no longer run the tests a glob of the root's
  PHPUnit configuration finds outside every member, such as `data/*/tests/Unit`, unless the root is analysed: their
  code-coverage warning stopped the run under `failOnWarning`.
- `unused` leaves out `php` for a root whose `autoload` declares no code, such as a monorepo that only develops its
  members, where composer-unused reported it as a package no file uses; elsewhere `php` is used, and an exclusion that
  matches nothing would fail.

## 0.3.1-alpha - 2026-12-01

### Changed

- `check-docs` asks for `src/` only of a package whose `autoload` declares code — a PSR-4 or PSR-0 namespace, a
  `classmap` or a file: a data package, whose `autoload` declares none, goes without it; `doc/` and `tests/` stay
  required of every package. `DocsChecker::REQUIRED_DIRECTORIES` holds `doc` and `tests`,
  `DocsChecker::CODE_DIRECTORY` holds `src`, and `Package::$autoloads` tells whether the `autoload` declares code. See
  `doc/skeleton.md`.

## 0.3.0-alpha - 2026-11-29

### Added

- `deptrac.integrations` takes, besides `true` and `false`, the list of directories a bundle's `<Name>Integration`
  layer gathers, relative to its namespace (`['Infrastructure/Doctrine', 'Infrastructure/HttpKernel']`): each is
  taken out of the layer it sits in by a negative lookahead, and the rules of the integration apply to it. A directory
  is made of PHP namespace names separated by slashes; anything else is an `InvalidManifest`.
  `Integrations::directories()`. See `doc/dependencies.md`.
- `phil-dev new` writes the French twins `CHANGELOG.fr.md`, `CODE_OF_CONDUCT.fr.md`, `CONTRIBUTING.fr.md` and
  `SECURITY.fr.md` beside the English documents, each stamped with its English source; the English and French
  documents link to each other. See `doc/skeleton.md`.
- The French documentation of this package: `doc/fr/`, the mirror of every page of `doc/`, and the twins
  `CHANGELOG.fr.md`, `CONTRIBUTING.fr.md`, `SECURITY.fr.md` and `CODE_OF_CONDUCT.fr.md`, each stamped with its
  English source; `README.fr.md` indexes `doc/fr/`. Its `phil-dev.php` makes the translation checks block, the twins
  at the root included.

### Changed

- `lint-docs` leaves out `CODE_OF_CONDUCT.fr.md` as it leaves out `CODE_OF_CONDUCT.md`: `DocsLintConfig::UNLINTED`.
- `doc/fr-glossary.md` keeps "hooks" in English, with the words that are not translated.

## 0.2.2-alpha - 2026-11-27

### Added

- `check-packages` warns about a Doctrine mapping a package ships as a file (`*.orm.xml`, `*.orm.yml`, `*.orm.yaml`,
  `*.dcm.xml`): entities and embeddable classes are mapped by PHP attributes. `--strict-mapping` makes each file a
  failure. `Conventions\DoctrineMapping` finds them. See `doc/commands.md`.
- The French twins at the root: `check-translations` compares every other document at the root of a package
  (`CHANGELOG.md`, `CONTRIBUTING.md`, `CODE_OF_CONDUCT.md`, `SECURITY.md`…; `AGENTS.md` and `LICENSE.md` left out)
  with `<name>.fr.md` beside it, as it compares a mirror, and the documents at the root of a monorepo, `README.md`
  included, when no member is singled out. A twin still to write is `translation-twin-missing`, summed up on one line
  per package and failing only with `--require-twins` or where `docs.twins` is `blocking`. `stamp-translations` stamps
  the twins of the packages it names, and those at the root of a monorepo named by `.` or by its Composer name.
  `Mirrors::isTwin()`, `hasTwin()`, `twinSources()` and `twins()`, `TranslationChecker::checkTwins()` and
  `twinsBlock()`. See `doc/quality-gates.md`.

### Changed

- The last line of `check-translations` counts the missing twins: `0 blocking, 1 late, 2 missing, 0 advisory.`
- `Mirrors::french()` holds the twins, so `lint-docs` reads them with the French dictionary, and `Mirrors::mirrorOf()`
  and `sourceOf()` name the twin of any document at the root.

## 0.2.1-alpha - 2026-11-26

### Added

- `resources/castor/tasks.php`, the common Castor tasks of an application, imported by its `castor.php` from
  `vendor/phil/dev-tools/`: the tests by suite (`test:all`, `test:suite`, `test:unit`, `test:integration`,
  `test:functional`, `test:api`, `test:e2e`, `test:next`), `test:coverage` with its threshold of covered lines,
  `test:infection`, `security:taint`, the lints and the static analysis (`lint:*`, `lint:analyse`), the fixers
  (`fix:*`), `ci:all`, `helpers:hooks` and `helpers:versions`. The constant `PHIL_CASTOR` sets the suites, the
  threshold, the YAML paths, the templates, the dev container and the application's own functions each aggregate task
  calls after its steps; `Castor\Settings` reads it, `Castor\Commands` builds the commands and reads the coverage
  summary, and `Exception\InvalidCastorSettings` refuses an unknown key or a wrong value. See `doc/castor.md`.
- `Testing\RouteSmokeTesting`, a trait for the `WebTestCase` of a bundle's test kernel or of an application: every GET
  route without a parameter, or whose parameters a set of `smokeRouteParameters()` supplies, answers under 500; the
  routes named `_…` are left out by default (`smokeRouteExclusions()`), and a kernel with nothing to request is an
  error. `Testing\SmokeRoutes` makes the list of requests from a route collection. `symfony/framework-bundle`,
  `symfony/browser-kit` and `symfony/routing` are suggested.
- The optional integrations of a bundle in `phil-dev deptrac`: a bundle with an `Integration` directory, or whose
  manifest sets `deptrac.integrations`, gets a `<Name>Integration` layer (`LayerKind::Integration`). The packages of
  its `suggest` that it does not require are visible to that layer and to its bundle class only — a known package
  through its own layers, an installed one through a `Suggested…` layer per PSR-4 namespace read from
  `vendor/<name>/composer.json`, taken out of `Forbidden` and seen by every other layer that sees `Forbidden`; its
  domain, application and infrastructure see neither, `require-dev` included, and no other package sees the
  integration. A namespace the default or an `allow` covers stays there. `Config\Integrations` decides both;
  `Package::$suggests` holds the names of `suggest`, `Layer::seenByOthers()` says whether another package may see a
  layer. See `doc/dependencies.md`.
- `phil-dev hooks [--check]`: installs the hooks of `captainhook.json` with `--git-directory` set to the git directory
  the clone and its worktrees share, after checking that the checkout has CaptainHook (`config.run.path`) and the tool
  under `vendor-bin/` of each `staged <tool>` action, naming the `composer bin <tool> install` of each one missing;
  `--check` stops after the check. `doc/workflow.md` describes the hooks of a worktree and the `captainhook.json` of a
  monorepo, which a test keeps equal to the generated one.

### Changed

- The `hooks` script `init` writes runs `phil-dev hooks`, and the Castor task `helpers:hooks` passes CaptainHook the
  shared git directory: run from a worktree, CaptainHook no longer writes the hooks beside a `.git` file.
- `Layer::seenByApplications()` is false for an integration. `StagedCommand::TOOLS` is public, for `phil-dev hooks`.

### Fixed

- `Castor\Commands::coveredLines()` reads the coverage summary that PHPUnit colours when it writes to a terminal: the
  colour codes are left out before the line is read, so `test:coverage` no longer reports a coloured run as holding no
  summary.

## 0.2.0-alpha - 2026-11-25

Its new rules fail the packages that break them.

### Added

- `phil.parseUrl` in `config/phpstan-disallowed.neon`: `parse_url()` and the constant `FILTER_VALIDATE_URL` are
  refused, with a message that points to `phil/url` and its WHATWG URL parsing; allowed in the test suites. Its
  witnesses are `tests/Witnesses/PhpStan/ParseUrl.php` and `FilterValidateUrl.php`.
- `phil.processState` in `config/phpstan-disallowed.neon`: `setlocale()`, `putenv()` and `date_default_timezone_set()`
  are refused, since what they set outlives the request in a worker; allowed in the test suites. Its witnesses are
  `SetLocale.php`, `PutEnv.php` and `DefaultTimezone.php`.
- `DoctrineMappingTypeRule`, loaded by `config/phpstan.neon`: a Doctrine mapping with a mutable date type
  (`Types::DATE_MUTABLE`, `DATETIME_MUTABLE`, `DATETIMETZ_MUTABLE`, `TIME_MUTABLE` or their names) or a mapped
  `\DateTime` property is reported as `phil.doctrineMutableDate`, a `decimal` column as `phil.doctrineDecimal`.
- `HmacSecretKeyRule`, loaded by `config/phpstan.neon`: the application secret used as it is as the key of
  `hash_hmac()`, `hash_hmac_file()`, `hash_init()`, `sodium_crypto_auth()`, `sodium_crypto_auth_verify()` or
  `sodium_crypto_generichash()` — the literal `%kernel.secret%`, `getParameter('kernel.secret')`, or a variable, a
  property or an array key named `secret`, `kernelSecret`, `appSecret` or `applicationSecret` — is reported as
  `phil.hmacSecretKey`: each use derives its own key with `hash_hkdf()`.
- `ChainedAssignmentRule`, loaded by `config/phpstan.neon`: a chained assignment of a `new`, or one that writes a
  property with a `set` hook, is reported as `phil.chainedAssignment`, once per chain.
- `InheritedPropertyRedeclarationRule`, loaded by `config/phpstan.neon`: a property, declared or promoted, that a parent
  declares `private` or `static` is reported as `phil.propertyRedeclaration`.
- `ArrayMergeInLoopRule`, loaded by `config/phpstan.neon`: `array_merge()` or `array_merge_recursive()` of an array into
  itself in a `for`, `foreach`, `while` or `do`, outside the closures and functions inside it, is reported as
  `phil.arrayMergeInLoop`.
- Each new rule has its witness under `tests/Witnesses/PhpStan` and its accepted and refused fixtures under
  `tests/Fixtures/phpstan`. A witness whose docblock announces `none` must pass: `phil-dev witnesses` fails when PHPStan
  reports anything there; `Accepted.php` is the one of this package.
- `phil-dev check-config [packages…] [--strict]`, and the `conventions` script of `init`: it warns when a bundle's root
  key is not `<vendor>_<name>`, when an option has no default and is not required, when an option is not named in
  `doc/*.md` or `README.md`, and when the latest recipe under `recipe/<version>/config/packages/` sets an option to its
  default. The tree is read from the source without loading it. The warnings fail nothing; `--strict` fails.
  `check-packages` prints them with its other warnings.
- `Phil\DevTools\Fuzz\RegexGenerator`: strings a regular expression accepts, drawn with a fixed seed (character
  classes, POSIX classes, a few Unicode properties, escapes, groups, alternatives, quantifiers, anchors), each checked
  against the expression; lookarounds, back-references, atomic groups, possessive quantifiers, word boundaries, inline
  flags and the `x` modifier are refused with `UnsupportedPattern`. It takes rejected cases written by hand and throws
  `RejectedCaseAccepted` when none is given or one is accepted. It is a fuzz target of this package,
  `regex-generator`.
- `phil-dev taint` loads the Doctrine plugin of Psalm when the workspace installs `doctrine/dbal`, `doctrine/orm`,
  `doctrine/persistence` or `doctrine/collections`, and sets `markAllNonInternalCodeAsApi` and `loadLibraryPlugins`. An
  integration test proves that a request concatenated into a query is reported as `TaintedSql`, and a stored value
  printed back unescaped as `TaintedHtml`.
- `phil-dev merge-lot <branch> [--main=NAME] [--lot=NAME]`: the whole merge of a lot's branch into main, from the
  checkout of main, stopping at the first step that fails with an exit code of its own (2 nothing to merge, 3 locked,
  4 tracked files modified, 5 rebase, 6 `composer install`, 7 gate, 8 merge, 9 merge commit, 10 cleanup). It takes the
  lock `.git/fusion-lot.lock`, holding the PID, the start time, the lot and the branch, and takes it over with a
  message when `ps` finds its process gone or when it has not moved for 30 minutes; checks that no tracked file is
  modified in the checkout of main or in the worktree; rebases the branch onto main in its worktree, then runs
  `composer install` there when a `composer.lock` changed; runs each script of the worktree's `gates` script but
  Infection, the full PHPStan among them; merges with `git merge --no-ff` and the message « Fusion du lot `<lot>` », one
  bullet per commit; checks the merge commit's parents and subject; runs `composer install` in the checkout of main
  when the merge changed a `composer.lock`; and only then removes the worktree and deletes the branch with
  `git branch -d`. A failed rebase or merge is aborted, nothing is removed, and the lock is released. A merge of the
  same lot whose lock is taken over is run again, its unfinished `git merge` aborted; a branch already merged by its
  merge commit only has its worktree and branch removed. The classes are `Merge\MergeLock`, `LockHolder`,
  `LockTakeover`, `MergeMessage`, `Worktrees` and `MergeFailure`, and the exception `MergeLockHeld`. The lock and the
  worktrees git lists are fuzzed by the `merge-lock` target.

### Changed

- Infection is required as `^0.35` by `vendor-bin/infection/composer.json` and by the one `phil-dev init` writes, up
  from `^0.34`. The generated `var/phil-dev/infection.json` is unchanged and valid against the 0.35 schema, and
  `--threads=max` starts one process per core but one. An argument given after `--` that is not a readable path, such
  as `Differ::diff`, reaches Infection as a source symbol selector.
- `vendor-bin/psalm` and the one `init` writes require `vimeo/psalm` `^7.15`, which follows SQL from what a query
  stores to what another reads back.
- `vendor-bin/rector` and the one `init` writes require `rector/rector` `^2.9.2`; `config/rector.php` calls
  `reportUnusedSkips()`, which lists, at the end of a run, the skips that matched nothing, without failing it.
- The `phpunit.dist.xml` that `init` writes, and this package's, set `failOnRisky="true"`: a risky test fails the run.
- `ext-ctype` is required: the regex generator reads character classes with `ctype_alnum()`, `ctype_alpha()` and
  `ctype_xdigit()`.

### Fixed

- `infection --changed` passes the changed files after `--`. Placed right after `--ignore-msi-with-no-mutations`,
  whose value is optional, the first file was taken as the option's value: with one changed file, Infection mutated
  every source directory of the packages analysed, and with several, the first file was left out.
- The generated `var/phil-dev/biome.json` enables the recommended rules with `linter.rules.preset: "recommended"`,
  the form of Biome 2.6: `phil-dev js` no longer prints the deprecation of `linter.rules.recommended`.
- `config/rector.php` no longer passes `instanceOf` and `earlyReturn` to `withPreparedSets()`: their rules belong to
  the `codeQuality` and `codingStyle` sets it already enables, and Rector no longer warns at the end of each run.
- `config/rector.php` no longer skips `InitializeCollectionInConstructorRector` and
  `AttributeKeyToClassConstFetchRector` in `Domain` layers: no set of Rector 2.9 registers them, and
  `reportUnusedSkips()` no longer lists them as unused.

## 0.1.8-alpha - 2026-11-24

### Added

- `PsrLogContextRule`, loaded by the shared `config/phpstan.neon`: a PSR-3 logger call whose message is built by
  interpolation, concatenation, `sprintf()` or `vsprintf()` is reported as `phil.psrLogMessage`, unless PHPStan knows
  the message to be a literal; an object other than a `Throwable` in its context, down to four levels of nested arrays,
  as `phil.psrLogContext`. Its witnesses are `tests/Witnesses/PhpStan/LogMessage.php` and `LogContext.php`.
- `check-packages` expects unused the polyfills of the running PHP version and of the earlier ones, such as
  `symfony/polyfill-php86` on PHP 8.6, which polyfill nothing there: a configuration written in the copy loads the
  package's own and ignores their unused-dependency error, so a package that requires one for PHP 8.5 passes the
  analysis on PHP 8.6.
- `phil-dev php` mounts, from a git worktree, the worktree's repository: the directory its `commondir` names, read-only
  through `--mount`, at the path the `.git` file names — or where a relative one reaches from `/app` —, with `/app`
  declared safe to git by `GIT_CONFIG_COUNT`, `GIT_CONFIG_KEY_0=safe.directory` and `GIT_CONFIG_VALUE_0=/app` in the
  container's environment. `infection --changed` lists the changed files in the container from a worktree as from the
  main checkout. A `.git` file that cannot be read, or that names anything but a directory under the `worktrees/` of a
  repository, is reported on the error output and mounts nothing; an ordinary checkout mounts nothing more.

### Changed

- The image of `phil-dev php` builds liblouis 3.39.0 from its released tag, checked against the commit the Dockerfile
  pins, in a stage of its own, instead of installing the older Debian package: `lou_translate` and the tables are
  under `/usr/local`, and the build fails when `lou_translate --version` reports a version older than 3.39.0 or the
  tables are missing.

### Removed

- `CheckRequiredInterfaceInContractNamespaceRule` of `symplify/phpstan-rules` is no longer loaded by
  `config/phpstan-symplify.php`: an interface stays beside its adapters or in a `Contract` namespace, as its code reads
  best. An exception a `phil-dev.php` still declares for `symplify.requiredInterfaceContractNamespace` is given
  `reportUnmatched: false`, so it fails no analysis until the package drops it.

### Fixed

- The `.github/dependabot.yml` that `phil-dev split --security-files` writes in a split repository gives each update
  a seven-day `cooldown`, as the monorepo's does: zizmor 1.32 fails the job of a Dependabot configuration without one.
- `infection --changed` passes each changed file to Infection as an absolute path of its own: Infection resolves a
  relative path against the directory of the generated configuration, under `var/phil-dev/`, and stopped with
  `multiple paths must be passed as separate arguments`.
- `infection --changed` passes only the changed files inside the source directories Infection mutates: Infection
  reads any other existing path as a test path for PHPUnit, so a file of a planned package that is skipped, or outside
  the `infection.directories` of its package, reached PHPUnit. When no changed file is left, nothing is mutated and
  the command passes.
- `infection --changed` fails when git cannot list the changed files — a ref it does not know, or a worktree whose
  repository is out of reach, as in a container that mounts the worktree alone — instead of passing with nothing to
  mutate.
- The shared PHP-CS-Fixer configuration runs on a PHP newer than the syntax PHP-CS-Fixer declares, so that the code
  style and the commit hooks run on the next PHP of the matrix; the code keeps to the syntax of the floor.

## 0.1.7-alpha - 2026-11-20

### Added

- `infection.memoryLimit` in the root's `phil-dev.php`, the memory limit of Infection and of its initial test run, a
  `php.ini` limit such as `4G`, `512M` or `-1`; `4G` by default.
- The `js` gate runs, after Biome and unless `--fix`, the script tests of each package analysed that has a `tests/js`
  directory: `node --test 'tests/js/**/*.test.mjs'` from the package's directory, after
  `--import ./tests/js/register.mjs` when the package has that file. A workspace with script tests and without `node`
  on the `PATH` fails.
- `check-packages` fails a package whose Composer archive leaves out what it must keep — the paths of its `autoload`
  and `autoload-dev`, its `LICENSE` and `README.md` — through a pattern of its `.gitattributes` (`export-ignore`) or
  of its `archive.exclude`, and names the pattern. `Split\ArchiveRules` reads those patterns as git
  does; it is fuzzed by the `archive-rules` target.
- `phil-dev taint` follows the custom taint `request_host`: the host a request names, through `Request::getHost()`,
  `getSchemeAndHttpHost()`, `getUri()`, the `Host` and `X-Forwarded-Host` headers, their server variables and the
  absolute addresses of the router, to the body, the template context or the action of an email, reported as
  `TaintedCustom`. The model is `resources/psalm/request-host.phpstub`, named by the generated `psalm.xml`.
- `twigstan --strict`, which returns TwigStan's own exit code.
- `pcntl` in the image of `phil-dev php`, for the tests that send a worker a signal.
- The installation note for Symfony 8.2 while it is in BETA: `minimum-stability: beta` with `prefer-stable: true`.

### Changed

- `infection --changed` runs, in a monorepo, only the tests of the packages that hold the changed files, and covers
  only their code: the other members are left out of the generated PHPUnit configuration, as the skipped planned
  packages are. It names those packages on a line of its own.
- `twigstan` is advisory: it passes whatever TwigStan finds, with a line that gives TwigStan's exit code. The shared
  Twig loader lacks the Twig extensions of the bundles, so the analysis of their templates stops short of a verdict.
- `phil-dev php` builds the image again when `resources/php/Dockerfile` changed since the image was built: the image
  carries the SHA-256 of its Dockerfile in its label `phil-dev.recipe`.
- The next PHP of the matrix, 8.6, is built from its release image, `php:8.6-cli`, instead of `php:8.6-rc-cli`; it
  stays `next`, the floor being raised at PHP 8.6.3.

### Security

- The image of `phil-dev php` builds its coverage driver from a released tag, checked against a pinned commit, instead
  of the default branch: pcov `v1.0.9` (`a2f930e98c9f5380af82f218916427b3a61f6e81`) and, where pcov does not build,
  Xdebug `3.6.0alpha1` (`653e0443683790877b99e4e7a8adedf84b8e298b`). A moved tag fails the build.

## 0.1.6-alpha - 2026-11-18

### Added

- `check-docs` refuses, in a table row of the Markdown files it checks — a line that starts and ends with `|` —, a code
  span holding a pipe without a backslash before it (`table-code-pipe`): on GitHub as in phil/markup, `` `a|b` `` splits
  the cell, and is written `` `a\|b` ``. Fenced code blocks are left out; code spans of several backticks are read as
  in CommonMark.

## 0.1.5-alpha - 2026-11-17

### Added

- `phil-dev staged php-cs-fixer|phpstan|twig-cs-fixer [--in-dir=DIR…]`, the fast gates of the pre-commit hook on the
  staged files: the names are read from `git diff --cached -z` and handed to the tool as arguments of their own, after
  `--`, never through a shell. PHPStan given only files its configuration excludes ((`No files found to analyse.`))
  passes.
- `ProcessRunner::capture()` takes `$withErrors`, which captures the error output with the standard one, in the order
  the command writes them.
- `phil-dev lsp`, the gate of `symfony lsp:check` (Symfony Language Tools) on each Symfony application — a member of
  type `project` with a `bin/console`, or such a root —, every code it lists given to `--fail-on`, without a baseline,
  in the `github` format under GitHub Actions; a bundle or a library is skipped with a note. `init` adds the `lsp`
  script and puts it in `composer gates`, after `lint:apps`; the root's `gates.lsp: false` turns it off.
- `.github/workflows/zizmor.yml` in the security commit of each split repository: zizmor audits its workflows at
  each push to its branch, each pull request and each week, its findings failing the job.
- `split --security-files`, at the root of a monorepo, adds `.github/dependabot.yml` — the `composer` dependencies of
  the root and of `vendor-bin/*`, the `npm` ones of the root and of the members, the `github-actions`, each release
  waiting a `cooldown` of seven days, the updates grouped — and `.github/workflows/zizmor.yml`, when they are missing.
- `README.fr.md`, the French README.

### Changed

- The `captainhook.json` `init` writes calls `phil-dev staged` instead of naming the staged files through CaptainHook's
  `{$STAGED_FILES}`, which joined them unquoted into a shell command: a staged file named `a; command;.php` ran that
  command on the next commit. Run `phil-dev init --force`, or replace the three actions by hand, in each project.
- `infection` run from the directory of a member of a monorepo, without an Infection of its own under `vendor-bin/`,
  runs from the monorepo's root on that member alone.
- `phil-dev php` also gives the container its own `var/tmp`, the `TMPDIR` of the tests, and `var/infection/tmp`, under
  `var/phil-dev/php/<version>/`: the test kernels the host compiled hold the host's paths.

### Fixed

- The PHPUnit configuration generated under `var/phil-dev/phpunit/` writes `noNamespaceSchemaLocation` as a path
  relative to itself, or keeps the URL the root wrote: Infection resolves a schema path that is not a URL against the
  directory of the configuration, even an absolute one, and stopped on `Invalid schema path found` before mutating.

## 0.1.4-alpha - 2026-11-15

### Added

- A Valkey 9 server in `resources/compose.yaml` (`valkey/valkey:9-alpine`, port 16379 moved by
  `PHIL_DEV_VALKEY_PORT`, without persistence), and `PHIL_TEST_VALKEY_URL` in `phil-dev services env|test|record`:
  `redis://127.0.0.1:16379/15`, database 15 for the tests.
- `check-packages` gives each copy the root's other path repositories too — a neighbouring monorepo whose packages
  the members require —, their URL made absolute and copied.
- `bench:worker` mounts the root's other path repositories read-only where the links of `vendor/` lead inside the
  container — `../public/packages/*` at `/public/packages` —, through a second Compose file under
  `var/phil-dev/bench/`; one whose place would hide a directory of the image is left out with a note.

### Changed

- `test` and `infection` read `var/phil-dev/phpunit/phpunit.xml` whenever the root's PHPUnit configuration holds a
  glob: each glob, such as `packages/*/src`, is replaced by the sorted list of directories it matches, so that PHPUnit
  and Infection read explicit directories wherever the checkout lies. `PhpUnitConfig::withoutSkipped()` is
  `PhpUnitConfig::generated()`.
- The shared PHPStan configuration gives each worker 30 minutes (`parallel.processTimeout: 1800.0`) instead of 10: the
  whole of a large monorepo analysed on PHP 8.6 by `phil-dev php next`, in Docker through a bind mount, stopped on an
  internal error when a worker outlasted the default.
- `infection --changed` counts the renamed files (`--diff-filter=AMR`) and the untracked files git does not ignore,
  sorted, and takes as its base, without a ref or `PHIL_DEV_BASE_REF`, whichever of `origin/main` and `main` the branch
  left last: the merges of a local `main` not pushed yet no longer count as changes of the branch.

### Fixed

- `phil-dev php` gives the container PHPStan temporary directories of its own, under `var/phil-dev/php/<version>/`, in
  place of the `tmpDir` of the root's `phpstan.neon` (or `phpstan.dist.neon`, `var/phpstan` otherwise) and of
  `var/phpstan-witnesses`: PHPStan keys its reflection cache by the PHP version analysed for and stores the path of the
  stubs inside its phar, so a cache the host wrote stopped the analysis in Docker with an internal error on a stub
  that "is not a file".

## 0.1.3-alpha - 2026-11-14

### Added

- `phil-dev lint-apps` and the `lint:apps` script, in the gates after Arkitect: each kernel under `tests/Functional/`
  of a package boots in a process of its own and runs `lint:container`, `lint:expressions` and, on the YAML files of
  its `config/` directory, `lint:yaml --check-schema` through its own console. A command the application does not
  have is skipped with a note, `lint:yaml` checks the syntax only without `opis/json-schema`, and a package leaves a
  kernel out under `apps.skip` of its `phil-dev.php`; `'gates' => ['apps' => false]` turns the gate off.
- `phil-dev bench:worker --ext` and `--build`: the worker served by the `frankenphp-ext` service, on the `bench-ext`
  image of `resources/bench-ext/Dockerfile` — FrankenPHP on Debian with the thread-safe PHP 8.5, intl, GD, production
  settings and the PIE extensions `PHIL_DEV_BENCH_EXT_PIE` names —, built on demand only.
- `package.json` with `@cspell/dict-fr-fr` as a development dependency at an exact version, which `lint-docs` reads
  from the `node_modules/` of the root or installs under `var/phil-dev/node/` with npm, and imports by its absolute
  path in the configurations of cspell.
- `lou_translate` and the tables of liblouis in the image of `phil-dev php`, for the integration tests of a braille
  translator.
- `phil-dev split` adds, in a commit on top of each split commit, `.github/dependabot.yml` (Composer, npm when the
  member has a `package.json` at its root or under `assets/`, GitHub Actions; no pull request for version updates) and
  the OpenSSF Scorecard workflow, its actions pinned by commit, from `resources/security/split/`. The commit is built
  with git's plumbing, reproducible from the same split, and merges the tip of the published branch when the split
  does not descend from it, so that each push is a fast-forward. A member without a `SECURITY.md` is not split.
- `phil-dev split --security-files`: the `SECURITY.md` of the skeleton and the OpenSSF Scorecard badge of the README
  and its French mirror, added to the members that miss them, and, with the root's `split.snyk`, the Snyk policy
  `.snyk` and workflow of `resources/security/monorepo/` at the root of a public monorepo; nothing is split or
  committed.
- `check-packages` warns about a package without a `SECURITY.md`, or whose README shows no security badge.
- The skeleton writes the OpenSSF Scorecard badge of the package's split repository after the title of its README and
  of its French mirror.

## 0.1.2-alpha - 2026-11-12

### Added

- `infection.timeout` in `phil-dev.php`: the seconds a mutant's tests may take for a package whose tests are slow on
  purpose. `phil-dev infection` writes the longest timeout of the packages analysed in
  `var/phil-dev/infection.json`, for the global run as for the members `PHIL_DEV_PACKAGES` names; Infection's 10
  seconds stay the default, and a value other than a positive integer stops the command.
- The skeleton and `phil-dev init` write `config.policy.advisories.block: true` in `composer.json`: Composer itself
  refuses to install a version with a security advisory, whatever the global configuration says.

### Changed

- Without `docs.translations` in the package's manifest or the root's, the failures of `check-translations` block
  once the package is public (`docs.public`) and are advisory until then. The skeleton writes no `translations`
  line: a new package passes before its French documentation is written, and blocks from its release.

### Removed

- `roave/security-advisories` from the `require-dev` of the skeleton, which Composer's native blocking replaces;
  `composer audit` stays in the gates.

## 0.1.1-alpha - 2026-11-11

### Changed

- The version matrix raises the Symfony floor at the next minor version's first patch release (x.y.1); a Symfony
  major version and PHP still become the floor at their x.y.3.

## 0.1.0-alpha - 2026-11-11

### Added

- `phil-dev.php`, `Manifest`, `Package` and `Workspace`: each package's paths and exceptions in a file of its own; the
  root, the members found by the root's globs, and the installed packages that ship a manifest; `PHIL_DEV_PACKAGES` to
  analyse some members only.
- `PackageStatus` and the `status` of `phil-dev.php`: `active` by default, or `planned` for a package being written;
  `--skip-planned` on every command and `PHIL_DEV_SKIP_PLANNED=1` leave the planned members out of every gate, the
  command telling how many it skipped; `PhpUnitConfig` writes the root's PHPUnit configuration without them, for
  `test` and `infection`.
- The shared configurations of PHP-CS-Fixer, Rector, Arkitect, PHPStan and PHPBench, read through `Tooling`, with the
  forbidden calls of PHPStan, their identifiers and their witnesses.
- PHPStan in bleeding edge, with `phpstan-deprecation-rules`, the type coverage at 100 %, the cognitive complexity at
  25 per method and 100 per class, and a selection of the rules of `symplify/phpstan-rules`, in
  `config/phpstan-symplify.php`.
- The rules of `kocal/phpstan-symfony-ux` on Live Components and Twig Components, in `config/phpstan-symfony-ux.php`,
  without effect on a project that has no Symfony UX, except `ClassNameMustNotEndWithComponentRule`.
- `PhpStan\Rules\ClassNameMustEndWithComponentRule`, identifier `phil.componentClassName`: a class carrying
  `#[AsTwigComponent]` or `#[AsLiveComponent]` has a name ending with `Component`, the attribute compared by its name so
  that a project without Symfony UX runs it; loaded by `config/phpstan-symfony-ux.php`, with its witness.
- `DeptracConfig`: the Deptrac layers of every package, generated from its `composer.json` and `phil-dev.php`, with a
  shared default of Symfony components, contracts, polyfills and PSR interfaces, the dependencies each package is
  allowed, libraries that never see a bundle, and `Forbidden` closed by a negative lookahead.
- `InfectionConfig`: the Infection configuration generated from every package, at 100 % of mutants killed, with the
  named exceptions of each manifest.
- `phil-dev init`: the thin configuration files, `captainhook.json`, `vendor-bin/` for each tool, the Composer scripts
  and their descriptions, ParaTest and the slow-test detector, without replacing what differs unless forced, and never
  `phil-dev.php`; a `phpunit.dist.xml` that requires the coverage metadata of every test.
- `phil-dev test`: the tests through ParaTest, or PHPUnit without it or with `phpunit.parallel: false`; `test`,
  `infection` and `services test|record` with `TMPDIR` under the root's `var/tmp/`, a cache per checkout for the test
  kernels.
- The gates `audit` (`composer audit`), `unused` (composer-unused), `normalize` (composer-normalize, with `--fix`),
  `twig` (Twig-CS-Fixer) and `js` (Biome, downloaded through `kocal/biome-js-bundle`), each turned off by `gates` in
  the root's manifest, and `twigstan`, with its generated configuration and the shared Twig loader.
- `PsalmConfig` and `phil-dev taint`: the taint analysis of Psalm on the production code, with the excludes and
  reviewed suppressions of each manifest.
- `phil-dev fuzz`: the fuzz targets of each manifest run by `nikic/php-fuzzer` for a time budget, with their corpus;
  `ProcessRunner` runs a command with a timeout.
- `phil-dev sbom`: the CycloneDX bill of materials of each package, a member resolved in a copy.
- `phil-dev bc`: the public API against the latest tag, with roave/backward-compatibility-check.
- `phil-dev bench`, with `--baseline` and `--compare` at the threshold of `bench.threshold`, and `bench:worker`,
  `WorkerBench` and the FrankenPHP service of `resources/compose.yaml` for a worker-mode benchmark.
- `phil-dev split`: the finished members split to their repositories or merged into another monorepo, with
  splitsh-lite or git subtree, a dry run without `--push`.
- `CaptainHookConfig`: the fast gates on the staged files before each commit, installed by `composer hooks`.
- `DocsLintConfig` and `phil-dev lint-docs`: cspell, in English or French, the French mirrors in French, markdownlint
  and Vale with the shared words and style of `resources/docs/`; `Executables`, the programs of the `PATH`.
- `ChurnConfig` and `phil-dev hotspots`: the hotspots of the code, with churn-php.
- `phil-dev new`: the skeleton of a library or a bundle, with the wording of its vendor, the versions of the matrix, a
  normalized `composer.json` and `roave/security-advisories`, and the French mirror of its README and `doc/`, stamped
  with its English source; `--planned` for a package being written, with what it will do in its README, its status and
  a smoke test; `--requires`, `--title` and `--description-fr`.
- `phil-dev check-docs`: the file set, the links, the tables, the bold — code spans of any run of backticks and
  escaped pipes left out —, the README index and sections, one "Added" section until the packages are public, the
  licence holder's wording and the forbidden terms; `README.fr.md`, when there is one, indexes `doc/fr/`.
- `phil-dev check-translations` and `TranslationChecker`: `README.md` and `doc/` against `README.fr.md` and `doc/fr/`,
  a document or a mirror alone, the headings of each level and the code blocks failing, a translation behind its
  English reported, by the SHA-256 of `SourceStamp` on its first line; `docs.translations` for a blocking or advisory
  package; `phil-dev stamp-translations`; the `composer docs:translations` script and its pre-commit hook.
- `doc/fr-glossary.md`: the words and the tone of the French documentation.
- `phil-dev check-packages`: each package installed and tested on its own, on another Symfony version with `--symfony`;
  the siblings at the branch their branch alias names, from a worktree as from the main checkout; `TMPDIR` inside each
  copy.
- `phil-dev infection`, on the whole code or on the files changed since a base ref; `phil-dev deptrac`,
  `phil-dev witnesses` and `phil-dev generate`.
- `phil-dev services` and `resources/compose.yaml`: MySQL 8, PostgreSQL 17 and Gotenberg 9 for the integration tests,
  their variables, and `ServiceUrl`.
- `HttpRecording` and `phil-dev services record`: the HTTP exchanges of integration tests recorded and replayed offline
  through the recorder of Symfony 8.2, with their secrets masked.
- `config/matrix.json`, `Matrix`, `phil-dev matrix` and `phil-dev php`: the floor and the next versions of PHP and
  Symfony, the PHP range of PHPStan, and the commands run in the Docker image of a PHP version, with GD for WebP and
  AVIF, the `sqlite3` command, and the neighbouring directories of the path repositories mounted read-only.
- `MemberAutoloader`: the classes of a monorepo's members loaded from their own `composer.json`, their prefixes added to
  Composer's `ClassLoader`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
