<!-- phil-dev source-sha256=2181212affded381625b3ac8903dae59c7069732e4d9313d769598f657575b4f -->
# Configuration

## L'empilement

Chaque configuration a trois couches :

1. **La configuration commune**, dans le `config/` de ce paquet : les règles que suit chaque paquet PHIL et Tilttek.
2. **Le mince fichier** à la racine d'un projet, écrit par `init` : il appelle la configuration commune avec son
   propre dossier, et contient ce dont seul le projet a besoin — un conteneur Symfony pour PHPStan, une règle à lui.
3. **`phil-dev.php`**, à la racine et dans chaque paquet : les chemins du paquet et ses exceptions, rien d'autre.

Les configurations communes lisent elles-mêmes chaque `phil-dev.php`, si bien qu'ajouter un paquet à un monodépôt
ajoute un dossier et ne touche aucun fichier de la racine : plusieurs lots peuvent travailler en même temps dans leurs
propres *worktrees* sans conflit.

| Outil | Mince fichier | Comment il s'empile |
|---|---|---|
| PHP-CS-Fixer | `.php-cs-fixer.dist.php` | Appelle `config/php-cs-fixer.php`, qui renvoie la `Config`. |
| Rector | `rector.php` | Appelle `config/rector.php`, qui renvoie le `RectorConfigBuilder`. |
| Arkitect | `arkitect.php` | Appelle `config/arkitect.php`, qui renvoie la fermeture qu'exécute Arkitect. |
| PHPStan | `phpstan.neon` | Inclut `config/phpstan.neon`, qui inclut les appels interdits et les chemins de l'espace de travail. |
| Deptrac | aucun | `phil-dev deptrac` génère la configuration ; la racine peut ajouter ses propres fichiers. |
| Infection | aucun | `phil-dev infection` génère la configuration : Infection n'a pas d'inclusions. |
| PHPUnit | `phpunit.dist.xml` | Écrit en entier par `init`, avec des motifs pour les paquets d'un monodépôt. |
| PHPBench | `phpbench.json` | Inclut `config/phpbench.json`. |
| Psalm | aucun | `phil-dev taint` génère la configuration de l'analyse de propagation. |
| TwigStan | aucun | `phil-dev twigstan` génère sa configuration et sa configuration PHPStan. |
| Twig-CS-Fixer | aucun | Le standard de l'outil, sur les dossiers de gabarits. |
| Biome | aucun | `phil-dev js` génère la configuration. |
| churn-php | aucun | `phil-dev hotspots` génère la configuration. |
| cspell, markdownlint, Vale | aucun | `phil-dev lint-docs` génère leurs configurations. |
| CaptainHook | `captainhook.json` | Écrit en entier par `init`. |

PHPStan lit l'espace de travail par un fichier généré sous `var/phil-dev/`, parce qu'il indexe son cache sur le contenu
de ses fichiers de configuration et manquerait sinon un changement dans un `phil-dev.php`.

## phil-dev.php

Un fichier PHP qui renvoie un tableau. Chaque section est facultative ; les chemins sont relatifs au fichier.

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

| Section | Clé | Sens |
|---|---|---|
| `status` | | `active`, la valeur par défaut, ou `planned` : un paquet en cours d'écriture ; voir [Les paquets prévus](#les-paquets-prévus). |
| `paths` | | Les dossiers et les fichiers que lisent les outils ; `src` et `tests` par défaut. |
| `packages` | | Racine seulement : les motifs des membres d'un monodépôt ; `packages/*` par défaut. |
| `phpstan` | `includes` | Les extensions du paquet que charge PHPStan, comme l'extension PHPStan que livre une bibliothèque. |
| | `excludePaths` | Les chemins que PHPStan laisse de côté. |
| | `ignoreErrors` | Les exceptions du paquet, chacune avec une raison ; celles qui ne trouvent rien échouent. |
| `rector` | `skip` | Des règles, des chemins, ou des règles avec les chemins qu'elles sautent. |
| `cs` | `exclude` | Les chemins que PHP-CS-Fixer laisse de côté, relatifs à chaque dossier lu. |
| | `rules` | Racine seulement : les règles ajoutées au style de code commun ou changées dans celui-ci. |
| `infection` | `directories` | Les dossiers sources ; ceux de `autoload` par défaut. |
| | `excludes` | Les chemins laissés hors de la mutation, relatifs à chaque dossier source. |
| | `mutators` | Les exceptions nommées du paquet, fusionnées avec les autres. |
| | `memoryLimit` | La limite de mémoire d'Infection et de son exécution initiale des tests, lue à la racine seulement : une limite de `php.ini` comme `4G`, `512M` ou `-1` ; `4G` par défaut. |
| | `timeout` | Les secondes que peuvent prendre les tests d'un mutant, un entier positif ; les 10 d'Infection par défaut. Le plus long des paquets analysés l'emporte ; voir [Les portes de qualité](quality-gates.md#infection). |
| | `testFrameworkOptions` | Racine seulement : les options de PHPUnit ; `--testsuite=Unit` par défaut. |
| `hygiene` | `maxFileSize` | Racine seulement : la taille au-delà de laquelle `staged hygiene` refuse un fichier, comme `500K` ou `2M` ; aucune par défaut. |
| `deptrac` | `allow` | Les dépendances permises au paquet en plus de la valeur par défaut ; voir [Les dépendances](dependencies.md). |
| | `layers`, `ruleset` | Des couches propres au paquet, et des règles qui remplacent celles d'une couche par défaut. |
| | `integrations` | Si un bundle a sa couche `Integration`, ou la liste des dossiers que regroupe cette couche (`['Infrastructure/Doctrine']`), relatifs à son espace de noms ; par défaut, s'il a un dossier `Integration`. Voir [Les dépendances](dependencies.md#les-intégrations-facultatives). |
| | `default`, `configs` | Racine seulement : la valeur par défaut remplacée ; des configurations Deptrac de plus. |
| `arkitect` | `namespaces` | Les espaces de noms admis en plus de ceux de `autoload`. |
| | `rules` | Un appelable qui renvoie des règles Arkitect de plus. |
| `docs` | `public` | Fixé une fois le paquet scindé vers son dépôt public : le CHANGELOG peut alors employer chaque section, et le miroir français est bloquant à moins que `translations` dise autre chose. Un CHANGELOG qui date une version (`## [8.2.0] - 2026-11-29`) peut employer chaque section sans lui. |
| | `forbidden` | Racine seulement : les expressions régulières des termes qu'aucun paquet ne nomme. |
| | `language` | `en`, la valeur par défaut, ou `fr` : la langue que lit cspell ; Vale ne lit que l'anglais. Celle de la racine est la valeur par défaut de ses membres. |
| | `words` | Les mots que cspell accepte en plus de la liste commune ; ceux de la racine s'appliquent à chaque membre. |
| | `markdownlint` | Racine seulement : des règles markdownlint par-dessus les règles communes. |
| | `translations` | `blocking` ou `advisory` : si les échecs de `check-translations` arrêtent la porte. La valeur d'un paquet l'emporte sur celle de la racine ; sans l'une ni l'autre, un paquet public est bloquant et tout autre est indicatif ; voir [Les portes de qualité](quality-gates.md#pendant-que-les-paquets-existants-rattrapent-leur-retard). |
| | `twins` | `blocking` ou `advisory`, la valeur par défaut : si un document à la racine sans son jumeau français (`CHANGELOG.fr.md`…) arrête la porte d'un paquet bloquant. La valeur d'un paquet l'emporte sur celle de la racine ; voir [Les portes de qualité](quality-gates.md#les-jumeaux-français-à-la-racine). |
| `gates` | `audit`, `unused`, `normalize`, `twig`, `js`, `apps`, `lsp`, `doctrine` | Racine seulement : `false` désactive cette porte. |
| `apps` | `skip` | Les noyaux des applications de test fonctionnel que `lint-apps` laisse de côté, par nom de classe ; voir [Les portes de qualité](quality-gates.md#les-applications-de-test-fonctionnel). |
| `doctrine` | `skip` | Les noyaux des applications de test fonctionnel que `doctrine:audit` laisse de côté, par nom de classe. |
| | `fail_on` | Racine seulement : la gravité d'un constat nouveau qui fait échouer `doctrine:audit`, `info`, la valeur par défaut, `warning` ou `critical` ; voir [Les portes de qualité](quality-gates.md#doctrine-doctor). |
| `phpunit` | `parallel` | Racine seulement : `false` exécute les tests avec PHPUnit au lieu de ParaTest. |
| `psalm` | `excludes` | Les chemins que l'analyse de propagation laisse de côté. |
| | `suppress` | Un type de problème, comme `TaintedHtml`, avec les chemins où il est une exception revue. |
| `fuzz` | `targets` | Un nom et le fichier PHP de chaque cible de fuzzing. |
| | `budget`, `corpus` | Les secondes de fuzzing de chaque cible, 60 par défaut ; le dossier du corpus, `tests/Fuzz/corpus` par défaut. |
| `bench` | `threshold` | Racine seulement : le ralentissement que permet `bench:compare`, en pourcentage du mode ; 10 par défaut. |
| | `worker` | Le `script`, les `requests` et le `warmup` du banc d'essai en mode *worker*. |
| `bc` | `tags` | Racine seulement : le motif des étiquettes auxquelles `bc` compare ; chaque étiquette par défaut. |
| | `repository` | Racine d'un monodépôt seulement : l'URL des dépôts scindés, `{package}` tenant lieu du dossier d'un membre, pour les membres sans `split.repository`. |
| `split` | `repository`, `branch`, `prefix` | Vers où un membre fini est scindé, sa branche, et son dossier dans un monodépôt cible. |
| | `snyk` | Racine seulement : `true` dans un monodépôt public fait ajouter par `split --security-files` la politique et le workflow Snyk ; voir [Le travail dans un monodépôt](workflow.md#snyk-sur-un-monodépôt-public). |
| `twig` | `paths`, `loader` | Les dossiers de gabarits ; un fichier PHP qui renvoie l'`Twig\Environment` avec lequel TwigStan compile. |
| `js` | `paths`, `rules` | Les dossiers de scripts ; des règles Biome par groupe. |
| | `biome` | Racine seulement : la version de Biome téléchargée. |
| `unused` | `ignore` | Les paquets que composer-unused laisse de côté, utilisés seulement par la configuration ; `php` l'est, pour une racine sans code. |
| `quiet` | `ignore` | Les paquets verrouillés gardés sans version depuis plus de 24 mois, chacun associé à sa raison ; voir [Les paquets silencieux](#les-paquets-silencieux). |
| `hotspots` | `files`, `since` | Racine seulement : combien de fichiers churn-php affiche, et à partir de quand il lit l'historique. |

## Un monodépôt

Le `phil-dev.php` de la racine liste ses propres chemins et les motifs de ses membres. Deux autres pièces évitent toute
liste centrale :

- **Le chargement automatique** : le `composer.json` de la racine charge les classes des membres depuis leur propre
  `composer.json` avec `"autoload-dev": {"files": ["vendor/phil/dev-tools/resources/autoload-members.php"]}`, au lieu
  de lister chaque espace de noms. Les préfixes PSR-4 des membres sont ajoutés au `ClassLoader` de Composer de la
  racine, pour que les outils qui lui demandent où vit une classe (`findFile()`, `getPrefixesPsr4()`) les trouvent
  aussi.
- **La restriction** : `PHIL_DEV_PACKAGES=tilttek-quests,tilttek-quests-bundle composer gates` exécute chaque porte sur
  ces membres seulement ; les règles générées connaissent quand même chaque paquet, si bien que le résultat est le
  même que dans une exécution complète. Un membre se nomme par son dossier, son chemin depuis la racine, son nom
  Composer (`tilttek/quests`) ou son nom Composer avec un tiret à la place de la barre oblique (`tilttek-quests`) ; la
  racine, par son seul nom Composer. Les tests suivent : `test` laisse de côté les suites des autres membres, et ce que
  les motifs de la racine trouvent hors de tout membre, comme `data/*/tests/Unit`, à moins que la racine soit nommée
  aussi.

## Les paquets silencieux

`phil-dev quiet` signale les paquets verrouillés sans version depuis plus de 24 mois (voir
[Les commandes](commands.md#quiet)). Un paquet gardé exprès — une bibliothèque terminée, un format qui ne change plus —
est nommé sous `quiet.ignore` avec la raison pour laquelle il est gardé :

```php
return [
    'quiet' => ['ignore' => ['acme/finished-format' => 'Finished: the format it reads no longer changes.']],
];
```

Chaque manifeste analysé compte, celui de la racine et ceux des membres. Une raison est exigée : une raison vide, ou une
liste de noms sans raisons, est refusée. Une exception pour un paquet qui n'est plus silencieux est signalée, pour être
retirée.

## Les paquets prévus

Un paquet en cours d'écriture garde `'status' => 'planned'` dans son `phil-dev.php` : son squelette, un README qui
décrit ce qu'il fera, et un test de fumée, écrits par `phil-dev new --planned` (voir
[Le squelette d'un paquet](skeleton.md#un-paquet-prévu)). Il incube avec les autres membres : chaque porte le
vérifie, comme elle vérifie un paquet actif.

Quand une exécution porte sur le code des paquets actifs, les paquets prévus sont laissés de côté :

```sh
PHIL_DEV_SKIP_PLANNED=1 composer gates
vendor/bin/phil-dev check-docs --skip-planned
```

- `PHIL_DEV_SKIP_PLANNED` accepte `1`, `true`, `yes` et `on` ; toute autre valeur, ou aucune, garde les paquets
  prévus.
- `--skip-planned`, que prend chaque commande `phil-dev`, fixe la variable pour les outils que démarre la commande.
- Chaque commande `phil-dev` qui les laisse de côté écrit d'abord, sur la sortie d'erreur, combien elle en a sauté et
  lesquels : `Skipped 2 planned packages: phil/a, tilttek/b.`
- Les configurations de PHP-CS-Fixer, de Rector, de PHPStan et d'Arkitect lisent la variable par `Tooling`, si bien
  que les scripts Composer qui appellent ces outils directement laissent aussi de côté les paquets prévus, sans un mot.
- `test` et `infection` s'exécutent avec `var/phil-dev/phpunit/phpunit.xml` : la configuration PHPUnit de la racine,
  chaque chemin relatif rendu absolu, chaque paquet sauté exclu de chaque suite et de la source.
- Une commande fonctionne encore sur un paquet prévu nommé en argument, et la racine n'est jamais sautée.
- La variable se combine avec `PHIL_DEV_PACKAGES` : les membres qu'elle nomme, moins les paquets prévus.
