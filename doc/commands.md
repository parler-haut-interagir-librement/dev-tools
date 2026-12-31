# Commands

`phil-dev` runs from the root of a package or a monorepo; `PHIL_DEV_ROOT` names another root. Every command takes
`--skip-planned`, which leaves the planned packages out, as `PHIL_DEV_SKIP_PLANNED=1` does; see
[Configuration](configuration.md#planned-packages).

| Command | What it does |
|---|---|
| `init [--force] [--monorepo\|--package]` | Writes the thin configuration files and the Composer scripts. |
| `new <vendor/name> [--bundle] [--planned] [--requires=…] [--title=…] [--description=…] [--description-fr=…] [--dir=…] [--year=…]` | Writes the skeleton of a new package. |
| `check-docs [packages…] [--forbid=REGEX…]` | Checks the documentation of each package. |
| `check-translations [packages…]` | Compares the English documentation of each package with its French mirror. |
| `stamp-translations <packages>… [--file=PATH…]` | Records, in each French mirror, the English document it now follows. |
| `check-catalogs [packages…]` | Checks the translation catalogs of each package as a translator uses them. |
| `check-packages [packages…] [--symfony=VERSION] [--keep]` | Installs each package on its own, then runs its dependency analysis and its tests. |
| `check-config [packages…] [--strict]` | Warns about a bundle configuration that strays from the conventions. |
| `infection [--changed[=REF]] [-- arguments]` | Mutation testing, of the whole code or of the files changed since a ref, with the tests of their packages. |
| `deptrac` | Generates the Deptrac configuration and checks the layers. |
| `witnesses` | Checks that PHPStan still reports each forbidden call in its witness. |
| `generate` | Writes the generated Deptrac, Infection, Psalm, Biome and churn-php configurations under `var/phil-dev/`. |
| `test [--suite=NAME] [--random[=SEED]] [--timezone=NAME]… [--timezones] [-- arguments]` | Runs the tests with ParaTest, or PHPUnit when ParaTest is missing or the order is random; once per timezone asked for. |
| `staged <php-cs-fixer\|phpstan\|twig-cs-fixer\|hygiene> [--in-dir=DIR…]` | Runs a fast gate on the staged files, for the pre-commit hook; `hygiene` refuses conflict markers, files of secrets and keys. |
| `hooks [--check]` | Installs the git hooks of `captainhook.json` in the git directory the worktrees share, or checks that the checkout has the tools they call. |
| `audit` | Checks the installed packages against the security advisories. |
| `unused` | Finds the required packages the code never uses. |
| `quiet [--months=N] [--today=YYYY-MM-DD]` | Reports the locked packages without a release for more than 24 months; `deps:quiet` is its alias. |
| `normalize [--fix]` | Checks, or fixes, that every `composer.json` is normalized. |
| `twig [--fix]` | Checks, or fixes, the code style of the Twig templates. |
| `twigstan [--strict]` | Analyses the Twig templates with TwigStan, advisory unless `--strict`. |
| `js [--fix]` | Checks, or fixes, the Stimulus controllers and other scripts with Biome, then runs their tests with Node.js. |
| `taint [-- arguments]` | Runs the taint analysis of Psalm on the production code. |
| `fuzz [targets…] [--budget=SECONDS] [--max-runs=N]` | Fuzzes the parsers the packages declare. |
| `sbom [packages…]` | Writes the CycloneDX bill of materials of each package. |
| `bc [--package=…] [-- arguments]` | Checks the public API against the latest tag, a member's in its split repository. |
| `bench [--baseline\|--compare] [--threshold=PERCENT] [-- arguments]` | Runs the benchmarks, stores the baseline, or compares with it. |
| `bench:worker [package] [--ext] [--build]` | Measures a page served by FrankenPHP in worker mode, or on the image with PHP extensions. |
| `split [packages…] [--push] [--branch=NAME] [--tag=TAG] [--security-files]` | Splits the finished packages to their public repositories, with their security files; `--security-files` adds the missing `SECURITY.md` and badge to the members instead. |
| `merge-lot <branch> [--main=NAME] [--lot=NAME] [--processes=N]` | Merges the branch of a lot into main: lock, rebase, gates, merge, then the removal of its worktree and branch, stopping at the first failure. |
| `lint-docs [packages…]` | Lints the prose of the documentation with cspell, markdownlint and Vale. |
| `lint-apps [packages…]` | Lints the container, the expressions, the translations and the YAML of each functional test application. |
| `doctrine:audit [packages…] [--generate-baseline]` | Runs Doctrine Doctor in each functional test application of the packages that use Doctrine, against a baseline per package. |
| `lsp [-- arguments]` | Checks each Symfony application, and each bundle through its test kernel, with the diagnostics of Symfony Language Tools, every code blocking. |
| `hotspots` | Lists the files that change most and are the most complex. |
| `utc:convert <table.column…> --from=ZONE [--url=URL] [--force]` | Moves the instants a column wrote as the wall time of a timezone to UTC. |
| `services up\|down\|env [--permanent]\|test\|record [-- arguments]` | Starts, stops and points the tests at MySQL, PostgreSQL and Gotenberg. |
| `php <version> [--build] [-- command]` | Runs a command on a PHP version of the matrix, in its Docker image. |
| `matrix` | Lists the versions of PHP and Symfony the packages are tested on. |

## The JSON report

`check-packages`, `check-docs`, `check-config`, `check-catalogs`, `check-translations`, `lint-docs`, `audit`, `bc` and
`merge-lot` take `--format=json`: the standard output then holds one JSON document, and the exit code is the one the
text would have given. The text stays the default.

```json
{
    "command": "check-docs",
    "exit_code": 1,
    "findings": [
        {"package": "phil/dice", "file": "README.md", "line": 37, "rule": "broken-link", "severity": "error", "message": "SECURITY.md"}
    ],
    "summary": {"findings": 1, "errors": 1, "warnings": 0, "notices": 0, "duration_seconds": 0.412}
}
```

Each finding names its package, its file and its line when it has them (`null` otherwise), its rule, its severity and
its message. An `error` fails the command; a `warning` is reported without failing it, as a late translation or a
convention `check-config` reports without `--strict`; a `notice` says what was skipped, as a tool not installed or a
package without a tag. The rules are the codes the text prints (`broken-link`, `catalog-keys`, `translation-late`), and,
where the text has none:

| Command | Rules |
|---|---|
| `check-config` | `config-convention`, an error under `--strict` |
| `check-packages` | `security-files`, `config-convention`, `doctrine-mapping-file`, `archive`, `root-constraint`, `test-database`, `step-failed` |
| `lint-docs` | `cspell`, `markdownlint` and `vale`, one finding per line the tool reports (Vale with `--output=line`); `tool-missing` |
| `audit` | the CVE of each advisory, else its identifier; `abandoned`; read from `composer audit --format=json` |
| `bc` | `bc-removed`, `bc-changed`, `bc-added`… after the kind of each `[BC]` break; `bc-failed`, `bc-no-tag`, `bc-no-repository`, `bc-tags-unreadable`, `bc-scratch` |
| `merge-lot` | `merge-<step>` for the step that stopped it (`merge-gates`, `merge-locked`), `lock-taken-over` |

The summary adds what the command counts: `catalogs` for `check-catalogs`, `counts` for `check-translations`, `gate:
off` for an audit turned off. That of `merge-lot` gives the `lot`, the `branch`, the `gates` run, each with whether it
`passed` and its `duration_seconds`, the `lock` (its `file`, its `holder` and the holder it `taken_over`, if any) and
the `merge_commit`.

The commands these run — Composer, the tests, the linters, git — write their output to the error output in JSON, never
into the document.

## Symfony AI Mate

`phil/dev-tools` is an extension of [Symfony AI Mate](https://symfony.com/doc/current/ai/components/mate.html), the
command line that gives a coding agent the tools of a project: `extra.ai-mate` of its `composer.json` points Mate at
`src/Mate/` and at `resources/mate/services.php`. A project that has installed Mate in development (`composer require
--dev symfony/ai-mate`, 1.0 beta or later) enables it in `mate/extensions.php` or with `vendor/bin/mate discover`.

| Tool | What it returns |
|---|---|
| `phil-dev-check-packages` | The JSON report of `phil-dev check-packages`, of the packages given or all of them. Slow: it installs each package. |
| `phil-dev-check-docs` | The JSON report of `phil-dev check-docs`. |
| `phil-dev-merge-lock` | Whether a `merge-lot` holds the merge lock: its lot, branch, process and start, the seconds it has not moved, and why another merge could take it over. |

```shell
vendor/bin/mate tools:call phil-dev-merge-lock
```

The reports name packages, files, lines and rules; they hold no content of a file, no secret and no personal data.

## init

Writes, if missing: `phil-dev.php`, `.php-cs-fixer.dist.php`, `rector.php`, `arkitect.php`, `phpstan.neon`,
`phpunit.dist.xml`, `captainhook.json`, `composer-dependency-analyser.php` (for a package) and
`vendor-bin/<tool>/composer.json` for each tool: PHP-CS-Fixer, PHPStan, Rector, Deptrac, Arkitect, Infection,
Psalm, php-fuzzer, the CycloneDX plugin, the backward-compatibility checker, TwigStan and Twig-CS-Fixer, Biome,
composer-unused, composer-normalize, CaptainHook and churn-php. Each thin file calls the shared one of this package
with its own directory; see [Configuration](configuration.md).

It adds to `composer.json` the scripts, their descriptions, `bamarni/composer-bin-plugin`, `brianium/paratest`,
`ergebnis/phpunit-slow-test-detector`, `phpunit/phpunit` and `shipmonk/composer-dependency-analyser` in `require-dev`,
the plugin's settings, `config.policy.advisories.block: true` and `config.process-timeout: 0`. The scripts it adds go
at the end of `scripts`: run `composer deps:normalize:fix` afterwards, as the `deps:normalize` gate sorts them. A file
or a value already identical is left alone; one that differs is kept and reported, and `--force` replaces it. The
`phpunit.dist.xml` lists the test directories that exist when it is written, and the `packages/*` globs in a monorepo;
it requires the coverage metadata of every test, registers the slow-test detector, and the `SymfonyExtension` of
`symfony/phpunit-bridge` when the bridge is installed.

## new

`new phil/example` writes `packages/example` in a monorepo, or `example` elsewhere; `new tilttek/example` writes
`packages/tilttek-example`. `--bundle` writes a bundle and adds `-bundle` to the name when it is missing; a name that
ends with `-bundle` is a bundle without the option. Only the `phil` and `tilttek` vendors are accepted: the wording of
each is in the templates. A directory that exists and is not empty is refused.

`--dir` names the directory, relative to the root. It stays inside the root, as the default does: a directory given as
an absolute path, one with a `..` segment, or one whose existing part leads out of the root through a symbolic link is
refused before anything is written, with exit code 2. This is the lesson of the path traversal Copier 9.15.2 fixed: a
generator never writes outside its target.

| Option | Effect |
|---|---|
| `--description` | What the package does: the description of `composer.json` and the README. |
| `--description-fr` | The French description, for `README.fr.md`; the English one by default. |
| `--title` | The title of the README and of its mirror; the package name by default. |
| `--planned` | A package being written: `'status' => 'planned'`, a README that describes what it will do, and a smoke test. The first sentence of the description is its summary. |
| `--requires` | The packages it requires, comma-separated: `--requires=phil/geo,tilttek/dice`, each at `^0.1@dev` unless a constraint follows a colon, as in `symfony/uid:^8.2`. |

```sh
vendor/bin/phil-dev new tilttek/cards --planned --requires=tilttek/dice --title="Cards" \
    --description="Decks of cards. Shuffled, dealt and drawn, with the history of each draw." \
    --description-fr="Des paquets de cartes. Mêlés, distribués et piochés, avec l'historique de chaque pioche."
```

## check-docs

Runs the checks of [The package skeleton](skeleton.md#the-documentation-checks) on each member of a monorepo, or on
the package at the root; `PHIL_DEV_PACKAGES` or the arguments narrow the members. The terms no package names are the
regular expressions of the root's `docs.forbidden` and of each `--forbid`. A name set by another party is no use of a
term: `X-Hub-Signature-256`, the header GitHub signs its webhooks in, is written as GitHub writes it, even where `Hub`
is forbidden.

## check-translations, stamp-translations

`check-translations` compares `README.md` and `doc/**/*.md` with `README.fr.md` and `doc/fr/**`: a document without its
mirror, a mirror without its document, the number of headings of each level and the code blocks fail; a translation
behind its English is reported. Every other document at the root of a package (`CHANGELOG.md`, `CONTRIBUTING.md`,
`SECURITY.md`…, `AGENTS.md` and `LICENSE.md` left out) is compared the same way with its French twin, `CHANGELOG.fr.md`,
and so are the documents at the root of a monorepo, `README.md` included, when no member is singled out. A twin still
to write is reported as missing, on one line per package, and fails only where `docs.twins` is `blocking` or with
`--require-twins`. A package whose `docs.translations`, else the root's, is `advisory` never fails, and is summed up on
one line; `-v` lists its findings. `stamp-translations` writes the SHA-256 of the English on the first line of each
mirror and twin of the packages it names, `.` naming the root of a monorepo; `--file` narrows it to documents given by
their English or French path. See [Quality gates](quality-gates.md#the-french-mirror-of-the-documentation).

## check-catalogs

See [Quality gates](quality-gates.md#the-translation-catalogs).

## check-packages

The gates of a monorepo cover the code of its packages, not their `composer.json`: the root's dependencies hide a
`require` a package forgot. This command copies each package into a temporary directory, leaving out `vendor/`, `var/`
and `composer.lock`, gives the copy a path repository on each glob of the root's `packages` and on each other path
repository of the root's `composer.json` — a neighbouring monorepo whose packages the members require —, its URL made
absolute, all copied, not linked; installs it, runs `composer-dependency-analyser` with the package's own configuration,
then PHPUnit with the package's own configuration when it has one, else `phpunit --no-configuration tests`. A failure is
reported and the next package is checked. The copy is then removed, and the copies a killed run left are removed by the
next one; `--keep` keeps the copies. The tests of each copy run with `TMPDIR` inside it, and with
`PHIL_DEV_BROWSER_PORT` and `PHIL_DEV_DRIVER_PORT` set to two ports found free, which a browser suite reads through
`FreePort` (see [Testing](testing.md#free-ports)) for its web server and its driver: two packages checked at once never
fight over a fixed port. `COMPOSER_ROOT_VERSION` is the package's branch alias (`0.1.x-dev`): the copy has no git to
tell its version, and a sibling it requires for its tests may require it back. A permanent `PHIL_TEST_MYSQL_URL` or
`PHIL_TEST_POSTGRESQL_URL` gives each copy a database of its own: see [Real
servers](services.md#one-database-per-package).

In a monorepo, each constraint the root's `require` or `require-dev` puts on a member must accept the member's branch
alias: the root asking `^0.8@dev` of `phil/ux-kit` once its alias is `0.9.x-dev` fails the member, as a sibling
installed for the root's tests would otherwise go unnoticed at a release. Carets (`^`), tildes (`~`), wildcards (`.*`)
and comparisons are read, joined by `||`, a comma or a space; a constraint it cannot read, such as `dev-main` or a
hyphen range, is left to Composer:

```text
phil/ux-kit: the root's require-dev asks for ^0.8@dev, which its branch alias 0.9.x-dev does not satisfy
```

The polyfills of the running PHP version and of the earlier ones — `symfony/polyfill-php86` on PHP 8.6 — polyfill
nothing there, so the analysis would find them unused, though the package requires them for the versions before. When
the package's `require` names one, the copy gets `var/phil-dev/composer-dependency-analyser.php`, which loads the
package's own configuration, or the default one, and ignores that error for those polyfills; the analysis runs with it.

Before installing a package, it checks what the Composer archive of the package — the archive of its split repository
— keeps: the paths its `autoload` and `autoload-dev` name, so the tests `autoload-dev` points to ship with the code, and
its `LICENSE` and `README.md`. A path its `.gitattributes` marks `export-ignore`, or its `archive.exclude` names, fails
the package, with the rule that leaves it out:

```text
phil/example: the archive leaves out tests/ (autoload-dev psr-4), through "/tests" in .gitattributes
```

The patterns are read as git reads them: a pattern with a slash other than a trailing one is anchored to the package,
any other matches at every depth; a trailing slash matches a directory only; `*` and `?` stop at a slash, `**` crosses
it, `[a-z]` and `[!a-z]` are classes; a `!` in `archive.exclude` takes a path back, and the last pattern that matches
decides. A directory left out takes its whole content with it.

It also warns, without failing, when the package has no `SECURITY.md` or when its README shows
no security badge — what its split repository would lack; `phil-dev split --security-files` adds both. See
[The monorepo workflow](workflow.md#the-badge-and-the-files-of-the-existing-members).

A Doctrine mapping the package ships as a file — `*.orm.xml`, `*.orm.yml`, `*.orm.yaml` or `*.dcm.xml`, anywhere but in
`vendor/`, `var/` and dot directories — is a warning too: entities and embeddable classes are mapped by PHP
attributes (`#[ORM\Entity]`, `#[ORM\Embeddable]`), beside the code they describe. `--strict-mapping` makes each file a
failure:

```text
phil/example: config/doctrine/Slug.orm.xml maps entities in a file: map them by PHP attributes (#[ORM\Entity], #[ORM\Embeddable]).
```

The path repositories install each member at the branch its branch alias names (`dev-main`, aliased `0.1.x-dev`),
whatever branch the checkout is on: from a worktree on `b/topic`, Composer would otherwise read `dev-b/topic`, which no
alias covers and no `^0.1@dev` of a sibling accepts. Each step runs with `TMPDIR` inside the copy, so that its test
kernels never share a cache with another checkout's.

`--symfony=VERSION` (a version of the matrix, `floor` or `next`) pins, in the copy, every `symfony/*` requirement
written at the floor (`^8.2`) to `VERSION.*` and lets release candidates in: the package is tested on that Symfony
without touching its `composer.json`. See [The version matrix](version-matrix.md).

## check-config

Reads the configuration tree of each bundle from its source, without loading it, and warns when:

- its root key is not `<vendor>_<name>`: `phil_rate_limit` for `phil/rate-limit-bundle`, `tilttek_dice` for
  `tilttek/dice-bundle`. The key is read from the bundle's `$extensionAlias`, from the `getAlias()` of its extension,
  or derived from the bundle's class name as Symfony does;
- an option — a scalar, boolean, integer, float, enum or string node outside a prototype — has no default and is not
  declared `isRequired()`;
- an option is not named in the English documentation, `doc/*.md` or `README.md`, in backticks or as a YAML key;
- the latest recipe, `recipe/<version>/config/packages/<root key>.yaml`, sets an option to the value of its default: a
  recipe writes only what differs from the defaults, so that an application sees what it chose, and a default that
  changes reaches it.

The tree is read from the chains of `->xxxNode('name')`, `->children()`, the prototypes, `->validate()` and
`->beforeNormalization()` up to their `->end()`, in every file under the source directories that names
`DefinitionConfigurator` or `TreeBuilder`. A node built in a helper that receives a builder is read at the level of
that builder. The warnings fail nothing; `--strict` makes them fail the command. `check-packages` prints them too.

```text
== phil/example-bundle
   warning: option "timeout" has no default: give it one, or declare it isRequired().
   warning: the recipe recipe/0.1/config/packages/phil_example.yaml sets "connection" to its default, default: leave it out.
2 warnings on the configuration conventions.
```

## infection

Generates `var/phil-dev/infection.json` — see [Quality gates](quality-gates.md#infection) — and runs Infection on the
Unit suite with `--threads=max`, one process per core but one, under the memory limit of the root's
`infection.memoryLimit`, `4G` by default, and with `XDEBUG_MODE=coverage`, without which Xdebug 3 collects no coverage
and Infection stops before the first mutant; PCOV ignores it. `--changed` mutates only the PHP files added, modified or
renamed since the point where the branch left the base ref, committed or not, and the untracked files git does not
ignore: the ref given, else `PHIL_DEV_BASE_REF`, else whichever of `origin/main` and `main` the branch left last, else
`main`. Nothing changed passes; a git command that fails stops it with an error instead. In a monorepo, `--changed` also
runs only the tests of the packages that hold the changed files, and covers only their code; it names them on a line of
its own. Infection receives each changed file as an absolute path of its own, and only those inside the source
directories it mutates. Arguments after `--` go to Infection, before the paths, which follow a `--` of their own: an
option whose value is optional, such as `--ignore-msi-with-no-mutations`, would otherwise take the first path as its
value. An argument that is not a readable path, such as `Differ::diff`, is a source symbol selector of Infection: it
narrows the mutants to that class or method.

With `--changed`, a file or a directory of source code among the arguments keeps only the changed files it holds:
`phil-dev infection --changed -- packages/slug`. A path of tests stays an argument of Infection. When PHP loads neither
PCOV nor Xdebug but Xdebug is installed, the initial test run loads it, `-d zend_extension=xdebug.so`; the mutants run
without it.

Infection shows no mutant itself, `--show-mutations=0`: its colouring of a diff placed its tags by bytes where it
counted characters, and a line with a character of more than one byte and a tag such as `<error>` stopped the run on
`Incorrectly nested style tag found`. When the run fails, `phil-dev` prints the text log instead,
`var/infection/infection.log`, as it is, after the summary: the mutants that escaped, timed out or were skipped, and
those no test covers, each with its diff. A log left by an earlier run is deleted first. A package without a source
directory, such as a package of data, has nothing to mutate and passes without running Infection.

Run from the directory of a member of a monorepo, `php ../../vendor/bin/phil-dev infection`, it moves to the nearest
parent whose workspace counts that directory among its members and mutates that member alone, as `PHIL_DEV_PACKAGES`
would narrow it: a member has neither Infection under `vendor-bin/` nor the root's PHPUnit configuration. A member that
has its own `vendor-bin/infection` is run where it is.

The PHPUnit configuration generated under `var/phil-dev/phpunit/` keeps its schema as a path relative to itself, or as
the URL the root wrote: Infection resolves a schema path that is not a URL against the directory of the configuration,
even an absolute one, and stopped on `Invalid schema path found` before mutating anything.

## deptrac, witnesses, generate

`deptrac` writes `var/phil-dev/deptrac.yaml` (see [Dependencies](dependencies.md)), runs Deptrac on it with
`--fail-on-uncovered --report-uncovered`, then on each file of the root's `deptrac.configs`. `witnesses` runs PHPStan
on every `tests/Witnesses/PhpStan` directory with the forbidden calls and the rules of this package only; see
[Quality gates](quality-gates.md#the-forbidden-calls-and-their-witnesses).
`generate` only writes the generated configurations, to read them.

## test

Runs the suites of `phpunit.dist.xml` with ParaTest, one process per core, when `vendor/bin/paratest` exists; else with
PHPUnit. The root's `'phpunit' => ['parallel' => false]` keeps PHPUnit, for tests that share a resource they cannot
share at once. `--suite` runs one suite; arguments after `--` go to the runner. Infection always replays the Unit suite
with PHPUnit. When the root's configuration holds a glob, such as the `packages/*/src` of a monorepo, or while the
planned packages are skipped, `test` and `infection` read `var/phil-dev/phpunit/phpunit.xml`: the root's configuration
with each glob replaced by the directories it matches, sorted, and without the skipped packages.

While `PHIL_DEV_PACKAGES` names members, `test` reads that configuration too, narrowed as Infection's is: the members
the variable leaves out are excluded from every suite, Unit included, and from the source, and a glob's match outside
every member — the tests of data packages kept beside the members, such as `data/*/tests/Unit` — is left out unless the
variable also names the root. The root's paths written without a glob stay.

`--random` runs the tests in random order, to find a test that depends on another: it passes `--order-by=random` and
`--random-order-seed` to PHPUnit and prints the seed first, drawn from 1 to 2147483647 unless given. `--random=<seed>`
replays the same order. It always runs PHPUnit, in one process: ParaTest shuffles the files across its processes but
keeps the order of the tests inside each class. The default order does not change; `composer test:random` runs the
Unit suite this way, once a night.

`--timezone=<name>`, repeatable, runs the tests once in each timezone named, with `date.timezone` set to it: ParaTest
passes it to the PHP of each of its workers (`--passthru-php`), PHPUnit sets it for itself (`-d`). `--timezones` adds
the timezones of `config/matrix.json`, America/Toronto and Asia/Kathmandu. Each pass is announced by `Timezone <name>`,
every pass runs, and the command fails when one fails, naming the timezones that did; a name PHP does not know is
refused before any runs. A configuration that sets `date.timezone` itself keeps its own. `composer test:timezones`
runs every suite in the timezones of the matrix, once a night.

`-q` hides the progress of the tests, not their failures: ParaTest and PHPUnit run with `--no-progress` and at the
normal verbosity, `SHELL_VERBOSITY=0`. ParaTest, a Symfony console application, read the `-1` that `phil-dev -q` exports
and left with code 2 without a word, so `composer -q test` failed with nothing to read.

The process of ParaTest, or of PHPUnit without it, runs with a `memory_limit` of 3 GB, whatever `php.ini` says: it holds
the results of every test, over 1 GB on a monorepo of 80,000 tests. The workers of ParaTest keep the limit of `php.ini`.

`PHIL_DEV_TEST_PROCESSES=<n>` runs ParaTest with `--processes=<n>` instead of one process per core, to leave the machine
to its user; `merge-lot --processes` sets it for its gates. A `--processes` among the arguments after `--` wins; PHPUnit,
in one process, ignores the variable. A value that is not a whole number from 1 is refused.

`test`, `infection` and `services test|record` run with `TMPDIR` under `var/tmp/` of the root, unless it already points
inside the root: the test kernels that keep their cache under the system's temporary directory get one per checkout,
and a clone and its worktrees can run their tests at the same time.

## staged

The pre-commit hook's gates on the files of the index: `staged php-cs-fixer` and `staged phpstan` on the PHP files
added, copied, modified or renamed, `staged twig-cs-fixer` on the Twig templates; `--in-dir=packages/`, repeatable,
keeps those under a directory. Nothing staged of the type passes. The names are read from `git diff --cached -z` and
handed to the tool as arguments of their own, after `--`, never through a shell: see
[The monorepo workflow](workflow.md#the-hooks). PHPStan runs with `--memory-limit=1G`, its parallel workers too:
under the 128 MB a `php.ini` often sets, a worker crashes. `staged phpstan` leaves out the configuration files at the
root of each package — `phil-dev.php`, `rector.php`, `arkitect.php`, `.php-cs-fixer.dist.php`,
`composer-dependency-analyser.php` —, which load the tools' own classes, as the full analysis does. PHPStan given only
files its configuration excludes says `No files found to analyse.` and fails; `staged phpstan` passes then, and when
it is left with no file at all.

`staged phpstan` reads `var/phil-dev/phpstan-staged.neon`, which it writes: the root's configuration —
`phpstan.neon`, `phpstan.neon.dist` or `phpstan.dist.neon`, the first found — included, with
`reportUnmatchedIgnoredErrors: false` over it. On part of the files, an exception may match nothing without being
unneeded: the type coverage is computed on the files analysed, and its exception for a file whose resource or closure
parameter has no native type matches only on the whole project. An exception that sets `reportUnmatched` itself keeps
its setting. The full analysis, `phil-dev phpstan`, still reports the exceptions that match nothing: a package needs no
`reportUnmatched => false` of its own for the hook.

`staged hygiene` refuses what must never be committed, in every staged file whatever its type; `--in-dir` does not
narrow it. It reads the lines the index adds, from `git diff --cached --unified=0`, without colour, external diff or text
conversion, so what was committed before is not read again:

| Refused | Where |
|---|---|
| A conflict marker: `<<<<<<<` or `>>>>>>>` at the start of a line, alone or before a space. The `=======` between them is left alone, as a Markdown heading underlines itself so. | Everywhere. |
| A file of secrets by its name: `.env.local`, `.env.<env>.local`, `.env.local.php`, `*.pem`, `*.key`, `*.p12`, `*.pfx`, `id_rsa`, `id_dsa`, `id_ecdsa`, `id_ed25519`. | Outside `tests/`. |
| A new `.env`. A Symfony application commits its defaults to `.env`, so a modified one is kept; its secrets go in `.env.local`, which git ignores. | Outside `tests/`. |
| A line with a private key (`-----BEGIN … PRIVATE KEY-----`) or a token in a published format: AWS access keys, GitHub and GitLab tokens, Slack tokens and webhooks, Stripe live keys, Google API keys, npm tokens, OpenAI and Anthropic keys. | Outside `tests/`, where the fixtures keep keys made for the tests. |
| A file whose size in the index is over the root's `'hygiene' => ['maxFileSize' => '2M']`; without that setting, no size is refused. Needs git 2.38 or later. | Everywhere. |

Each finding names the file, the line and the kind of secret, never the secret itself, which would reach the logs of
the hook; the command then fails. A key that reached a commit is to be revoked, not only removed. What it reads of the
patch is fuzzed by the `staged-hygiene` target of this package. The CI side is the
gitleaks workflow of the monorepo: see [The monorepo workflow](workflow.md#the-security-files-of-a-monorepo).

## hooks

`hooks` installs the git hooks of `captainhook.json` with CaptainHook's `install --force`, its `--git-directory` set
to the directory `git rev-parse --git-common-dir` names: the hooks land in the repository the clone and its worktrees
share, from any of them. It first checks that the checkout has CaptainHook — at `config.run.path`, by default
`vendor-bin/captainhook/vendor/bin/captainhook` — and the tool under `vendor-bin/` of each action that runs
`staged <tool>`, and fails naming the `composer bin <tool> install` of each one missing. `--check` stops after that
check. A missing or malformed `captainhook.json` fails. See
[The monorepo workflow](workflow.md#hooks-and-worktrees).

## audit, unused, normalize, twig, js

The gates added to `composer gates`, each turned off by `'gates' => ['<name>' => false]` in the root's `phil-dev.php`:
see [Quality gates](quality-gates.md). `unused` leaves out `php` for a root whose `autoload` declares no code, such as a
monorepo that only develops its members: no file of it uses PHP's own symbols. `normalize --fix`, `twig --fix` and `js
--fix` apply the fixes. `js` also runs the script tests of each package that has a `tests/js` directory, with Node.js;
`js --fix` leaves them alone. `normalize` runs Composer with `--no-interaction`: it never waits on a standard input that
a script or an agent holds open.

## quiet

`quiet`, or `composer deps:quiet`, reads the root's `composer.lock`, `require` and `require-dev`, and reports each
package whose locked version was released more than 24 months before today, by the `time` the lock records:
`--months` changes the age, `--today` the day it is counted from. Run `composer update` first: the lock records the
release of the version it holds, not of the latest one. The PSR interfaces (`psr/*`), the polyfills, the packages of the
workspace and the packages without a release time, such as those of a path repository, are left out.

A package kept on purpose is named under `quiet.ignore` of a manifest with the reason it is kept; a reason is required:
see [Configuration](configuration.md#quiet-packages). An exception that names no quiet package is reported, so that it
goes once the package releases again. The command fails while a quiet package has no exception. It is a report, not a
gate: `composer gates` does not run it.

## taint, fuzz, sbom

See [Security checks](security.md).

## twigstan, bc

`twigstan` writes `var/phil-dev/twigstan.php` and its PHPStan configuration, then runs TwigStan, advisory: it passes
whatever TwigStan finds, unless `--strict`. See [Quality gates](quality-gates.md#twig-templates). `bc` compares the
public API at `HEAD` with the latest tag of the root's `bc.tags` glob, every tag by default; a package without a tag
passes. The root must be the top level of its repository, which `git rev-parse --show-toplevel` tells in a worktree as
in a clone. In a monorepo, each member is compared with the highest tag of its split repository: its `split.repository`,
else the root's `bc.repository`, where `{package}` stands for the member's directory. A scratch repository under
`var/phil-dev/bc/` fetches the tag, commits the member's directory at `HEAD` on top of it, reading the objects of the
monorepo, and the checker runs there, then the scratch repository is removed. `--package` narrows the members; a member
without a split repository is left out. The checker installs each revision from Packagist: a class a sibling only has
in the monorepo is reported as skipped.

## bench, bench:worker

See [Benchmarks](benchmarks.md).

## split, merge-lot, lint-docs, hotspots

See [The monorepo workflow](workflow.md).

## lint-apps, lsp, doctrine:audit

See [Quality gates](quality-gates.md#the-functional-test-applications),
[Quality gates](quality-gates.md#the-diagnostics-of-symfony-language-tools) and
[Quality gates](quality-gates.md#doctrine-doctor).

## utc:convert

A package that moves its instants from `datetime_immutable` to `datetime_utc_immutable` (see
[Quality gates](quality-gates.md#an-instant-is-stored-in-utc)) leaves behind the rows it wrote as the wall time of the
timezone PHP ran in. `utc:convert` rewrites them as the same instants in UTC; its CHANGELOG names the command and the
columns:

```shell
vendor/bin/phil-dev utc:convert phil_feature_flags_state.updated_at --from=America/Toronto --url="$DATABASE_URL"
vendor/bin/phil-dev utc:convert phil_feature_flags_state.updated_at --from=America/Toronto --url="$DATABASE_URL" --force
```

Each argument names a column as `<table>.<column>`, plain identifiers only. The database comes from `--url`, else from
`DATABASE_URL`: a Doctrine URL of MySQL, MariaDB, PostgreSQL or SQLite. `--from` is the timezone the rows were written in,
the `date.timezone` of the servers that wrote them.

Without `--force` nothing is written: the command counts, for each column, the distinct values and the rows that would
change. With `--force` each column changes in one transaction. Every distinct value is read as a wall time of the
timezone and written as the same instant in UTC, by one `UPDATE … WHERE column = old` per value, with no need of a primary
key. The values move in the direction of their shift, the latest first when they move later, so no value is converted
twice; a column whose values would move both ways, from a timezone that was once on each side of UTC, is refused before
anything is written. A wall time the timezone repeats when the clock goes back is read as its first occurrence, and one
it skips is moved forward by the gap; the report counts both. Fractions of a second are kept.

Run it once, while nothing writes to the columns, before the new version serves: a value already in UTC would move
again. A database error, a name that is no identifier or a value that is no wall time stops the command with code 1,
and the column it was converting stays as it was.

## services, php, matrix

See [Real servers](services.md), [HTTP recordings](http-recordings.md) and [The version matrix](version-matrix.md).
`php` runs a command in the Docker image of a PHP version of the matrix, with the project at `/app`, the neighbours its
path repositories name mounted read-only, and, from a git worktree, the worktree's repository mounted read-only at the
path its `.git` file names and `/app` declared safe to git: `phil-dev php floor -- php vendor/bin/phil-dev infection
--changed` runs from a worktree as from the main checkout.
