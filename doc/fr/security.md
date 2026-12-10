<!-- phil-dev source-sha256=874c08e833781cb65f2a4f3e1f31a2f381c9eb19d16a175a81848e57e4987c7e -->
# Les vérifications de sécurité

Six vérifications cherchent ce dont une vulnérabilité est faite : une dépendance visée par un avis de sécurité, une
entrée qui atteint une page ou une requête sans échappement, un analyseur qui casse sur une entrée que personne n'a
écrite, ce qu'un paquet apporte avec lui, et ce que son dépôt scindé montre de sa chaîne d'approvisionnement.

| Vérification | Script | S'exécute |
|---|---|---|
| Les avis de sécurité des paquets installés | `composer deps:audit` | dans les portes |
| Aucun paquet visé par un avis de sécurité jamais installé | Le `policy.advisories.block` de Composer | à chaque `composer update` et `require` |
| L'analyse de propagation de Psalm | `composer taint` | seule, chaque semaine et avant chaque version |
| Le fuzzing des analyseurs | `composer fuzz` | seul, chaque semaine et après un changement à un analyseur |
| La nomenclature logicielle | `composer sbom` | seule, avant chaque version |
| Dependabot et l'OpenSSF Scorecard de chaque dépôt scindé | `composer split` | à chaque scission |

## Les avis de sécurité

`phil-dev audit` exécute `composer audit` sur la racine : chaque paquet installé, ceux de développement compris,
comparé aux avis de sécurité de Packagist. Un paquet abandonné est signalé sans échec.

Composer lui-même refuse d'abord d'installer une version visée par un avis de sécurité : `composer update`, `require`
et `remove` laissent de côté chaque version que nomme un avis de Packagist, et échouent quand rien d'autre ne
satisfait une contrainte. Composer 2.9 l'a activé par défaut sous le nom `audit.block-insecure` ; Composer 2.11 l'a
déplacé vers `policy.advisories.block`, `audit.block-insecure` restant un repli obsolète. Le squelette, et
`phil-dev init`, l'écrivent dans `composer.json`, pour qu'aucune configuration globale ne le désactive pour le
paquet :

```json
"config": {
    "policy": {
        "advisories": {
            "block": true
        }
    }
}
```

`roave/security-advisories` n'est plus nécessaire dans `require-dev`. Une version gardée à dessein va dans
`policy.advisories.ignore-id` avec l'identifiant de son avis et la raison, jamais en fixant `block` à `false`.

## L'analyse de propagation

PHPStan reste l'analyseur des portes. Psalm, dans son propre `vendor-bin/psalm/`, s'exécute en mode d'analyse de
propagation seulement : il suit ce qui vient d'une requête, d'un fichier ou de l'environnement jusqu'à une page HTML,
une requête SQL, un shell, un chemin de fichier ou `unserialize()`, à travers chaque appel.

Psalm 7.15 ou plus récent suit le SQL dans les deux sens : d'une requête à la requête SQL qu'elle atteint
(`TaintedSql`), et de ce qu'une requête SQL stocke dans une colonne à ce qu'une autre en relit et affiche
(`TaintedHtml`, une XSS stockée), à travers `PDO`, `mysqli`, `pgsql` et `SQLite3`. Son module d'extension Doctrine,
fourni avec Psalm, modélise DBAL et l'ORM : la configuration générée le charge chaque fois que l'espace de travail
installe `doctrine/dbal`, `doctrine/orm`, `doctrine/persistence` ou `doctrine/collections`, quoi qu'exige le
`composer.json` de la racine. Les paquets sont des bibliothèques : `markAllNonInternalCodeAsApi` traite chaque classe
qui n'est pas marquée `@internal` comme une API.

Le plugin suit les requêtes de `Connection`. `resources/psalm/sql.phpstub` ajoute les puits qu'il laisse de côté :
chaque fragment donné aux constructeurs de requêtes de DBAL et de l'ORM — une expression choisie, une table, une
jointure et sa condition, un prédicat, un tri, les valeurs d'une insertion — et le DQL et le SQL natif d'un
gestionnaire d'entités ; un identifiant que la connexion ou sa plateforme met entre guillemets échappe à la
propagation. `resources/psalm/request-input.phpstub` fait de ce qu'un client envoie par une requête Symfony une
source : une valeur de sa chaîne de requête, de son corps de formulaire ou de ses témoins, et son corps brut. Le plugin
Symfony de Psalm en déclare autant, mais Psalm active le plugin d'une bibliothèque depuis le `composer.json` voisin de
sa configuration, et celle qui est générée se trouve sous `var/phil-dev/`.

```php
$builder->orderBy($request->query->getString('sort'));                       // TaintedSql
$builder->orderBy(match ($request->query->getString('sort')) { 'title' => 'title', default => 'id' });
$builder->where('title = :title')->setParameter('title', $request->query->getString('title'));
```

La règle `phil.sqlLiteral` de PHPStan (voir [Les portes de qualité](quality-gates.md#une-requête-est-faite-de-chaînes-littérales))
exige une chaîne littérale partout où la requête de Doctrine est construite : les deux se complètent, Psalm suivant ce
qu'apporte une requête HTTP, PHPStan ce qu'apportent la configuration ou toute autre chaîne.

```php
$pdo->query("SELECT body FROM notes WHERE title = '".$_GET['title']."'"); // TaintedSql
$pdo->prepare('INSERT INTO notes (body) VALUES (?)')->execute([$_POST['body']]);
echo $pdo->query('SELECT body FROM notes')->fetch()['body'];             // TaintedHtml
```

`phil-dev taint` écrit `var/phil-dev/psalm.xml` à partir de l'espace de travail : les dossiers sources de chaque
paquet analysé, sans les tests, au plus bas niveau d'erreur, puisque seuls les problèmes de propagation comptent ici.
Un manifeste ajoute des chemins laissés de côté, et les exceptions connues et revues par type de problème :

```php
'psalm' => [
    'excludes' => ['src/Generated'],
    // The renderer escapes every value itself; the raw output is its job.
    'suppress' => ['TaintedHtml' => ['src/Renderer/RawRenderer.php']],
],
```

Une fonction qui vérifie une valeur avant qu'elle atteigne un puits le dit elle-même, avec `@psalm-taint-escape <kind>`,
plutôt que par une exception pour tout son fichier : la vérification et l'échappement restent côte à côte, et le reste
du fichier est toujours suivi. Ce paquet le fait pour ce qui vient de son environnement : `PHIL_DEV_ROOT`, refusé s'il
n'est pas un dossier ; la référence de base d'`infection --changed`, refusée quand elle commence par un tiret, que git
lirait comme une option ; le `COMPOSER_BINARY` qu'exporte Composer, refusé s'il n'est pas un fichier ; et un programme
trouvé sur le `PATH`, un fichier exécutable. `composer taint` n'y trouve aucun chemin contaminé.

### L'hôte de la requête

En plus des propagations que connaît Psalm, l'analyse suit `request_host`, l'hôte que nomme une requête, que son
client choisit : `Request::getHost()`, `getHttpHost()`, `getSchemeAndHttpHost()`, `getUri()`, `getUriForPath()`,
l'hôte du contexte de requête du routeur, `UrlHelper::getAbsoluteUrl()` et l'adresse d'un lien de connexion ; les
en-têtes `Host` et `X-Forwarded-Host` de la requête et les variables de serveur `HTTP_HOST`, `SERVER_NAME` et
`HTTP_X_FORWARDED_HOST`, ou une clé que Psalm ne peut pas déterminer ; une adresse du routeur qui est absolue, un
chemin réseau, ou d'un genre que Psalm ne peut pas déterminer. Ses points d'arrivée sont le texte et le HTML d'un
courriel, le contexte de gabarit d'un courriel à gabarit, et le contenu et l'action d'un courriel de notification ; un
rendu Twig et la signature d'une adresse transmettent la propagation. Un lien construit sur cet hôte envoie son
lecteur, et le jeton que porte le lien, vers l'hôte que le client a choisi :

```php
$email->text('https://'.$request->getHost().'/reset?token='.$token); // TaintedCustom: request_host
$email->text($this->origin.$this->urls->generate('reset', ['token' => $token])); // passes
```

Psalm signale un tel chemin comme `TaintedCustom`. Un lien dans un courriel est construit sur une adresse que fixe la
configuration, jamais sur la requête. Les en-têtes d'une réponse, que l'application écrit, ne sont pas une source :
`ResponseHeaderBag::get()` s'en retire par `@psalm-taint-source none`, que Psalm lit depuis la 7.29. Un sac d'en-têtes
typé `HeaderBag`, comme `Request::$headers`, reste une source. Le modèle est le stub
`resources/psalm/request-host.phpstub`, que nomme le `psalm.xml` généré avec la propagation personnalisée.

## Le fuzzing

Un analyseur de balisage, de CSS, de SVG, de notation de dés ou de documents JSON rencontre des entrées que personne
n'a écrites. `nikic/php-fuzzer`, dans son propre `vendor-bin/fuzzer/`, fait muter un corpus d'entrées vers le code
qu'elles n'atteignent pas encore, et s'arrête sur la première entrée qui lance ce que la cible n'attend pas.

Un paquet déclare ses cibles dans son `phil-dev.php`, chacune un nom et un fichier PHP :

```php
'fuzz' => [
    'targets' => ['markup' => 'tests/Fuzz/markup.php'],
    'budget' => 120,
    'corpus' => 'tests/Fuzz/corpus',
],
```

Le fichier de la cible charge les classes par `PHIL_DEV_AUTOLOAD`, que fixe `phil-dev fuzz`, et donne sa cible au
fuzzer :

```php
<?php

declare(strict_types=1);

require getenv('PHIL_DEV_AUTOLOAD');

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        new Phil\Markup\Parser()->parse($input);
    } catch (Phil\Markup\Exception\ParseError) {
        // The error the parser promises for an input it cannot read.
    }
});
$config->setMaxLen(4096);
```

`phil-dev fuzz [targets…] [--budget=SECONDS] [--max-runs=N]` soumet chaque cible au fuzzing pendant son budget :
`--budget`, sinon le `fuzz.budget` du manifeste, sinon 60 secondes. Le corpus d'une cible est `<corpus>/<name>` : ses
germes, validés, que l'exécution n'écrit jamais. php-fuzzer efface une entrée de son corpus dès qu'il en trouve une plus
courte aux mêmes caractéristiques : il travaille donc sur une copie, `var/phil-dev/fuzz/<package>/<name>/corpus/`,
rafraîchie depuis les germes avant chaque exécution. Les entrées qu'il y ajoute sous leur MD5 quand elles atteignent du
nouveau code servent aux exécutions suivantes, et celle qui vaut la peine d'être gardée se copie dans le corpus sous un
nom qui dit ce qu'elle montre. Un plantage fait échouer l'exécution et laisse son entrée dans
`var/phil-dev/fuzz/<package>/<name>/crash-<hash>.txt` ; il devient un test unitaire une fois que l'analyseur le traite.
Un germe qui plante fait aussi échouer l'exécution, avant tout fuzzing, et reste dans le corpus. php-fuzzer lui-même
rend 0 après un plantage, et une exécution arrêtée à la fin de son budget réussit : `phil-dev fuzz` le lance donc par
`resources/fuzz/php-fuzzer.php`, qui guette les plantages qu'il affiche, et fait échouer une cible dont un fichier de
plantage a été écrit pendant l'exécution. Ce lanceur corrige aussi le mutateur de php-fuzzer 0.0.11, qui passait à
`pack()` un nombre à virgule flottante comme entier dès que sa somme dépassait `PHP_INT_MAX` : PHP 8.5 avertit de cette
conversion, et le fuzzer mourait hors de la cible en classant sa dernière entrée comme un plantage de la cible. La copie
corrigée, écrite sous `var/phil-dev/fuzz/php-fuzzer/`, sature l'entier ; une version dont le mutateur n'a plus cette
ligne tourne telle quelle.

Une cible porte le nom de son paquet, sans l'éditeur, dans un monodépôt comme dans un paquet seul, pour garder son nom
dans le dépôt scindé : la cible `three-way-merge` de `phil/text-diff` est `text-diff:three-way-merge`, travaillée sous
`var/phil-dev/fuzz/text-diff/three-way-merge/`, et son corpus reste `<corpus>/three-way-merge` dans son paquet. Deux
membres peuvent alors déclarer chacun une cible `merge`, là où la dernière remplaçait l'autre. Deux membres dont les
noms se confondent sans leur éditeur, et qui déclarent la même cible, font échouer l'exécution jusqu'à ce que l'un la
renomme. Un argument nomme une cible en entier, ou par son propre nom quand un seul paquet la déclare ; un nom que
plusieurs paquets déclarent est refusé, avec leurs noms complets.

### Des chaînes tirées d'une expression régulière

Un analyseur qui valide par une expression régulière — un *slug*, un numéro de téléphone, une adresse, une notation de
dés — est testé sur ses chemins valides par des chaînes tirées de cette expression.
`Phil\DevTools\Fuzz\RegexGenerator` lit l'expression et tire des chaînes qu'elle doit accepter, avec un germe fixe : le
même germe tire les mêmes chaînes sur chaque version de PHP, et un échec trouvé une fois est retrouvé.

```php
$strings = new RegexGenerator(seed: 1)->generate(
    '/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
    ['', '-slug', 'slug-', 'Slug', 'two--dashes'], // written by hand: the pattern must refuse each
    count: 64,
);

foreach ($strings as $slug) {
    self::assertSame($slug, Slug::fromString($slug)->toString());
}
```

Les cas rejetés sont obligatoires : les chaînes tirées prouvent ce que l'expression accepte, les cas écrits à la main
ce qu'elle refuse, et `generate()` lance `RejectedCaseAccepted` quand aucun n'est donné ou qu'un est accepté. Chaque
chaîne tirée est vérifiée contre l'expression avant d'être renvoyée.

| Lu | Refusé, avec `UnsupportedPattern` |
|---|---|
| Classes de caractères, plages et négations ; `\d`, `\w`, `\s` et `\D`, `\W`, `\S` ; classes POSIX ; `\p{L}`, `\p{Lu}`, `\p{Ll}`, `\p{N}`, `\p{Nd}` | Assertions avant et arrière, groupes atomiques, conditions, récursion |
| `.` ; échappements comme `\t`, `\n`, `\xhh`, `\x{hhhh}`, `\/` | Références arrière, `\b` et `\B`, échappements octaux, autres échappements de lettres |
| Groupes de capture, sans capture et nommés ; alternatives | Options en ligne comme `(?i)` |
| `*`, `+`, `?`, `{n}`, `{n,}`, `{,m}`, `{n,m}`, gourmands ou paresseux | Quantificateurs possessifs ; une borne au-delà de 1000 |
| `^`, `$`, `\A`, `\z`, `\Z` ; les modificateurs `i`, `m`, `s`, `u`, `D`, `U`, `A`, `n` | Le modificateur `x` ; un motif de plus de 4096 octets ou des groupes imbriqués à plus de 64 niveaux |

`.` et les classes niées tirent dans l'ASCII imprimable, sans les deux casses d'une lettre quand le motif ignore la
casse ; les propriétés Unicode tirent au-delà de l'ASCII sous `u` seulement. Un quantificateur sans borne répète au
plus huit fois de plus que son minimum, ou ce que fixe le second argument du constructeur. Le générateur est lui-même
une cible de fuzzing de ce paquet, `regex-generator`.

## La nomenclature logicielle

`phil-dev sbom [packages…]` écrit `var/phil-dev/sbom/<vendor>-<name>.cdx.json` pour chaque paquet : la nomenclature
logicielle CycloneDX 1.6 de ce qu'apporte son installation, sans ses dépendances de développement, faite par
`cyclonedx/cyclonedx-php-composer` dans son propre `vendor-bin/sbom/`, reproductible d'une exécution à l'autre.

Un paquet doté d'un `composer.lock` est lu à partir de celui-ci. Un membre d'un monodépôt n'en a pas : son
`composer.json` est copié sous `var/phil-dev/sbom/work/`, avec un dépôt de chemin sur chaque motif des paquets de la
racine, et ses dépendances sont résolues sans être installées, ce qui demande le réseau. Le fichier est joint à chaque
version.

## Les dépôts scindés

Chaque dépôt scindé reçoit, dans un commit par-dessus sa scission, une configuration Dependabot et le workflow
d'OpenSSF Scorecard, dont son README affiche le score en badge ; un membre sans `SECURITY.md` n'est pas scindé. Un
monodépôt public peut ajouter Snyk Open Source, avec une politique `.snyk` versionnée dont chaque exclusion est
justifiée, datée et expire. Voir
[Le travail dans un monodépôt](workflow.md#les-fichiers-de-sécurité-dun-dépôt-scindé).
