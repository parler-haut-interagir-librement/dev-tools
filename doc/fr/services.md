<!-- phil-dev source-sha256=96a0ea856e23fadc06a521de41630d0bbce87d5d1cc4fe33a41172328913df4c -->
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
données en tmpfs : ils démarrent vides et ne laissent rien derrière eux.

| Serveur | Image | Port | Variable | Valeur donnée par `services env` |
|---|---|---|---|---|
| MySQL 8 | `mysql:8.4` | 13306 (`PHIL_DEV_MYSQL_PORT`) | `PHIL_TEST_MYSQL_URL` | `mysql://phil:phil@127.0.0.1:13306/phil_test?serverVersion=8.4` |
| PostgreSQL 17 | `postgres:17-alpine` | 15432 (`PHIL_DEV_POSTGRESQL_PORT`) | `PHIL_TEST_POSTGRESQL_URL` | `postgresql://phil:phil@127.0.0.1:15432/phil_test?serverVersion=17` |
| Gotenberg 9 | `gotenberg/gotenberg:9` | 3011 (`PHIL_DEV_GOTENBERG_PORT`) | `PHIL_GOTENBERG_URL` | `http://127.0.0.1:3011` |
| Valkey 9 | `valkey/valkey:9-alpine` | 16379 (`PHIL_DEV_VALKEY_PORT`) | `PHIL_TEST_VALKEY_URL` | `redis://127.0.0.1:16379/15` |

Le port 3999 reste libre : un concentrateur Mercure qu'utilisent des tests y écoute. Une variable déjà fixée est
gardée.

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
