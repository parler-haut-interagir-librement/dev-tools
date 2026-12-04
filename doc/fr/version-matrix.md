<!-- phil-dev source-sha256=131be6a9a70675a6140bd0cf5633169c1f54c6c939e648be93bf45e7e2673c3a -->
# La matrice des versions

Chaque paquet est testé sur deux versions de PHP et de Symfony, que liste `config/matrix.json` ; `phil-dev matrix` les
affiche. Aucun script ne nomme une version : la plage de PHP de PHPStan, les images de `phil-dev php`, la version de
Symfony de `check-packages --symfony` et les contraintes du squelette lisent toutes ce fichier.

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

`timezones` liste les fuseaux horaires où les tests passent aussi, chacun un nom que PHP connaît : `phil-dev test
--timezones`, ou `composer test:timezones`, exécute les suites une fois dans chacun. America/Toronto est derrière UTC,
et Asia/Kathmandu devant lui d'une fraction d'heure : un test qui ne tient qu'en UTC échoue dans l'un d'eux.

## La politique

- **Le plancher** est la version qu'exigent les paquets : `"php": ">=8.5"`, `"symfony/…": "^8.2"`.
- **La prochaine version** est ajoutée dès sa première version candidate, et prise en charge avant d'être exigée : les
  contraintes la permettent déjà, et les tests, PHPStan et la vérification autonome s'exécutent sur elle.
- **Le plancher n'est relevé** que dans une nouvelle version des paquets, une fois que la prochaine version atteint sa
  première version de correctifs pour une mineure de Symfony (Symfony 8.3.1), ou sa troisième pour une majeure de
  Symfony ou pour PHP (Symfony 9.0.3, PHP 8.6.3) : les mineures de Symfony arrivent tous les six mois, si bien
  qu'attendre leur x.y.3 laisserait trop peu de temps avant la suivante. L'ancien plancher quitte alors la matrice.

La matrice contient donc un plancher et au plus une prochaine version pour chaque produit.

## Ajouter une version à sa RC1

1. Ajoutez-la à `config/matrix.json` avec `"status": "next"` et, pour PHP, son image (`php:8.6-rc-cli`).
2. Construisez son image et exécutez les tests : `vendor/bin/phil-dev php next --build`, puis `composer test:next` et
   `composer packages:next` dans un monodépôt ; pour Symfony, `vendor/bin/phil-dev check-packages --symfony=next`.
3. Corrigez ce qui échoue sur la prochaine version sans briser le plancher. Une dépréciation de la prochaine version
   fait échouer les tests.
4. Passez l'image à la version publiée (`php:8.6-cli`) quand la version sort.

## L'exiger à sa x.y.1 ou sa x.y.3

1. Dans une nouvelle version des paquets, relevez les contraintes : `"php": ">=8.6"`, `"symfony/…": "^8.3"`.
2. Dans `config/matrix.json`, donnez à la version `"status": "floor"` et retirez l'ancien plancher.
3. Exécutez chaque porte ; le squelette et `init` écrivent dès lors le nouveau plancher.

## Exécuter sur une version

```sh
vendor/bin/phil-dev php next                                       # PHPUnit
vendor/bin/phil-dev php 8.6 -- php vendor/bin/phil-dev check-packages
vendor/bin/phil-dev php next -- php vendor/bin/phil-dev infection
vendor/bin/phil-dev check-packages --symfony=next
```

`phil-dev php` construit `resources/php/Dockerfile` à partir de l'image de la version — avec intl, sodium, openssl,
zip, pdo_mysql, pdo_pgsql, pdo_sqlite, mbstring, gd avec JPEG, PNG, WebP et AVIF, et pcntl, la commande `sqlite3`,
liblouis 3.39.0 — sa commande `lou_translate` et ses tables, pour les tests d'intégration d'un traducteur braille —,
Composer, et pcov, ou Xdebug en mode couverture là où pcov ne se construit pas encore ; liblouis et le pilote de
couverture sont chacun construits depuis une étiquette publiée, vérifiée contre le commit que le Dockerfile épingle —
et exécute la commande avec le projet monté à `/app`. liblouis est construit dans une étape qui lui est propre,
puisque le paquet Debian de l'image de base est plus ancien que 3.39.0, la plus ancienne version qu'accepte un
traducteur braille ; la construction échoue quand le `lou_translate` installé donne une version plus ancienne ou que
ses tables manquent. Chaque dépréciation est signalée et fait échouer les tests, qui s'exécutent avec
`failOnDeprecation`. Le `vendor/` du projet est partagé avec l'hôte.

L'image porte, dans son étiquette `phil-dev.recipe`, le SHA-256 du Dockerfile à partir duquel elle a été construite.
Quand le Dockerfile du `phil/dev-tools` installé diffère — une version plus récente a ajouté une extension ou un
programme —, `phil-dev php` reconstruit l'image avant d'exécuter la commande ; `--build` la reconstruit dans tous les
cas. Une image construite avant l'existence de l'étiquette n'en a pas, et est reconstruite à sa première exécution.

Chaque dossier hors du projet que nomme un dépôt de chemin de son `composer.json` est monté en lecture seule là où son
URL relative mène depuis `/app` — `../../Phil/phil-prerelease/packages/*` à `/Phil/phil-prerelease/packages`, puisque
`..` s'arrête à la racine du conteneur — ou à son propre chemin absolu : un monodépôt qui installe les paquets d'un
monodépôt voisin, et `phil/dev-tools` à côté de lui, s'installent et s'exécutent dans le conteneur comme sur l'hôte.

Quand le projet est un *worktree* git, son `.git` est un fichier dont le `gitdir:` nomme le dossier du *worktree* sous
le `.git/worktrees/` de son dépôt, hors du projet. Ce dépôt — le dossier que nomme le `commondir` du *worktree* — est
monté en lecture seule au chemin que nomme le fichier `.git`, ou, pour un chemin relatif, là où il mène depuis `/app`,
pour que git résolve le fichier `.git` dans le conteneur comme sur l'hôte. L'environnement du conteneur déclare `/app`
dossier sûr pour git (`GIT_CONFIG_COUNT=1`, `GIT_CONFIG_KEY_0=safe.directory`, `GIT_CONFIG_VALUE_0=/app`), ce qui
laisse intacte la configuration git de l'hôte. `git -C /app rev-parse HEAD` et `phil-dev infection --changed`
s'exécutent dans le conteneur depuis un *worktree* comme depuis la copie de travail principale. Une copie de travail
ordinaire, dont le `.git` est un dossier que `/app` montre déjà, ne monte rien de plus. Un fichier `.git` illisible,
ou dont le `gitdir:` nomme autre chose qu'un dossier sous le `worktrees/` du dépôt que nomme son `commondir` — celui
d'un sous-module, un dossier manquant —, est signalé sur la sortie d'erreur, et la commande s'exécute sans ce montage.
Le dépôt est monté par `--mount`, pas par `--volume` : certains moteurs lisent mal un `--volume` dont la source et la
cible sont le même chemin.

Les dossiers temporaires de PHPStan — le `tmpDir` du `phpstan.neon` de la racine, ou de son `phpstan.dist.neon`, quand
c'est un chemin dans le projet, sinon `var/phpstan`, et `var/phpstan-witnesses` — sont remplacés dans le conteneur par
des dossiers qui lui sont propres, `var/phil-dev/php/<version>/var-phpstan` et semblables. PHPStan indexe son cache de
réflexion par la version de PHP pour laquelle il analyse, pas par l'endroit où se trouve son phar, et stocke le chemin
absolu des stubs dans le phar : un cache écrit par l'hôte envoie le conteneur vers un stub sous `/Users/…`, ce qui
arrête l'exécution sur l'erreur interne `… standard_10.stub" is not a file`. Le dossier temporaire des tests,
`var/tmp`, et celui d'Infection, `var/infection/tmp`, sont remplacés de la même façon, par
`var/phil-dev/php/<version>/var-tmp` et `var/phil-dev/php/<version>/var-infection-tmp` : les noyaux de test compilent
leurs conteneurs avec les chemins de la copie de travail, `/app` dans le conteneur et le chemin de l'hôte à
l'extérieur, et aucun ne peut lire ceux de l'autre. L'analyse complète sur le prochain PHP s'exécute ainsi :

```bash
vendor/bin/phil-dev php next -- php vendor-bin/phpstan/vendor/bin/phpstan analyse --no-progress --memory-limit=1G
```

`check-packages --symfony` épingle, dans chaque copie temporaire, les exigences `symfony/*` écrites au plancher à la
version choisie, et installe avec les versions candidates permises, pour qu'un paquet soit testé sur le prochain
Symfony sans toucher à son `composer.json`. Les propres tests d'un monodépôt s'exécutent avec le Symfony installé à la
racine ; la vérification autonome est l'exécution sur un autre Symfony.

Infection s'exécute sur le plancher une fois par lot, sur les fichiers changés, et sur tout le code sur les deux
versions chaque semaine et avant chaque version : voir [Les portes de qualité](quality-gates.md#infection).
