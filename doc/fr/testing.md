<!-- phil-dev source-sha256=5ad0ba88c89f2138da686cf9c6432a6dd1dec48d19f01630e3041167f600d75a -->
# Les tests

## Les tests de ce paquet

```sh
composer install
composer gates
```

`phil-dev` est vérifié par ses propres configurations : le `phil-dev.php` de la racine liste `src`, `tests`, `config`
et `bin/phil-dev`, et `init` a écrit ses minces fichiers. La suite unitaire couvre chaque classe et chaque commande,
avec les processus enregistrés au lieu d'être exécutés, les programmes du `PATH` remplacés par des exécutables vides,
et le serveur intégré de PHP à la place de FrankenPHP ; `merge-lot` s'exécute avec git lui-même sur des dépôts
jetables, Composer remplacé par un script PHP ; le squelette et les fichiers qu'écrit `init` sont comparés aux copies
de référence de `tests/Fixtures/`. Les témoins de `tests/Witnesses/PhpStan` prouvent que chaque appel interdit est
signalé, et Infection tient le code à 100 % de mutants tués.

Sur le prochain PHP de la matrice :

```sh
php bin/phil-dev php next
php bin/phil-dev php next -- php bin/phil-dev infection
```

## Tester avec les assistants

`Phil\DevTools\Testing\ServiceUrl::first()` lit l'URL d'un vrai serveur pour un test d'intégration sauté sans lui, et
`Phil\DevTools\Testing\HttpRecording` enregistre et rejoue les échanges d'un service HTTP : voir
[Vrais serveurs](services.md) et [Les enregistrements HTTP](http-recordings.md). `RouteSmokeTesting` demande chaque
route GET sans paramètre d'un noyau de test : voir [plus bas](#le-test-de-fumée-des-routes). Un paquet qui les
utilise exige `phil/dev-tools` dans `require-dev`, avec `symfony/http-client` et `symfony/phpunit-bridge` pour les
enregistrements. `FreePort` donne à une suite navigateur les ports de ses serveurs : voir [plus bas](#les-ports-libres).

## Les ports libres

Un test qui démarre un serveur à lui — le serveur web d'une suite navigateur, chromedriver — prend un port sur lequel
aucun processus n'écoute, jamais un port fixe, pour que deux suites, deux copies de travail ou deux paquets vérifiés en
même temps ne se le disputent jamais :

```php
use Phil\DevTools\Testing\FreePort;

$port = FreePort::fromEnvironment(FreePort::SERVER_VARIABLE);       // PHIL_DEV_BROWSER_PORT
$driverPort = FreePort::fromEnvironment(FreePort::DRIVER_VARIABLE); // PHIL_DEV_DRIVER_PORT
```

- `fromEnvironment()` rend le port que contient la variable, de 1 à 65535, et refuse toute autre valeur ; sans la
  variable, ou avec une variable vide, il demande un port libre au système. `check-packages` fixe les deux variables
  pour chaque paquet à des ports qu'il a trouvés libres.
- `pick()` demande au système un port libre sur un hôte, `127.0.0.1` par défaut : il lie le port 0 et ferme la sonde.
  `several(2)` rend des ports tous différents, chaque sonde gardée ouverte jusqu'à ce que le dernier port soit donné.
- Un autre processus peut prendre le port entre la sonde et le démarrage du serveur ; la suite voit alors un serveur
  qui ne démarre pas.
- Sous ParaTest, chaque processus choisit ses propres ports : un port fixé dans l'environnement serait partagé par
  tous les processus.

## Le test de fumée des routes

`Phil\DevTools\Testing\RouteSmokeTesting` est un trait pour un `WebTestCase` : chaque route GET sans paramètre du
noyau de test est demandée, et fait échouer le test quand elle répond par une erreur du serveur (un statut de 500 ou
plus). Un bundle l'utilise sur la petite application qu'il démarre pour ses tests fonctionnels, une application sur
son propre noyau :

```php
use Phil\DevTools\Testing\RouteSmokeTesting;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class RouteSmokeTest extends WebTestCase
{
    use RouteSmokeTesting;

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    /**
     * @return list<array<string, string>>
     */
    protected static function smokeRouteParameters(): array
    {
        return [['_locale' => 'fr'], ['_locale' => 'en']];
    }
}
```

Une route est demandée quand elle accepte GET, ou n'importe quelle méthode, et que chaque paramètre sans valeur par
défaut est fourni par un jeu de `smokeRouteParameters()` : une fois sans paramètre, ou une fois par jeu qui les
fournit tous et dont les valeurs respectent les exigences de la route. Une route dont le nom commence par un préfixe
de `smokeRouteExclusions()` est laissée de côté ; par défaut `_`, le profileur, la barre d'outils et les pages
d'erreur. Chaque chemin est demandé une fois, par un test nommé `GET <path>`, et un noyau sans rien à demander est une
erreur plutôt qu'un succès vide.

`Phil\DevTools\Testing\SmokeRoutes::from()` fait cette liste à partir d'une collection de routes et d'un générateur
d'URL, pour un test qui demande les routes autrement. Le trait a besoin de `symfony/framework-bundle` et de
`symfony/browser-kit`, et `SmokeRoutes` a besoin de `symfony/routing`, tous trois dans le `require-dev` du paquet qui
les utilise.
