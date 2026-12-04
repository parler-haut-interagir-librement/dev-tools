# The version matrix

Every package is tested on two versions of PHP and of Symfony, which `config/matrix.json` lists; `phil-dev matrix`
prints them. No script names a version: the PHP range of PHPStan, the images of `phil-dev php`, the Symfony version of
`check-packages --symfony` and the constraints of the skeleton all read this file.

```json
{
    "php": [
        {"version": "8.5", "status": "floor", "image": "php:8.5-cli"},
        {"version": "8.6", "status": "next", "image": "php:8.6-cli"}
    ],
    "symfony": [
        {"version": "8.2", "status": "floor"}
    ],
    "timezones": ["America/Toronto", "Asia/Kathmandu"]
}
```

`timezones` lists the timezones the tests also pass in, each a name PHP knows: `phil-dev test --timezones`, or
`composer test:timezones`, runs the suites once in each. America/Toronto is behind UTC, and Asia/Kathmandu ahead of it
by a fraction of an hour: a test that holds only in UTC fails in one of them.

## The policy

- **The floor** is the version the packages enforce: `"php": ">=8.5"`, `"symfony/…": "^8.2"`.
- **The next version** is added from its first release candidate, and supported before it is enforced: the constraints
  already allow it, and the tests, PHPStan and the standalone check run on it.
- **The floor is raised** only in a new release of the packages, once the next version reaches its first patch
  release for a Symfony minor version (Symfony 8.3.1), or its third for a Symfony major version or for PHP (Symfony
  9.0.3, PHP 8.6.3): Symfony minor versions come every six months, so waiting for their x.y.3 would leave too little
  time before the next one. The old floor then leaves the matrix.

The matrix therefore holds one floor and at most one next version for each product.

## Adding a version at its RC1

1. Add it to `config/matrix.json` with `"status": "next"` and, for PHP, its image (`php:8.6-rc-cli`).
2. Build its image and run the tests: `vendor/bin/phil-dev php next --build`, then `composer test:next` and
   `composer packages:next` in a monorepo; for Symfony, `vendor/bin/phil-dev check-packages --symfony=next`.
3. Fix what fails on the next version without breaking the floor. A deprecation of the next version fails the tests.
4. Move the image to the release (`php:8.6-cli`) when the version is released.

## Enforcing it at its x.y.1 or x.y.3

1. In a new release of the packages, raise the constraints: `"php": ">=8.6"`, `"symfony/…": "^8.3"`.
2. In `config/matrix.json`, give the version `"status": "floor"` and remove the old floor.
3. Run every gate; the skeleton and `init` write the new floor from then on.

## Running on a version

```sh
vendor/bin/phil-dev php next                                       # PHPUnit
vendor/bin/phil-dev php 8.6 -- php vendor/bin/phil-dev check-packages
vendor/bin/phil-dev php next -- php vendor/bin/phil-dev infection
vendor/bin/phil-dev check-packages --symfony=next
```

`phil-dev php` builds `resources/php/Dockerfile` from the image of the version — with intl, sodium, openssl, zip,
pdo_mysql, pdo_pgsql, pdo_sqlite, mbstring, gd with JPEG, PNG, WebP and AVIF, and pcntl, the `sqlite3` command,
liblouis 3.39.0 — its `lou_translate` command and its tables, for the integration tests of a braille translator —,
Composer, and pcov, or Xdebug in coverage mode where pcov does not build yet; liblouis and the coverage driver are
each built from a released tag checked against the commit the Dockerfile pins — and runs the command with the project
mounted at `/app`. liblouis is built in a stage of its own, since the Debian package of the base image is older than
3.39.0, the oldest release a braille translator accepts; the build fails when the installed `lou_translate` reports
an older version or its tables are missing. Every deprecation is reported
and fails the tests, which run with `failOnDeprecation`. The project's `vendor/` is shared with the host.

The image carries, in its label `phil-dev.recipe`, the SHA-256 of the Dockerfile it was built from. When the Dockerfile
of the installed `phil/dev-tools` differs — a newer version added an extension or a program —, `phil-dev php` builds
the image again before running the command; `--build` builds it again in any case. An image built before the label
existed has none, and is built again on its first run.

Each directory outside the project that a path repository of its `composer.json` names is mounted read-only where its
relative URL reaches from `/app` — `../../Phil/phil-prerelease/packages/*` at `/Phil/phil-prerelease/packages`, since
`..` stops at the container's root — or at its own absolute path: a monorepo that installs the packages of a
neighbouring one, and `phil/dev-tools` beside it, install and run in the container as on the host.

When the project is a git worktree, its `.git` is a file whose `gitdir:` names the directory of the worktree under
`.git/worktrees/` of its repository, outside the project. That repository — the directory the worktree's `commondir`
names — is mounted read-only at the path the `.git` file names, or, for a relative one, where it reaches from `/app`,
so that git resolves the `.git` file in the container as on the host. The container's environment declares `/app` a
safe directory to git (`GIT_CONFIG_COUNT=1`, `GIT_CONFIG_KEY_0=safe.directory`, `GIT_CONFIG_VALUE_0=/app`), which leaves
the host's git configuration alone. `git -C /app rev-parse HEAD` and `phil-dev infection --changed` run in the
container from a worktree as from the main checkout. An ordinary checkout, whose `.git` is a directory `/app` already
shows, mounts nothing more. A `.git` file that cannot be read, or whose `gitdir:` names anything but a directory under
the `worktrees/` of the repository its `commondir` names — a submodule's, a missing one —, is reported on the error
output, and the command runs without that mount. The repository is mounted through `--mount`, not `--volume`: some
engines misread a `--volume` whose source and target are the same path.

PHPStan's temporary directories — the `tmpDir` of the root's `phpstan.neon`, or of its `phpstan.dist.neon`, when it is
a path inside the project, `var/phpstan` otherwise, and `var/phpstan-witnesses` — are replaced in the container by
directories of its own, `var/phil-dev/php/<version>/var-phpstan` and the like. PHPStan keys its reflection cache by
the PHP version it analyses for, not by where its phar lies, and stores the absolute path of the stubs inside the phar:
a cache the host wrote sends the container to a stub under `/Users/…`, which stops the run with the internal error
`… standard_10.stub" is not a file`. The temporary directory of the tests, `var/tmp`, and Infection's,
`var/infection/tmp`, are replaced the same way, by `var/phil-dev/php/<version>/var-tmp` and
`var/phil-dev/php/<version>/var-infection-tmp`: the test kernels compile their containers with the paths of the
checkout, `/app` in the container and the host's path outside, and neither may read the other's. The full analysis on
the next PHP runs as:

```bash
vendor/bin/phil-dev php next -- php vendor-bin/phpstan/vendor/bin/phpstan analyse --no-progress --memory-limit=1G
```

`check-packages --symfony` pins, in each temporary copy, the `symfony/*` requirements written at the floor to the version
chosen, and installs with release candidates allowed, so that a package is tested on the next Symfony without touching
its `composer.json`. A monorepo's own tests run with the root's installed Symfony; the standalone check is the run on
another Symfony.

Infection runs on the floor once per batch, on the files changed, and on the whole code on both versions weekly and
before each release: see [Quality gates](quality-gates.md#infection).
