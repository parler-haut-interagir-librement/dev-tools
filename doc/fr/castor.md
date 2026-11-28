<!-- phil-dev source-sha256=7fe82f8a7e01f6480c22ba9117c156696443a06085c55cecf73b87b71283321f -->
# Les tâches Castor

Une application exécute ses tests et ses vérifications avec [Castor](https://castor.jolicode.com) plutôt qu'avec des
scripts Composer. `resources/castor/tasks.php` contient les tâches que partage chaque application, écrites une seule
fois : le `castor.php` de l'application importe le fichier et ne garde que ses propres tâches, comme démarrer ses
serveurs ou réinitialiser sa base de données.

## Importer les tâches

`phil/dev-tools` est une dépendance de développement de l'application, si bien que le fichier est déjà sous
`vendor/` :

```php
<?php

declare(strict_types=1);

use Castor\Attribute\AsTask;

use function Castor\exit_code;
use function Castor\import;
use function Phil\DevTools\Castor\success;
use function Phil\DevTools\Castor\title;

defined('CASTOR_USE_CHDIR') || define('CASTOR_USE_CHDIR', true);

const PHIL_CASTOR = [
    'suites' => ['Unit', 'Integration', 'Functional'],
];

import(__DIR__.'/vendor/phil/dev-tools/resources/castor/tasks.php');

#[AsTask(namespace: 'symfony', description: 'Serve the application with the Symfony binary', aliases: ['start'])]
function start(): int
{
    title('symfony:start');

    return success(exit_code('symfony serve --daemon'));
}
```

Le fichier est importé par son chemin plutôt qu'avec l'importation `composer://` de Castor : celle-ci installe une
seconde copie du paquet et de ses dépendances sous `.castor/`, avec un verrou à elle, alors que l'application contient
déjà la version que nomme son `composer.lock`. Castor est testé à partir de la version 1.9.

Les tâches s'exécutent depuis le dossier du projet, quel que soit le dossier d'où `castor` est appelé : le fichier
définit `CASTOR_USE_CHDIR` à `true` quand l'application ne l'a pas défini avant l'importation.

## Les tâches

| Tâche | Alias | Ce qu'elle exécute |
|---|---|---|
| `test:all` | `test` | Les suites PHPUnit de `suites`, puis les fonctions de `test_also` ; `--filter` et `--options` vont à PHPUnit, `--stop-on-failure` par défaut. |
| `test:suite <name>` | | Une suite de `phpunit.dist.xml`. |
| `test:unit`, `test:integration`, `test:functional`, `test:api`, `test:e2e` | `test-unit`… | Une suite chacune, avec `--filter` et `--options`. |
| `test:next` | | Les tests sur le prochain PHP de la matrice, dans son image Docker (`phil-dev php next`). |
| `test:coverage` | `coverage` | Les suites avec la couverture du code : le rapport HTML sous `var/coverage/`, puis le pourcentage de lignes couvertes comparé à `coverage_threshold`. |
| `test:infection` | `infection` | Les tests de mutation (`phil-dev infection`). |
| `security:taint` | `taint` | L'analyse de propagation de Psalm (`phil-dev taint`). |
| `lint:php` | `lint-php` | Le style de code, avec PHP-CS-Fixer. |
| `lint:twig` | `lint-twig` | Le `lint:twig` de la console et le style de code des gabarits ; sautée sans dossier `templates`. |
| `lint:js` | `lint-js` | Les contrôleurs Stimulus et les styles, avec Biome. |
| `lint:yaml` | `lint-yaml` | Le `lint:yaml` de la console sur les chemins de `yaml` que le projet a. |
| `lint:container` | `lint-container` | Le `lint:container` de la console. |
| `lint:composer` | `lint-composer` | L'analyse des dépendances, les avis de sécurité, les paquets inutilisés et le `composer.json` normalisé. |
| `lint:analyse` | `analyse`, `stan` | PHPStan au niveau maximal, puis ses témoins ; le conteneur de développement est d'abord préparé quand son vidage manque. |
| `lint:rector` | `lint-rector` | Rector, à blanc. |
| `lint:architecture` | `lint-architecture` | Arkitect, puis Deptrac. |
| `lint:all` | `lint` | Chaque vérification ci-dessus, puis les fonctions de `lint_also`. |
| `fix:php`, `fix:rector`, `fix:twig`, `fix:js`, `fix:composer` | `fix-php`… | Chaque correcteur. |
| `fix:all` | `fix` | Chaque correcteur, Rector en premier, puis les fonctions de `fix_also`. |
| `ci:all` | `ci` | La couverture, chaque vérification, puis les fonctions de `ci_also`. |
| `helpers:hooks` | `hooks` | Installe les hooks git de `captainhook.json` dans le dossier git que partagent les *worktrees*. |
| `helpers:versions` | `versions` | Les versions de Castor, de PHP, de Composer, de Symfony et des outils. |

Une tâche qui exécute plusieurs étapes les exécute toutes et échoue quand l'une d'elles échoue : son code de sortie est
1, jamais une somme.

## Les réglages

La constante `PHIL_CASTOR`, définie avant l'importation, change ce que lisent les tâches. Chaque clé est facultative ;
une clé inconnue, ou une valeur du mauvais type, arrête la tâche avec un message.

| Clé | Valeur par défaut | Ce qu'elle fixe |
|---|---|---|
| `suites` | `['Unit', 'Integration', 'Api', 'Functional', 'E2E']` | Les suites de `test:all` et de `test:coverage`, dans l'ordre ; jamais vide. |
| `coverage_threshold` | `100` | Le pourcentage de lignes couvertes qu'exige `test:coverage`, un nombre entier de 0 à 100. |
| `yaml` | `['.github', 'config', 'compose.yaml', 'translations']` | Les fichiers et les dossiers YAML de `lint:yaml` ; ceux qui manquent sont laissés de côté. |
| `templates` | `'templates'` | Le dossier des gabarits Twig. |
| `container` | `'var/cache/dev/App_KernelDevDebugContainer.xml'` | Le vidage du conteneur de développement que lit PHPStan. |
| `test_also`, `lint_also`, `fix_also`, `ci_also` | `[]` | Les noms des propres fonctions de l'application que la tâche d'ensemble appelle après ses étapes communes. |

Une fonction de `*_also` renvoie son code de sortie ; celle qui ne renvoie rien compte comme un succès. Un nom qui
n'est pas une fonction fait échouer la tâche.

```php
const PHIL_CASTOR = [
    'suites' => ['Unit', 'Api', 'Functional'],
    'test_also' => ['test_schema'],
    'ci_also' => ['test_schema'],
];
```

## Les assistants des propres tâches de l'application

Le fichier déclare ses fonctions dans l'espace de noms `Phil\DevTools\Castor`, pour qu'elles n'entrent jamais en
conflit avec celles de l'application :

| Fonction | Rôle |
|---|---|
| `title(string $name)` | Affiche la description de la tâche comme titre quand c'est la tâche que la personne a appelée, et non l'étape d'une autre. |
| `success(int $exitCode): int` | Dit comment la tâche s'est terminée et transmet le code de sortie. |
| `aborted(string $message = 'Aborted')` | Avertit que la personne a arrêté la tâche. |
| `aggregate(int ...$exitCodes): int` | Un seul code de sortie pour plusieurs étapes : 0 seulement quand chaque étape a réussi. |
| `settings(): Settings` | Les réglages de `PHIL_CASTOR` par-dessus les valeurs par défaut. |

Les noms de tâches ci-dessus sont pris : une application qui veut une étape à elle ajoute une tâche sous un autre nom,
et la nomme dans la clé `*_also` correspondante.

Castor s'exécute sans le chargeur automatique de l'application : le fichier inclut par leur chemin les quelques classes
qu'il lit, `Castor\Settings`, `Castor\Commands` et leur exception, et elles ne dépendent de rien d'autre que PHP.
