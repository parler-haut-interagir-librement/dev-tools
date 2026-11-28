<!-- phil-dev source-sha256=ed7caf86c90bfcb76fcb4659ad338b01bedc6a4465d34631c9692db486d980f8 -->
# Les enregistrements HTTP

Un test d'intégration qui appelle un service HTTP rejoue les échanges enregistrés dans un fichier HAR, hors ligne, au
lieu d'être sauté quand le service est absent. Il utilise l'enregistreur de Symfony 8.2 : `RecorderHttpClient` dans
`symfony/http-client`, et l'attribut `#[UseRecord]` avec la `SymfonyExtension` de `symfony/phpunit-bridge`.

## Écrire le test

```php
use Phil\DevTools\Services\TestServices;
use Phil\DevTools\Testing\HttpRecording;
use Symfony\Bridge\PhpUnit\Attribute\UseRecord;

#[UseRecord]
public function testItConvertsAPage(): void
{
    $gotenberg = new Gotenberg(
        HttpRecording::client(),
        HttpRecording::serviceUrl(TestServices::GOTENBERG, 'http://127.0.0.1:3011'),
    );

    // …
}
```

`HttpRecording::client()` enveloppe le client dans un `RecorderHttpClient` piloté par l'attribut. Pendant la relecture,
`serviceUrl()` renvoie l'URL contre laquelle les enregistrements ont été faits, puisqu'une requête est reconnue par sa
méthode, son URL et son corps ; pendant l'enregistrement, l'URL de la variable, ou la même là où
`phil-dev services up` publie le service.

Dans un test de noyau, `framework.http_client.recorder` est activé avec `framework.test`, et chaque client du
conteneur enregistre et rejoue de la même façon.

## Où vivent les fichiers

À côté du test, dans chaque paquet : `tests/Integration/GotenbergTest.php` enregistre dans
`tests/Integration/GotenbergTest/testItConvertsAPage.har`, ou dans `testItConvertsAPage@dataSetName.har` avec un
fournisseur de données ; `#[UseRecord('name.har')]` nomme un fichier à lui. Les fichiers HAR sont validés avec le
test, pour que le paquet vérifié seul les rejoue aussi.

## Enregistrer et rejouer

`SYMFONY_HTTP_RECORDER` choisit le mode :

| Valeur | Ce qui se passe |
|---|---|
| non fixée, ou `replay` | Le fichier HAR répond aux requêtes ; une requête qu'il ne contient pas fait échouer le test. |
| `record` | Les requêtes atteignent le service, et les fichiers HAR des tests exécutés sont réécrits. |
| `missing` | Le fichier répond à ce qu'il contient, et les requêtes qu'il ne contient pas sont faites et ajoutées. |
| `passthrough` | Les requêtes atteignent le service, et aucun fichier n'est touché. |

Les services Docker sont la voie de l'enregistrement :

```sh
vendor/bin/phil-dev services up
vendor/bin/phil-dev services record -- --filter=Gotenberg
```

`services record` exécute la suite Integration avec les variables des services et `SYMFONY_HTTP_RECORDER=record`. Un
service qui n'est pas un conteneur — un fournisseur de modèles, un téléchargement de géolocalisation — est enregistré
avec ses propres identifiants de connexion dans l'environnement, une fois, par la personne qui les détient.

## Les secrets

L'enregistreur masque les secrets avant d'écrire : les en-têtes `Authorization`, `Proxy-Authorization`, `Cookie`,
`Set-Cookie`, `X-Api-Key`, `X-Auth-Token` et `DPoP`, et les champs de requête, de formulaire et JSON nommés `token`,
`access_token`, `api_key`, `apikey`, `secret`, `password`, `key`, `client_secret`, `code`, `refresh_token`, `id_token`
et semblables, sont écrits `[REDACTED]`, dans la requête et dans la réponse. Une requête est reconnue avec ses secrets
masqués, si bien qu'un enregistrement se rejoue avec n'importe quels identifiants de connexion.

Un paquet ajoute les noms de ses propres secrets : `HttpRecording::client(['license_key'])` pour une clé de licence
dans une chaîne de requête, `['x-goog-api-key']` pour l'en-tête d'un fournisseur ; dans un test de noyau,
`framework.http_client.recorder.redact`. Lisez un nouvel enregistrement avant de le valider.

## Les limites

- Seules les réponses reçues en entier sont enregistrées ; une réponse d'erreur est enregistrée quand elle est lue
  avec `getContent(false)` ou `toArray(false)`.
- Un gros téléchargement — une base de géolocalisation — fait un gros fichier HAR : enregistrez plutôt une petite base
  de test.
- Les bases de données ne sont pas du HTTP : leurs tests ont toujours besoin des conteneurs MySQL et PostgreSQL.
