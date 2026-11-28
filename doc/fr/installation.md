<!-- phil-dev source-sha256=e090c9479ecc0e98735eec224c3366e9fd6029f1afc388cc2aacd6276a522456 -->
# Installation et utilisation

## Dans un paquet ou à la racine d'un monodépôt

```sh
composer require --dev phil/dev-tools
vendor/bin/phil-dev init
composer update
composer deps:normalize:fix
composer hooks
```

`init` écrit les minces fichiers de configuration à la racine et ajoute à `composer.json` les scripts Composer, le
module d'extension bin et les dépendances de développement. Un dossier qui contient `packages/` est configuré comme la
racine d'un monodépôt ; `--package` et `--monorepo` choisissent explicitement. Rien de ce qui existe avec un autre
contenu n'est remplacé sans `--force`, et `phil-dev.php` n'est jamais remplacé. [Les commandes](commands.md) décrit
chaque option.

`composer update` installe ensuite les outils de qualité, chacun dans son propre `vendor-bin/<tool>/` par
`bamarni/composer-bin-plugin`, pour que leurs dépendances ne croisent jamais celles du projet.
`composer deps:normalize:fix` trie les scripts qu'a ajoutés `init`, et `composer hooks` installe les hooks git de
`captainhook.json` dans le dossier git que partagent les *worktrees*.

## Chaque jour

| Script | Ce qu'il exécute |
|---|---|
| `composer gates` | Chaque porte dans l'ordre : l'analyse des dépendances, les avis de sécurité, les paquets inutilisés, le `composer.json` normalisé, le style de code de PHP, de Twig et des scripts, PHPStan, Rector, Deptrac, Arkitect, les applications de test fonctionnel (`lint:apps`), les diagnostics de Symfony Language Tools (`lsp`), PHPUnit, Infection. |
| `composer cs:fix`, `rector:fix`, `twig:fix`, `js:fix`, `deps:normalize:fix` | Les corrections de PHP-CS-Fixer, de Rector, de Twig-CS-Fixer, de Biome et de composer-normalize. |
| `composer infection:changed` | Les tests de mutation des fichiers changés depuis la référence de base, une fois par lot avant son commit. |
| `composer packages` | Chaque paquet d'un monodépôt installé et testé seul. |
| `composer docs` | Les vérifications de la documentation de chaque paquet. |
| `composer test:next`, `packages:next`, `infection:next` | La même chose sur le prochain PHP de la [matrice des versions](version-matrix.md). |
| `composer test:services` | La suite Integration contre les [vrais serveurs](services.md). |

## Avant une version, et une fois par semaine

| Script | Ce qu'il exécute |
|---|---|
| `composer taint`, `fuzz`, `sbom` | L'analyse de propagation, les cibles de fuzzing et la nomenclature logicielle : voir [Les vérifications de sécurité](security.md). |
| `composer bc` | L'API publique comparée à la dernière étiquette, dans le dépôt propre d'un paquet. |
| `composer twigstan` | Les gabarits Twig analysés par TwigStan, à titre indicatif. |
| `composer bench:baseline`, `bench:compare`, `bench:worker` | Les bancs d'essai : voir [Les bancs d'essai](benchmarks.md). |
| `composer docs:lint`, `hotspots`, `split` | La prose, les points chauds et la scission : voir [Le travail dans un monodépôt](workflow.md). |

## Un nouveau paquet

```sh
vendor/bin/phil-dev new phil/example
vendor/bin/phil-dev new tilttek/example --bundle
```

[Le squelette d'un paquet](skeleton.md) décrit ce qui est écrit.

## Symfony 8.2 avant sa sortie

Tant que Symfony 8.2 est en BETA, un projet dont les paquets exigent `^8.2` ne l'installe que si le `composer.json`
de sa racine laisse entrer les versions bêta, et préfère encore une version stable partout où il en existe une :

```json
{
    "minimum-stability": "beta",
    "prefer-stable": true
}
```

`prefer-stable` garde chaque autre dépendance sur sa version stable ; seuls les paquets sans version stable qui
convienne, Symfony 8.2 et ce qui l'exige, entrent en bêta. Les deux lignes sont retirées dès que Symfony 8.2.0 est
sorti. `phil-dev check-packages --symfony=next` installe chaque copie avec les versions candidates permises par
elle-même : voir [La matrice des versions](version-matrix.md).

## Prérequis

PHP 8.5 ou plus récent, et Docker pour les vrais serveurs et le prochain PHP de la matrice. Node.js, pour les paquets
qui ont des tests de scripts sous `tests/js`, qu'exécute la porte `js`.
