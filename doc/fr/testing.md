<!-- phil-dev source-sha256=829bac407e9a4211b07e4a7b0d96e7396a9c2a3b8ae9fc5744538bc91caeaa7d -->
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
`QueryBudget` tient une page de liste à un nombre de requêtes : voir [plus bas](#le-budget-de-requêtes).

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

## Le budget de requêtes

`Phil\DevTools\Testing\QueryBudget` est un trait pour un `KernelTestCase` : il compte les requêtes qu'une action envoie
à la base de données, et fait échouer le test quand elles dépassent un budget. Un bundle qui sert une liste en a un sur
sa page de liste, pour qu'une requête par rangée — le N+1 — ne revienne jamais. Le noyau de test ajoute le middleware
DBAL qui compte, sur chaque connexion :

```php
use Phil\DevTools\Testing\Query\QueryCountingMiddleware;

private function configureContainer(ContainerConfigurator $container): void
{
    // …
    QueryCountingMiddleware::register($container);
}
```

Le test enregistre ensuite plus de rangées que le budget, et demande la page :

```php
use Phil\DevTools\Testing\QueryBudget;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ArticleListQueriesTest extends WebTestCase
{
    use QueryBudget;

    public function testTheListReadsItsArticlesInTwoQueries(): void
    {
        $client = self::createClient();
        $this->storeArticles(5);

        $this->assertQueryBudget(2, static fn () => $client->request('GET', '/articles'));

        self::assertSelectorCount(5, 'article');
    }
}
```

- Sans plus de rangées que le budget, une requête par rangée reste en dessous, et le test ne prouve rien.
- L'échec donne la forme de chaque requête avec son nombre, la plus répétée d'abord. Une forme est le SQL sans ses
  valeurs, ses espaces ni la longueur de ses listes `IN` : la requête d'un N+1 est donc la première ligne :

  ```text
  7 queries for a budget of 2:
     5 × SELECT t0.id AS id_1, t0.name AS name_2 FROM author t0 WHERE t0.id = ?
     1 × SELECT count(a0_.id) AS sclr_0 FROM article a0_
     1 × SELECT a0_.id AS id_0, a0_.title AS title_1 FROM article a0_ LIMIT ?
  ```

- Une requête préparée compte à chaque exécution, et une écriture compte comme une lecture. Le début et la fin d'une
  transaction ne comptent pas.
- Une action qui n'envoie aucune requête échoue, plutôt que de passer sur une connexion que personne ne compte.
- `assertQueryBudget()` rend ce que rend l'action. Un client qui redémarre le noyau avant sa requête est compté aussi.
- Les entités que le test a écrites restent dans le gestionnaire d'entités, qui lit alors une association sans requête :
  videz-le avant l'action quand le client garde le même noyau.

Le trait a besoin de `doctrine/dbal`, de `symfony/framework-bundle` et de `symfony/dependency-injection` dans le
`require-dev` du paquet qui l'utilise.

### Lire une liste avec Doctrine

- Une requête ne charge jamais deux collections par jointure : les rangées de l'une sont multipliées par celles de
  l'autre. Chargez la seconde dans une requête à elle, sur les identifiants de la première.
- `setMaxResults()` ne va jamais sur une requête qui charge une collection par jointure : la limite compte les rangées
  jointes, pas les entités, et coupe une collection. Lisez d'abord les identifiants de la page, puis leurs collections
  avec `IN`, ou utilisez le `Paginator` de l'ORM.
- Une page qui ne fait que lire met `Query::HINT_READ_ONLY` sur sa requête : les entités qu'elle charge restent hors des
  changements qu'un `flush()` cherche. Un changement fait à l'une d'elles n'est alors jamais enregistré ; une méthode de
  dépôt que l'écriture appelle aussi ne le met donc pas.
- `#[ORM\Entity(readOnly: true)]` va sur une entité écrite une fois et jamais changée : une table de référence, un
  journal. Elle peut toujours être ajoutée et retirée.
