<!-- phil-dev source-sha256=5d48b8b7a5d7983068ce602018f124c40bb60fb0c104cad2a8e84c1228b6651c -->
# Vrais serveurs

Les tests d'intégration d'un paquet s'exécutent contre de vrais serveurs quand leur URL est dans l'environnement, et
sont sautés sinon, pour que `composer test` et `phil-dev check-packages` passent sur une machine qui ne les a pas.

```sh
vendor/bin/phil-dev services up
eval "$(vendor/bin/phil-dev services env)"
composer test:services
vendor/bin/phil-dev services down
```

`resources/compose.yaml` contient les serveurs, sous le nom de projet `phil-dev-tools`, liés à 127.0.0.1, avec leurs
données en tmpfs : ils démarrent vides et ne laissent rien derrière eux. Ils redémarrent avec Docker jusqu'à
`services down`.

| Serveur | Image | Port | Variable | Valeur donnée par `services env` |
|---|---|---|---|---|
| MySQL 8 | `mysql:8.4` | 13306 (`PHIL_DEV_MYSQL_PORT`) | `PHIL_TEST_MYSQL_URL` | `mysql://phil:phil@127.0.0.1:13306/<database>?serverVersion=8.4` |
| PostgreSQL 17 | `postgres:17-alpine` | 15432 (`PHIL_DEV_POSTGRESQL_PORT`) | `PHIL_TEST_POSTGRESQL_URL` | `postgresql://phil:phil@127.0.0.1:15432/<database>?serverVersion=17` |
| Gotenberg 9 | `gotenberg/gotenberg:9` | 3011 (`PHIL_DEV_GOTENBERG_PORT`) | `PHIL_GOTENBERG_URL` | `http://127.0.0.1:3011` |
| Valkey 9 | `valkey/valkey:9-alpine` | 16379 (`PHIL_DEV_VALKEY_PORT`) | `PHIL_TEST_VALKEY_URL` | `redis://127.0.0.1:16379/15` |

Le port 3999 reste libre : un concentrateur Mercure qu'utilisent des tests y écoute. Une variable déjà fixée est
gardée.

## Une base par extraction

`<database>` appartient à l'extraction : `phil_test_`, le nom du dossier de sa racine et une empreinte de son chemin,
comme `phil_test_phil_wt_topic_1a2b3c4d`. Deux worktrees d'un même dépôt lancent leurs tests d'intégration côte à côte
sans partager une table. `services up` la crée sur MySQL et PostgreSQL une fois les serveurs prêts, et `services test`
et `services record` la créent avant de s'exécuter ; lancés depuis un autre worktree, ils créent la sienne. Un serveur
dont la variable est déjà fixée ne reçoit rien : une URL fixée à la main nomme sa base. Les bases partent avec le tmpfs
des serveurs à `services down`. Valkey garde la base 15 pour toutes les extractions.

## Les URL permanentes

`services env --permanent` affiche les URL à garder dans un profil de shell, une fois pour toutes les extractions :
elles nomment `phil_test` elle-même, sur les ports fixes des serveurs.

```sh
export PHIL_TEST_MYSQL_URL='mysql://phil:phil@127.0.0.1:13306/phil_test?serverVersion=8.4'
export PHIL_TEST_POSTGRESQL_URL='postgresql://phil:phil@127.0.0.1:15432/phil_test?serverVersion=17'
```

Les commandes qui lancent des tests n'emploient jamais une URL permanente telle quelle : `services test` et
`services record` lui donnent la base de l'extraction, créée comme plus haut, et `check-packages` la base de chaque
paquet. Une URL qui nomme une autre base est transmise telle qu'elle est fixée.

Le compte des tests de MySQL peut créer les bases `phil_test_` suivies d'un suffixe : l'image l'accorde à `phil` au
démarrage du serveur, depuis `resources/services/mysql/grants.sql`, et `services up` l'accorde de nouveau à un serveur
démarré avant. Sur PostgreSQL, `phil` est le propriétaire du serveur. Un amorçage de tests peut alors donner à chaque
processus de ParaTest une base à lui, créée quand elle manque, puisqu'un serveur redémarré est vide.

## Une base par paquet

Les tests d'intégration des paquets d'un monodépôt créent, remplissent et suppriment des tables aux mêmes noms. Lancés
en même temps sur une même base, ils suppriment les tables les uns des autres au milieu d'un test. Avec une URL
permanente, `check-packages` donne à la copie de chaque paquet une base à elle, `phil_test_`, le nom du paquet et une
empreinte du paquet et de la racine, comme `phil_test_audit_bundle_1a2b3c4d`, créée sur les serveurs de `services` avant
ses tests. Une base qui ne peut pas être créée fait échouer le paquet, sans lancer ses tests.

Valkey s'exécute sans persistance, ni instantané ni fichier en ajout seul. `PHIL_TEST_VALKEY_URL` est un DSN de la
forme `redis://host:port/database` que lisent les clients de Valkey, et nomme la base 15 : un test peut vider la base
qu'on lui donne, et les autres restent libres pour les besoins propres d'un paquet.

Le fichier contient aussi `frankenphp` (`dunglas/frankenphp:1-php8.5`, port 8090, déplacé par
`PHIL_DEV_FRANKENPHP_PORT`), sous le profil `bench` : `services up` le laisse de côté, et `phil-dev bench:worker` le
démarre avec le script de *worker* d'un paquet ; voir [Les bancs d'essai](benchmarks.md#le-mode-worker).
`frankenphp-ext`, sous le profil `bench-ext`, est le même serveur sur l'image `bench-ext`, avec des extensions PHP,
construite à la demande par `phil-dev bench:worker --ext` ; voir
[Les bancs d'essai](benchmarks.md#avec-une-extension-php).

## Dans un test

```php
$url = ServiceUrl::first('PHIL_EXAMPLE_TEST_DATABASE_URL', 'PHIL_TEST_POSTGRESQL_URL')
    ?? self::markTestSkipped('No PostgreSQL to test against.');
```

Un paquet qui a besoin d'une variable à lui — une base de données à lui, une autorité d'horodatage — la nomme en
premier, se rabat sur la variable commune, et la documente dans son `doc/testing.md`.

Les bases de données sont testées contre les conteneurs seulement. Les services HTTP — Gotenberg, un fournisseur de
modèles, une base de géolocalisation — sont enregistrés une fois contre les conteneurs ou le vrai service et rejoués
hors ligne : voir [Les enregistrements HTTP](http-recordings.md).
