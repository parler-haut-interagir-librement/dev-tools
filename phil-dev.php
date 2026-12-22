<?php

declare(strict_types=1);

use Phil\DevTools\Command\InfectionCommand;
use Phil\DevTools\Command\WorkspaceCommand;
use Phil\DevTools\Config\PhpUnitConfig;
use Phil\DevTools\Matrix\Version;
use Phil\DevTools\Process\LocalProcessRunner;
use Phil\DevTools\Rector\BenchAnnotations;
use Phil\DevTools\Testing\FreePort;
use Phil\DevTools\Translation\PluralCategories;
use Rector\Php55\Rector\String_\StringClassNameToClassConstantRector;

/*
 * What phil/dev-tools reads of itself: it is checked through its own shared configurations.
 */
return [
    'paths' => ['src', 'tests', 'config', 'bin/phil-dev'],
    'phpstan' => [
        // These load the classes of PHP-CS-Fixer, Rector, Arkitect and Twig, which only their own vendor-bin has.
        // The fuzz targets run inside nikic/php-fuzzer, which gives them `$config`. The script of lint-apps runs with
        // the autoloader of the workspace it lints, whose Symfony kernel and console this package does not require. The
        // common Castor tasks run inside Castor, which gives them its functions; what they decide is in `src/Castor`.
        // The normalize script loads composer-normalize from its own vendor-bin, and the fuzz launcher php-fuzzer from
        // its own: both are tested by running them. The script of doctrine:audit, also tested by running it, calls the
        // protected methods of the kernel it runs in from a closure bound to it.
        'excludePaths' => ['resources/doctrine/audit.php', 'resources/castor/tasks.php', 'resources/normalize/composer-json.php', 'config/arkitect.php', 'config/php-cs-fixer.php', 'config/rector.php', 'config/twig-loader.php', 'tests/Fuzz/*', 'resources/lint/app.php', 'resources/fuzz/php-fuzzer.php'],
    ],
    'rector' => [
        // The rule on the queries of Doctrine and its test name Doctrine's classes by strings: this package requires
        // DBAL for its tests only and not the ORM, whose classes Rector finds in the stand-ins of the test fixtures.
        'skip' => [StringClassNameToClassConstantRector::class => ['src/PhpStan/Rules/SqlLiteralRule.php', 'tests/Unit/PhpStan/Rules/SqlLiteralRuleTest.php']],
    ],
    'deptrac' => [
        // The recorder of HttpRecording is the PHPUnit bridge's: the helper only exists for the tests of packages.
        // The member autoloader adds its prefixes to Composer's ClassLoader, which every Composer project holds.
        // The PHPStan rules of this package run inside PHPStan, on the classes of its parser, and its Rector rule inside
        // Rector. The rule on logger calls names the PSR-3 interface by its `::class`, a string that loads nothing. The
        // route smoke test is a trait of the test cases of packages, which name its data provider with the attribute of
        // PHPUnit. The Mate tools carry the attribute of Symfony AI Mate, which loads them in its own process. The query
        // log of the budget tests is a DBAL middleware, which the test kernel of a package that has Doctrine loads.
        'allow' => ['^Doctrine\\\\DBAL\\\\Driver.*', '^Symfony\\\\AI\\\\Mate\\\\Attribute\\\\.*', '^Symfony\\\\Bridge\\\\PhpUnit\\\\.*', '^PHPUnit\\\\Framework\\\\Attributes\\\\.*', '^Composer\\\\Autoload\\\\ClassLoader$', '^PHPStan\\\\.*', '^PhpParser\\\\.*', '^Rector\\\\.*', '^Psr\\\\Log\\\\LoggerInterface$'],
    ],
    // The loader of YAML catalogs of symfony/translation parses them with symfony/yaml, which no class names here.
    'unused' => ['ignore' => ['symfony/yaml']],
    // The tooling is public: its French mirror and its French twins at the root block the gate.
    'docs' => ['public' => true, 'twins' => 'blocking'],
    'fuzz' => [
        // The reader of the kernels of functional test applications, the rules of a Composer archive, the regex
        // generator, what merge-lot reads of its lock and of git, the reader of the arguments of ICU messages, and what
        // staged hygiene reads of the patch of the index, from the seeds of tests/Fuzz/corpus/<target>.
        'targets' => ['test-kernels' => 'tests/Fuzz/test-kernels.php', 'archive-rules' => 'tests/Fuzz/archive-rules.php', 'regex-generator' => 'tests/Fuzz/regex-generator.php', 'merge-lock' => 'tests/Fuzz/merge-lock.php', 'icu-arguments' => 'tests/Fuzz/icu-arguments.php', 'staged-hygiene' => 'tests/Fuzz/staged-hygiene.php'],
    ],
    'infection' => [
        // Infection reflects the classes it mutates, and only the vendor-bin of Rector has the parent of this one: what it
        // decides is in `BenchAnnotations`.
        'excludes' => ['Rector/BenchAnnotationToAttributeRector.php'],
        'mutators' => [
            // The two numbers of a version, matched as digits when the matrix is read, multiply the same as strings.
            // A port read from the variable, matched as one to five digits, is compared with 65535 as a number either way.
            // The first line of a hunk, matched as digits, numbers the added lines the same as a string: `++` and `%d`
            // read it as a number, and no added line follows a hunk that starts at 0.
            // The count of COUNT(*) always validates as an integer, so filter_var() never gives false to cast.
            'CastInt' => ['ignore' => [Version::class.'::id'], 'ignoreSourceCodeByRegex' => ['.*\(int\) \$value > self::HIGHEST.*', '.*\$number = \(int\) \$hunk\[1\];', '.*\(int\) filter_var\(\$count, .*']],
            // The root a command runs on exists, so realpath() never returns false for it; a document DOM has loaded
            // always saves.
            // The name of a socket that has just been bound is a string: it is false only for a socket already closed.
            // The patterns of the benchmark annotations are constants, whose replacement never fails: no null to cast.
            'CastString' => ['ignore' => [BenchAnnotations::class.'::convertDoc', BenchAnnotations::class.'::replaceDoc', WorkspaceCommand::class.'::testEnvironment', PhpUnitConfig::class.'::generated'], 'ignoreSourceCodeByRegex' => ['.*\$name = \(string\) stream_socket_get_name.*']],
            // The elements of a document are read into a list whose keys are 0, 1, 2… either way: preserving them changes nothing.
            'FalseValue' => ['ignore' => [PhpUnitConfig::class.'::expand']],
            // A timeout a nanosecond longer or shorter, reached at its instant or the one after, cannot be told apart.
            // The first port found free is the same whether one probe is asked for, none or two, and the two ports read are
            // the same whether a third is probed or not. The bounds of the seed a draw gives cannot be told apart by a test:
            // the draw is random. A duration in JSON rounded to the millisecond or to a tenth of it reads the same to its
            // reader, and no test sees a run take the same time twice.
            'IncrementInteger' => ['ignoreSourceCodeByRegex' => ['.*round\(\(hrtime\(true\) - \$(this->)?started\) / 1e9, 3\).*', '.*\$timeout \* 1_000_000_000;', '.*\(hrtime\(true\) - \$start\) / 1_000_000;', '.*FreePort::several\(2\);', '.*return self::several\(1, \$host\)\[0\];', '.*random_int\(1, self::MAX_SEED\).*']],
            // A Unicode property is kept without `u` when its range ends in printable ASCII: each range of the table lies
            // wholly inside it or wholly beyond it, and none ends on the last printable character, so its start tells the
            // same as its end, and `<` the same as `<=`.
            // The plural of a locale is the same for -1 as for 1, and no locale of ICU keeps a category for 1000 alone, so the
            // numbers asked about, from 0 to 1000, give the same categories from -1 or up to 999. The quote that opens a
            // literal is followed by `{`, `}`, `|` or `#`, never by an apostrophe: reading on from the next character or
            // the one after it finds the same closing apostrophe.
            'DecrementInteger' => ['ignoreSourceCodeByRegex' => ['.*round\(\(hrtime\(true\) - \$(this->)?started\) / 1e9, 3\).*', '.*\$timeout \* 1_000_000_000;', '.*\(hrtime\(true\) - \$start\) / 1_000_000;', '.*\$range\[1\] <= self::LAST\).*', '.*\$number = 0; \$number <= self::LAST;.*', '.*for \(\$this->offset \+= 2; .*', '.*return self::several\(1, \$host\)\[0\];', '.*random_int\(1, self::MAX_SEED\).*']],
            'LessThanOrEqualTo' => ['ignoreSourceCodeByRegex' => ['.*\$range\[1\] <= self::LAST\).*', '.*\$number = 0; \$number <= self::LAST;.*']],
            // A value kept as `false` is as set as `true` for isset(). The plural categories are kept by the instance for
            // speed alone: a test sees the same answer either way.
            'TrueValue' => ['ignoreSourceCodeByRegex' => ['.*\$reported\[\$name\] = true;.*']],
            'AssignCoalesce' => ['ignore' => [PluralCategories::class.'::of']],
            'GreaterThanOrEqualTo' => ['ignore' => [LocalProcessRunner::class.'::run']],
            // A value equal to its conversion is no change: the changes `utc:convert` orders never hold one.
            'GreaterThan' => ['ignoreSourceCodeByRegex' => ['.*=> \$converted > \$value, .*']],
            // A type that is all objects is never an array too: before the arrays of a context are read, nothing has been
            // found, so keeping it or not changes nothing.
            'ArrayItemRemoval' => ['ignoreSourceCodeByRegex' => ['.*\$found = \[\.\.\.\$found, \.\.\.\$this->objectsIn\(\$array->getIterableValueType\(\).*']],
            // Closing a finished process frees its resource, and the pause between two looks spares the processor: a
            // test sees neither. The status cache of PHP is cleared before the lock's time is read, against a lock another
            // merge moved since the last look; PHPUnit's process keeps no such cache across a file changed from outside,
            // so no test can tell it from its absence.
            // Every probe of a port is closed when the function that holds them returns, so closing them in a `finally`, one by
            // one, frees them no sooner for anything a test can bind.
            'UnwrapFinally' => ['ignore' => [FreePort::class.'::several']],
            'Foreach_' => ['ignore' => [FreePort::class.'::several']],
            // A package on its own is reloaded as itself, its own name for the only package analysed, which is all it holds either way;
            // and the names reach a test that only asks whether one is among them, as a list or as a map.
            // The timezones of the passes are only walked by foreach: without their duplicates, keyed 0, 2 or 0, 1, the
            // passes are the same.
            'ReturnRemoval' => ['ignore' => [InfectionCommand::class.'::owners']],
            'UnwrapArrayValues' => ['ignore' => [InfectionCommand::class.'::owners'], 'ignoreSourceCodeByRegex' => ['.*return array_values\(array_unique\(\$timezones\)\);', '.*\$variables = array_values\(.*', '.*\$missing = array_values\(.*', '.*return array_values\(array_filter\(\$this->workspace->members.*', '.*\$names = array_values\(array_diff\(\$names, \$rootNames\)\);']],
            // The members left out only reach loops, which read each one whatever its key.
            // What is left of the names once the root's is taken out only reaches a loop, which reads each name whatever its key.
            // The variables of a compiled route are all names, never numbers, and the keys of the keys given are only
            // compared as strings by array_diff(): PHPStan asks for the filter and the cast to know the types, and the
            // code behaves the same without them.
            'UnwrapArrayFilter' => ['ignoreSourceCodeByRegex' => ['.*\$variables = array_values\(array_filter\(.*']],
            'UnwrapArrayMap' => ['ignoreSourceCodeByRegex' => ['.*array_diff\(array_map\(strval\(\.\.\.\), array_keys\(\$given\)\).*']],
            // The members are sorted by directory, so a member whose directory is the start of another's comes first and the
            // longer one, tested later, takes the file back: the slash only keeps the first from being the last match.
            // A socket server on an address with no scheme is a TCP one.
            'ConcatOperandRemoval' => ['ignore' => [InfectionCommand::class.'::owners'], 'ignoreSourceCodeByRegex' => ['.*stream_socket_server\(.tcp://.*']],
            'FunctionCallRemoval' => ['ignoreSourceCodeByRegex' => ['proc_close\(\$process\);', 'usleep\(self::POLL_MICROSECONDS\);', 'clearstatcache\(true, \$this->path\);']],
        ],
    ],
];
