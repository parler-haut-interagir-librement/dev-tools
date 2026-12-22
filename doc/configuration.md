# Configuration

## Layering

Every configuration has three layers:

1. **The shared configuration**, in `config/` of this package: the rules every PHIL and Tilttek package follows.
2. **The thin file** at the root of a project, written by `init`: it calls the shared configuration with its own
   directory, and holds what only the project needs — a Symfony container for PHPStan, a rule of its own.
3. **`phil-dev.php`**, in the root and in each package: the package's paths and its exceptions, nothing else.

The shared configurations read every `phil-dev.php` themselves, so adding a package to a monorepo adds a directory and
touches no file of the root: several batches can work at once in their own worktrees without conflicts.

| Tool | Thin file | How it is layered |
|---|---|---|
| PHP-CS-Fixer | `.php-cs-fixer.dist.php` | Calls `config/php-cs-fixer.php`, which returns the `Config`. |
| Rector | `rector.php` | Calls `config/rector.php`, which returns the `RectorConfigBuilder`. |
| Arkitect | `arkitect.php` | Calls `config/arkitect.php`, which returns the closure Arkitect runs. |
| PHPStan | `phpstan.neon` | Includes `config/phpstan.neon`, which includes the forbidden calls and the paths of the workspace. |
| Deptrac | none | `phil-dev deptrac` generates the configuration; the root may add its own files. |
| Infection | none | `phil-dev infection` generates the configuration: Infection has no includes. |
| PHPUnit | `phpunit.dist.xml` | Written whole by `init`, with globs for the packages of a monorepo. |
| PHPBench | `phpbench.json` | Includes `config/phpbench.json`. |
| Psalm | none | `phil-dev taint` generates the configuration of the taint analysis. |
| TwigStan | none | `phil-dev twigstan` generates its configuration and its PHPStan configuration. |
| Twig-CS-Fixer | none | The tool's standard, on the template directories. |
| Biome | none | `phil-dev js` generates the configuration. |
| churn-php | none | `phil-dev hotspots` generates the configuration. |
| cspell, markdownlint, Vale | none | `phil-dev lint-docs` generates their configurations. |
| CaptainHook | `captainhook.json` | Written whole by `init`. |

PHPStan reads the workspace through a file generated under `var/phil-dev/`, because it keys its cache on the content of
its configuration files and would otherwise miss a change in a `phil-dev.php`.

## phil-dev.php

A PHP file that returns an array. Every section is optional; paths are relative to the file.

```php
<?php

declare(strict_types=1);

return [
    'status' => 'active',
    'paths' => ['src', 'tests'],
    'phpstan' => [
        'includes' => ['extension.neon'],
        'excludePaths' => ['src/Generated/*'],
        'ignoreErrors' => [
            // why, in one sentence
            ['identifier' => 'argument.type', 'path' => 'src/Legacy.php'],
        ],
    ],
    'rector' => ['skip' => [SomeRector::class => ['src/Legacy.php']]],
    'cs' => ['exclude' => ['Generated']],
    'infection' => [
        'excludes' => ['Infrastructure'],
        'mutators' => ['IncrementInteger' => ['ignoreSourceCodeByRegex' => ['private const int MAX_.*']]],
        'timeout' => 60,
    ],
    'deptrac' => ['allow' => ['^League\\\\Uri\\\\.*']],
    'arkitect' => ['namespaces' => ['Legacy'], 'rules' => static fn (): array => []],
    'docs' => ['public' => false, 'language' => 'en', 'words' => ['Example'], 'translations' => 'blocking'],
    'gates' => ['js' => false],
    'phpunit' => ['parallel' => true],
    'psalm' => ['excludes' => ['src/Generated'], 'suppress' => ['TaintedHtml' => ['src/RawRenderer.php']]],
    'fuzz' => ['targets' => ['markup' => 'tests/Fuzz/markup.php'], 'budget' => 60],
    'bench' => ['threshold' => 10, 'worker' => ['script' => 'tests/Bench/worker.php']],
    'bc' => ['tags' => 'v*', 'repository' => 'https://github.com/parler-haut-interagir-librement/{package}.git'],
    'split' => ['repository' => 'git@github.com:parler-haut-interagir-librement/example.git'],
    'twig' => ['paths' => ['templates'], 'loader' => 'tests/twig-loader.php'],
    'js' => ['paths' => ['assets/controllers'], 'rules' => ['style' => ['noNonNullAssertion' => 'off']]],
    'unused' => ['ignore' => ['symfony/polyfill-php86']],
    'quiet' => ['ignore' => ['acme/finished-format' => 'Finished: the format it reads no longer changes.']],
    'hotspots' => ['files' => 10, 'since' => 'One year ago'],
];
```

| Section | Key | Meaning |
|---|---|---|
| `status` | | `active`, the default, or `planned`: a package being written; see [Planned packages](#planned-packages). |
| `paths` | | The directories and files the tools read; `src` and `tests` by default. |
| `packages` | | Root only: the globs of the members of a monorepo; `packages/*` by default. |
| `phpstan` | `includes` | Extensions of the package that PHPStan loads, such as the PHPStan extension a library ships. |
| | `excludePaths` | Paths PHPStan leaves out. |
| | `ignoreErrors` | The package's exceptions, each with a reason; unmatched ones fail. |
| `rector` | `skip` | Rules, paths, or rules with the paths they skip. |
| `cs` | `exclude` | Paths PHP-CS-Fixer leaves out, relative to each directory read. |
| | `rules` | Root only: rules added to or changed in the shared code style. |
| `infection` | `directories` | The source directories; those of `autoload` by default. |
| | `excludes` | Paths left out of mutation, relative to each source directory. |
| | `mutators` | The named exceptions of the package, merged with the others. |
| | `memoryLimit` | The memory limit of Infection and of its initial test run, read from the root only: a `php.ini` limit such as `4G`, `512M` or `-1`; `4G` by default. |
| | `timeout` | The seconds a mutant's tests may take, a positive integer; Infection's 10 by default. The longest of the packages analysed wins; see [Quality gates](quality-gates.md#infection). |
| | `testFrameworkOptions` | Root only: the PHPUnit options; `--testsuite=Unit` by default. |
| `hygiene` | `maxFileSize` | Root only: the size over which `staged hygiene` refuses a file, such as `500K` or `2M`; none by default. |
| `deptrac` | `allow` | The dependencies the package is allowed besides the default; see [Dependencies](dependencies.md). |
| | `layers`, `ruleset` | Layers of the package's own, and rules replacing the defaults of a layer. |
| | `integrations` | Whether a bundle has its `Integration` layer, or the list of directories that layer gathers (`['Infrastructure/Doctrine']`), relative to its namespace; by default, whether it has an `Integration` directory. See [Dependencies](dependencies.md#optional-integrations). |
| | `default`, `configs` | Root only: the default replaced; extra Deptrac configurations. |
| `arkitect` | `namespaces` | Namespaces admitted besides those of `autoload`. |
| | `rules` | A callable returning extra Arkitect rules. |
| `docs` | `public` | Set once the package is split to its public repository: the CHANGELOG may then use every section, and the French mirror blocks unless `translations` says otherwise. A CHANGELOG that dates a release (`## [8.2.0] - 2026-11-29`) may use every section without it. |
| | `forbidden` | Root only: regular expressions of the terms no package names. |
| | `language` | `en`, the default, or `fr`: the language cspell reads; Vale reads English only. The root's is its members' default. |
| | `words` | Words cspell accepts besides the shared list; the root's apply to every member. |
| | `markdownlint` | Root only: markdownlint rules over the shared ones. |
| | `translations` | `blocking` or `advisory`: whether the failures of `check-translations` stop the gate. A package's value wins over the root's; without either, a public package blocks and any other is advisory; see [Quality gates](quality-gates.md#while-the-existing-packages-catch-up). |
| | `twins` | `blocking` or `advisory`, the default: whether a document at the root without its French twin (`CHANGELOG.fr.md`…) stops the gate of a blocking package. A package's value wins over the root's; see [Quality gates](quality-gates.md#the-french-twins-at-the-root). |
| `gates` | `audit`, `unused`, `normalize`, `twig`, `js`, `apps`, `lsp`, `doctrine` | Root only: `false` turns that gate off. |
| `apps` | `skip` | The kernels of the functional test applications `lint-apps` leaves out, by class name; see [Quality gates](quality-gates.md#the-functional-test-applications). |
| `doctrine` | `skip` | The kernels of the functional test applications `doctrine:audit` leaves out, by class name. |
| | `fail_on` | Root only: the severity of a new finding that fails `doctrine:audit`, `info`, the default, `warning` or `critical`; see [Quality gates](quality-gates.md#doctrine-doctor). |
| `phpunit` | `parallel` | Root only: `false` runs the tests with PHPUnit instead of ParaTest. |
| `psalm` | `excludes` | Paths the taint analysis leaves out. |
| | `suppress` | An issue type, such as `TaintedHtml`, with the paths where it is a reviewed exception. |
| `fuzz` | `targets` | A name and the PHP file of each fuzz target. |
| | `budget`, `corpus` | The seconds each target is fuzzed for, 60 by default; the corpus directory, `tests/Fuzz/corpus` by default. |
| `bench` | `threshold` | Root only: the slowdown `bench:compare` allows, in percent of the mode; 10 by default. |
| | `worker` | The `script`, `requests` and `warmup` of the worker-mode benchmark. |
| `bc` | `tags` | Root only: the glob of the tags `bc` compares with; every tag by default. |
| | `repository` | Root of a monorepo only: the URL of the split repositories, `{package}` standing for a member's directory, for the members without a `split.repository`. |
| `split` | `repository`, `branch`, `prefix` | Where a finished member is split to, its branch, and its directory in a target monorepo. |
| | `snyk` | Root only: `true` in a public monorepo makes `split --security-files` add the Snyk policy and workflow; see [The monorepo workflow](workflow.md#snyk-on-a-public-monorepo). |
| `twig` | `paths`, `loader` | The template directories; a PHP file returning the `Twig\Environment` TwigStan compiles with. |
| `js` | `paths`, `rules` | The script directories; Biome rules by group. |
| | `biome` | Root only: the Biome version downloaded. |
| `unused` | `ignore` | Packages composer-unused leaves out, used only through configuration; `php` is, for a root without code. |
| `quiet` | `ignore` | Locked packages kept without a release for more than 24 months, each mapped to its reason; see [Quiet packages](#quiet-packages). |
| `hotspots` | `files`, `since` | Root only: how many files churn-php shows, and from when it reads the history. |

## A monorepo

The root's `phil-dev.php` lists its own paths and the globs of its members. Two more pieces avoid every central list:

- **Autoloading**: the root's `composer.json` loads the members' classes from their own `composer.json` with
  `"autoload-dev": {"files": ["vendor/phil/dev-tools/resources/autoload-members.php"]}`, instead of listing each
  namespace. The members' PSR-4 prefixes are added to Composer's `ClassLoader` of the root, so that the tools that ask
  it where a class lives (`findFile()`, `getPrefixesPsr4()`) find them too.
- **Narrowing**: `PHIL_DEV_PACKAGES=tilttek-quests,tilttek-quests-bundle composer gates` runs every gate on those
  members only; the generated rules still know every package, so the result is the same as in a full run. A member is
  named by its directory, its path from the root, its Composer name (`tilttek/quests`) or its Composer name with a dash
  for the slash (`tilttek-quests`); the root, by its Composer name alone. The tests follow: `test` leaves out the suites
  of the other members, and the root's globs that match outside every member, such as `data/*/tests/Unit`, unless the
  root is named too.

## Quiet packages

`phil-dev quiet` reports the locked packages without a release for more than 24 months (see
[Commands](commands.md#quiet)). A package kept on purpose — a finished library, a format that no longer changes — is
named under `quiet.ignore` with the reason it is kept:

```php
return [
    'quiet' => ['ignore' => ['acme/finished-format' => 'Finished: the format it reads no longer changes.']],
];
```

Every manifest analysed counts, the root's and those of the members. A reason is required: an empty one, or a list of
names without reasons, is refused. An exception for a package that is no longer quiet is reported, to be removed.

## Planned packages

A package being written keeps `'status' => 'planned'` in its `phil-dev.php`: its skeleton, a README that describes
what it will do, and a smoke test, written by `phil-dev new --planned` (see [The package skeleton](skeleton.md#a-planned-package)).
It is incubated with the other members: every gate checks it, as it checks an active package.

While the code of the active packages is what a run is about, the planned ones are left out:

```sh
PHIL_DEV_SKIP_PLANNED=1 composer gates
vendor/bin/phil-dev check-docs --skip-planned
```

- `PHIL_DEV_SKIP_PLANNED` accepts `1`, `true`, `yes` and `on`; any other value, or none, keeps the planned packages.
- `--skip-planned`, which every `phil-dev` command takes, sets the variable for the tools the command starts.
- Each `phil-dev` command that leaves them out first writes, on the error output, how many it skipped and which:
  `Skipped 2 planned packages: phil/a, tilttek/b.`
- The configurations of PHP-CS-Fixer, Rector, PHPStan and Arkitect read the variable through `Tooling`, so the
  Composer scripts that call those tools directly leave the planned packages out too, without a word.
- `test` and `infection` run with `var/phil-dev/phpunit/phpunit.xml`: the root's PHPUnit configuration, each relative
  path made absolute, each skipped package excluded from every suite and from the source.
- A command still works on a planned package named as its argument, and the root is never skipped.
- The variable combines with `PHIL_DEV_PACKAGES`: the members it names, less the planned ones.
