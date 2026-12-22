<!-- phil-dev source-sha256=0e19dd1e4d8340b0b0eb76b5ec1d7153cae841381d19b433dab6bfecf8361a6f -->
# Les bancs d'essai

`phil-dev bench` mesure les sujets des fichiers `*Bench.php` avec phil/bench, que la racine requiert ou garde à part dans
`vendor-bin/bench` : `vendor/bin/phil-bench` passe en premier. La commande cherche dans le répertoire `tests/` du
paquet, ou de chaque membre d'un monodépôt. `PHIL_DEV_PACKAGES` restreint les membres, un chemin après `--` les
remplace, et les options après `--` sont celles de `phil-bench run` :
`composer bench -- --format=json tests/Benchmark`.

La racine le requiert, `composer require --dev phil/bench`, pour que PHPStan connaisse les attributs des bancs
d'essai ; la commande échoue là où il manque.

| Script | Ce qu'il exécute |
|---|---|
| `composer bench` | Les bancs d'essai. |
| `composer bench:baseline` | Les bancs d'essai, conservés comme référence de cette machine. |
| `composer bench:compare` | Les bancs d'essai comparés à la référence, en échec au-delà du seuil. |
| `composer bench:worker` | Une page servie par FrankenPHP en mode *worker* ; `-- --ext` sur l'image dotée d'extensions PHP. |

Aucun d'eux n'est une porte : une mesure de temps dépend de la machine et de ce qui s'y exécute en même temps.

## Les régressions par rapport à une référence

`phil-dev bench --baseline` conserve l'exécution dans `var/bench/`. Une mesure de temps appartient à la machine qui l'a
prise, si bien que la référence reste sur celle-ci, faite sur le commit d'où part la comparaison, comme la base d'une
branche. Une exécution de quelques paquets remplace leurs sujets et garde les autres.

`phil-dev bench --compare` s'exécute de nouveau contre cette référence. Elle échoue quand un sujet envoie plus de
requêtes SQL, ou quand ses temps réunissent deux conditions : le test de Mann-Whitney les distingue du bruit, et leur
mode est plus lent que celui de la référence de plus que le seuil : `--threshold`, sinon le `bench.threshold` de la
racine, sinon 5 %, la tolérance de phil/bench lui-même. Sa documentation dit ce que le test prouve.

```php
'bench' => ['threshold' => 15],
```

## Depuis PHPBench

phil/bench refuse les annotations de PHPBench. `BenchAnnotationToAttributeRector`, dans la configuration commune de
Rector, les écrit en attributs dans les classes nommées `*Bench` : `composer rector:fix` change `@Revs(1000)` en
`#[Revs(1000)]` et `@Groups({"ddd", "doctrine"})` en `#[Groups('ddd', 'doctrine')]`. Une annotation sans équivalent
reste, à vous de décider : une liste de révolutions, `@OutputTimeUnit`, `@Assert`. Retirez ensuite `phpbench.json` et
`vendor-bin/phpbench`, et faites une nouvelle référence : les deux outils ne mesurent pas la même
mémoire, et phil/bench éteint Xdebug, que PHPBench laisse allumé. Sans Xdebug, leurs temps concordent ; avec lui, ceux
de PHPBench peuvent être trois fois plus longs.

## Le mode *worker*

Un paquet qui s'exécute sous FrankenPHP en mode *worker* — un bundle dont les services doivent se réinitialiser entre
les requêtes, une bibliothèque qui garde un cache en mémoire — mesure une page servie par un *worker* qui vit d'une
requête à l'autre. Il déclare un script de *worker*, un contrôleur frontal qui boucle sur
`frankenphp_handle_request()` :

```php
'bench' => [
    'worker' => ['script' => 'tests/Bench/worker.php', 'requests' => 1000, 'warmup' => 50],
],
```

```php
<?php

declare(strict_types=1);

require dirname(__DIR__, 2).'/vendor/autoload.php';

$kernel = new Phil\Example\Tests\Bench\BenchKernel();

while (frankenphp_handle_request(static function () use ($kernel): void {
    echo $kernel->handle();
})) {
    gc_collect_cycles();
}
```

`phil-dev bench:worker [package]` démarre le service `frankenphp` de `resources/compose.yaml` avec le projet monté à
`/app`, sert le script depuis son propre dossier à `/<file name>`, envoie `requests` requêtes après `warmup` requêtes,
l'une après l'autre, affiche les requêtes par seconde et les 50e, 95e et 99e centiles, puis arrête le service. Une
requête qui ne répond pas 200 fait échouer l'exécution. Le port est 8090, déplacé par `PHIL_DEV_FRANKENPHP_PORT` ; le
service a le profil `bench`, si bien que `phil-dev services up` le laisse de côté.

Les autres dépôts de chemin de la racine — un monodépôt voisin vers les paquets duquel pointent les liens de
`vendor/` — sont montés en lecture seule là où ces liens mènent dans le conteneur. Un lien qui remonte au-dessus de
`/app` s'arrête à `/`, si bien qu'un dossier est monté à son chemin sous le plus proche dossier qu'il partage avec la
racine : avec la racine à `~/code/incubator` et `../public/packages/*` parmi ses dépôts, `~/code/public/packages` est
`/public/packages`. Les montages vont dans `var/phil-dev/bench/compose.neighbours.yaml`, un second fichier Compose. Un
dépôt situé dans la racine n'a besoin d'aucun montage ; celui dont l'emplacement cacherait un dossier de l'image, comme
`/usr` ou `/app`, est laissé de côté avec une note.

### Avec une extension PHP

Une extension qui pourrait rendre un paquet plus rapide est mesurée avant de devenir un adaptateur : le paquet garde sa
voie en PHP pur, et le banc d'essai compare les deux. `--ext` sert plutôt le *worker* depuis le service
`frankenphp-ext`, sur l'image `bench-ext` de `resources/bench-ext/Dockerfile` :

| Partie | Contenu |
|---|---|
| Base | FrankenPHP sur Debian, avec le PHP 8.5 sûr pour les fils d'exécution (ZTS) qu'il exécute |
| Extensions | intl et GD, avec JPEG, PNG, WebP et AVIF, en plus de celles de l'image de base |
| PIE | Les extensions que nomme `PHIL_DEV_BENCH_EXT_PIE`, séparées par des espaces, chacune comme la prend `pie install` : un nom de paquet Composer avec une contrainte facultative |
| Réglages | Ceux de la production : `php.ini-production`, assertions retirées à la compilation, OPcache activé |

```sh
PHIL_DEV_BENCH_EXT_PIE="vendor/extension vendor/other:^1.2" vendor/bin/phil-dev bench:worker --ext --build
vendor/bin/phil-dev bench:worker --ext
```

L'image n'est construite qu'à la demande : le premier `--ext` la construit, et `--build` la reconstruit après un
changement de `PHIL_DEV_BENCH_EXT_PIE`. Sans extension, elle se construit en une minute ou deux ; une extension écrite
en Rust ou en C++ compile plus longtemps, alors construisez-la sur une machine au repos. Elle ne s'exécute jamais dans
l'intégration continue de chaque commit, et les tests restent sur l'image en PHP pur de
[la matrice des versions](version-matrix.md). Le port et les variables sont ceux du service `frankenphp`, que `--ext`
remplace pour l'exécution ; le service a le profil `bench-ext`.

Des requêtes successives mesurent ce qu'attend un visiteur, ce que fait bouger un changement à un paquet ; le débit de
nombreux visiteurs à la fois dépend de la machine plus que du code.
