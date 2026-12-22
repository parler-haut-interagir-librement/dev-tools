<!-- phil-dev source-sha256=4a08adb1556e566cfa36ffc0d116f741a4fc6ecd70d15f6aaad31c0fd58fbf7e -->
# phil/dev-tools

**Shared development tooling for PHIL and Tilttek packages: quality-tool configurations, Composer scripts,
documentation checks and the package skeleton.**

phil/dev-tools réunit, une seule fois, ce avec quoi chaque paquet PHIL et Tilttek se vérifie : les configurations de
PHP-CS-Fixer, de PHPStan et de ses extensions, de Rector, de Deptrac, d'Arkitect, d'Infection, de PHPUnit avec ParaTest
et de PHPBench, les portes des dépendances, des gabarits Twig et des scripts, les vérifications de sécurité — l'analyse
de propagation (*taint*), le *fuzzing*, les avis de sécurité et la nomenclature logicielle —, la vérification de la
compatibilité ascendante, les scripts Composer qui les lancent, les vérifications de la documentation, la vérification
autonome de chaque paquet, les vrais serveurs des tests d'intégration, les enregistrements HTTP qui les rejouent hors
ligne, les bancs d'essai, les hooks et la scission d'un monodépôt, la matrice des versions de PHP et de Symfony, et
le squelette d'un nouveau paquet.

Un paquet l'installe dans `require-dev` et lance `vendor/bin/phil-dev init`, qui écrit de minces fichiers de
configuration appelant les configurations partagées. Chaque paquet garde ses propres chemins et ses exceptions dans un
petit `phil-dev.php` ; dans un monodépôt, les configurations partagées trouvent chaque paquet par ses propres fichiers.
Ajouter un paquet ne touche ainsi aucun fichier de la racine, et plusieurs lots peuvent travailler en même temps, chacun
dans son *worktree*.

## État

| Partie | État |
|---|---|
| Configurations partagées, lues par le `phil-dev.php` de chaque paquet | Implémentées et testées |
| `init`, `new`, `check-docs`, `check-packages`, `check-config`, `infection`, `deptrac`, `witnesses`, `generate` | Implémentés et testés |
| Le générateur d'expressions régulières des cibles de fuzzing | Implémenté et testé |
| Dépendances permises par paquet, générées dans Deptrac | Implémentées et testées |
| Vrais serveurs, enregistrements HTTP, chargement automatique des membres | Implémentés et testés |
| La matrice des versions, `php` et `matrix`, `check-packages --symfony` | Implémentés et testés |
| Les portes `audit`, `unused`, `normalize`, `twig` et `js`, ParaTest, les extensions de PHPStan | Implémentées et testées |
| `taint`, `fuzz`, `sbom`, `bc`, `twigstan` | Implémentés et testés |
| `bench --baseline` et `--compare`, `bench:worker` et le service FrankenPHP, l'image `bench-ext` | Implémentés et testés |
| `split`, la configuration de CaptainHook, `staged` et `hooks`, `lint-docs` et son dictionnaire français, `hotspots` | Implémentés et testés |
| `staged hygiene` : marqueurs de conflit, fichiers de secrets et clés refusés à chaque commit ; `new --dir` tenu dans la racine | Implémentés et testés |
| `merge-lot` : la fusion d'un lot dans main, son verrou, ses portes et son nettoyage, avec arrêt au premier échec ; `--processes` pour les tests de ses portes | Implémentée et testée |
| Les fichiers de sécurité d'un dépôt scindé (Dependabot, OpenSSF Scorecard, zizmor), son badge, `split --security-files`, les fichiers Dependabot, zizmor et gitleaks d'un monodépôt, la politique Snyk d'un monodépôt public | Implémentés et testés |
| `lint-apps` : `lint:container`, `lint:expressions`, `lint:translations` et `lint:yaml` sur chaque application de test fonctionnel | Implémenté et testé |
| `lsp` : les diagnostics de Symfony Language Tools sur chaque application Symfony et le noyau de test de chaque bundle, chaque code bloquant | Implémenté et testé |
| `doctrine:audit` : Doctrine Doctor dans chaque application de test fonctionnel des paquets qui emploient Doctrine, selon une base de référence par paquet | Implémenté et testé |
| `check-translations`, `stamp-translations`, le miroir français de `new` | Implémentés et testés |
| `check-catalogs` : les messages ICU, les catégories de pluriel, les pluriels à barres et les clés anglaises et françaises des catalogues de traduction | Implémenté et testé |
| `quiet` : les paquets verrouillés sans version depuis plus de 24 mois, chacun gardé avec sa raison | Implémenté et testé |
| `QueryBudget` : les requêtes d'une page de liste comptées dans un noyau de test, par forme, contre un budget | Implémenté et testé |
| `test --random`, la graine affichée pour rejouer ; `FreePort`, les ports libres d'une suite navigateur | Implémenté et testé |

## Documentation

| Document | Contenu |
|---|---|
| [Installation et utilisation](doc/fr/installation.md) | L'installation, `init`, les scripts Composer, un nouveau paquet. |
| [Les commandes](doc/fr/commands.md) | Chaque commande et chaque option de `phil-dev`. |
| [Configuration](doc/fr/configuration.md) | L'empilement des configurations, et chaque section de `phil-dev.php`. |
| [Les portes de qualité](doc/fr/quality-gates.md) | Ce que vérifie chaque porte, les vérifications qui ont leur propre script, les témoins de PHPStan, les modes d'Infection, le miroir français. |
| [Les vérifications de sécurité](doc/fr/security.md) | Les avis de sécurité, l'analyse de propagation de Psalm, le *fuzzing*, la nomenclature logicielle. |
| [Les bancs d'essai](doc/fr/benchmarks.md) | phil/bench, ou PHPBench en attendant, les régressions par rapport à une référence, le mode *worker* de FrankenPHP. |
| [Le travail dans un monodépôt](doc/fr/workflow.md) | Les hooks, la fusion d'un lot, la scission des paquets finis et leurs fichiers de sécurité, ceux d'un monodépôt, la prose de la documentation, les points chauds. |
| [Les dépendances](doc/fr/dependencies.md) | Ce que chaque bibliothèque peut utiliser par défaut, et ce qui est permis à chaque paquet. |
| [Vrais serveurs](doc/fr/services.md) | MySQL, PostgreSQL et Gotenberg dans Docker, et leurs variables. |
| [Les enregistrements HTTP](doc/fr/http-recordings.md) | L'enregistrement et la relecture des services HTTP avec l'enregistreur de Symfony 8.2. |
| [La matrice des versions](doc/fr/version-matrix.md) | Les versions de PHP et de Symfony, ajoutées à la RC1 et exigées au x.y.1 (mineure de Symfony) ou au x.y.3. |
| [Le squelette d'un paquet](doc/fr/skeleton.md) | Ce qu'écrit `new`, la formulation, la règle du CHANGELOG, les vérifications de la documentation. |
| [Le glossaire français](doc/fr-glossary.md) | Les mots et le ton de la documentation française, en français. |
| [La convention des modules complémentaires](doc/fr/add-ons.md) | Les services étiquetés, les points d'extension et le moment où ils sont stables. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'un projet peut changer dans ce paquet. |
| [Les tests](doc/fr/testing.md) | Les tests de ce paquet, et les outils d'aide aux tests, le test de fumée des routes inclus. |
| [Les tâches Castor](doc/fr/castor.md) | Les tâches Castor communes d'une application : tests, couverture, linters, correcteurs, CI. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque fichier du paquet. |

## Démarrage rapide

```sh
composer require --dev phil/dev-tools
vendor/bin/phil-dev init
composer update
composer deps:normalize:fix
composer hooks
composer gates
```

## Prérequis

PHP 8.5 ou une version plus récente ; la CLI de Symfony pour la porte `lsp` ; Docker pour les vrais serveurs, FrankenPHP
et la prochaine version de PHP de la matrice ; git pour la scission ; cspell, markdownlint-cli2 et Vale, ou Node.js pour
les deux premiers, pour vérifier la prose de la documentation.

## Contribuer

Les contributions sont les bienvenues : lisez le [guide de contribution](CONTRIBUTING.fr.md) et le
[code de conduite](CODE_OF_CONDUCT.fr.md). Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.fr.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
