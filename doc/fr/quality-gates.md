<!-- phil-dev source-sha256=0341cf68258bd170276fc57b514890d0ebee142de315ed06c1113ef08325230d -->
# Les portes de qualité

`composer gates` les exécute dans cet ordre, celui d'une tâche d'intégration continue : l'analyse des dépendances, les
avis de sécurité, les paquets inutilisés, le `composer.json` normalisé, le style de code de PHP, des gabarits Twig et
des scripts, les catalogues de traduction, PHPStan, Rector, Deptrac, Arkitect, les applications de test fonctionnel, les
diagnostics de Symfony Language Tools, les tests et Infection. Une porte y figure quand elle est fiable et assez rapide
pour chaque lot ; les vérifications plus lentes sont des scripts à part.

| Vérification | Script | Où |
|---|---|---|
| Analyse des dépendances, avis de sécurité, paquets inutilisés, `composer.json` normalisé | `deps`, `deps:audit`, `deps:unused`, `deps:normalize` | les portes |
| PHP-CS-Fixer, Twig-CS-Fixer, Biome | `cs`, `twig`, `js` | les portes |
| Les catalogues de traduction de chaque paquet | `catalogs` | les portes : voir [plus bas](#les-catalogues-de-traduction) |
| PHPStan et ses témoins, Rector, Deptrac, Arkitect | `phpstan`, `rector`, `deptrac`, `arkitect` | les portes |
| Le conteneur, les expressions, les traductions et le YAML de chaque application de test fonctionnel | `lint:apps` | les portes |
| Les diagnostics de Symfony Language Tools sur chaque application Symfony et le noyau de test de chaque bundle | `lsp` | les portes |
| PHPUnit par ParaTest, Infection | `test`, `infection` | les portes |
| TwigStan | `twigstan` | son propre script, à titre indicatif : il signale et passe, `--strict` échoue |
| L'analyse de propagation, le fuzzing, la nomenclature logicielle | `taint`, `fuzz`, `sbom` | leurs propres scripts : voir [Les vérifications de sécurité](security.md) |
| La vérification de la compatibilité ascendante | `bc` | son propre script : il installe deux révisions |
| Les bancs d'essai comparés à leur référence | `bench:compare` | son propre script : voir [Les bancs d'essai](benchmarks.md) |
| La prose de la documentation, les points chauds | `docs:lint`, `hotspots` | leurs propres scripts : voir [Le travail dans un monodépôt](workflow.md) |
| Le mapping, la configuration et le code qui emploie Doctrine, par Doctrine Doctor | `doctrine:audit` | son propre script, selon une base de référence par paquet : voir [plus bas](#doctrine-doctor) |
| L'ensemble des fichiers et les liens de la documentation | `docs` | son propre script et les hooks : voir [Le squelette d'un paquet](skeleton.md#les-vérifications-de-la-documentation) |
| Le miroir français de la documentation | `docs:translations` | son propre script et les hooks : voir [plus bas](#le-miroir-français-de-la-documentation) |
| Les conventions de la configuration d'un bundle | `conventions` | son propre script, avertissements seulement, et `check-packages` : voir [Les commandes](commands.md#check-config) |
| Les paquets verrouillés sans version depuis plus de 24 mois | `deps:quiet` | son propre script, un rapport : voir [Les commandes](commands.md#quiet) |
| La suite Unit dans un ordre aléatoire, sa graine affichée | `test:random` | son propre script, une fois par nuit : voir [Les commandes](commands.md#test) |
| Les tests dans chaque fuseau horaire de la matrice des versions | `test:timezones` | son propre script, une fois par nuit : voir [plus bas](#phpunit) |

Le `phil-dev.php` de la racine désactive l'une des portes `audit`, `unused`, `normalize`, `twig`, `js`, `apps`, `lsp` et
`doctrine` avec `'gates' => ['<name>' => false]` : la porte dit alors qu'elle est désactivée et passe. Les portes rapides
s'exécutent aussi sur les fichiers indexés avant chaque commit, par les hooks du
[travail dans un monodépôt](workflow.md#les-hooks).

## L'analyse des dépendances

`composer-dependency-analyser` avec la configuration du projet : une classe utilisée depuis un paquet que
`composer.json` n'exige pas, du code de production qui utilise une dépendance de développement, une dépendance de
production utilisée seulement dans les tests. `phil-dev check-packages` la relance sur chaque paquet installé seul.

## Les avis de sécurité, les paquets inutilisés et le composer.json normalisé

`phil-dev audit` exécute `composer audit` : voir [Les vérifications de sécurité](security.md#les-avis-de-sécurité).
`phil-dev unused` exécute composer-unused sur le `composer.json` de la racine : un paquet de `require` dont aucun
fichier chargé automatiquement n'utilise les symboles. Il complète l'analyse des dépendances, qui trouve aussi les
symboles utilisés sans être exigés ; un paquet utilisé seulement par la configuration est nommé dans le
`unused.ignore` d'un manifeste. Une racine dont l'`autoload` ne déclare aucun code n'utilise aucun des symboles propres
de PHP : `php` est donc laissé de côté pour elle. Les membres d'un monodépôt sont vérifiés seuls par `check-packages`.

`phil-dev normalize` exécute composer-normalize sur le `composer.json` de la racine et de chaque membre analysé, avec
quatre espaces, et échoue sur une différence, qu'il montre ; `--fix` écrit les fichiers normalisés. Les fichiers de
verrouillage sont laissés tels quels. Tous les fichiers passent par un seul processus PHP, avec la normalisation, le
schéma et la mise en forme de composer-normalize, quand `vendor-bin/composer-normalize` exige aussi `composer/semver` :
le plugin emprunte ce paquet à Composer, et démarre Composer pour chaque fichier, environ 0,65 s chacun. Sans lui,
Composer exécute le plugin une fois par fichier.

## PHP-CS-Fixer

`@Symfony`, `@Symfony:risky` et les ensembles de migration de PHP lus dans la contrainte `php` de `composer.json`, avec
`declare(strict_types=1)` partout et des comparaisons strictes. Les dates ne sont jamais comparées avec `==` ni avec
`===` : le second compare l'identité de deux objets, pas leur instant.

La configuration laisse PHP-CS-Fixer s'exécuter sur un PHP plus récent que la syntaxe qu'il déclare : le prochain PHP
de la matrice est testé dès sa première version candidate, souvent avant que PHP-CS-Fixer le prenne en charge, et le
code s'en tient à la syntaxe du plancher, que PHP-CS-Fixer analyse.

## Les gabarits Twig

`phil-dev twig` exécute Twig-CS-Fixer sur les gabarits de chaque paquet analysé : les dossiers du `twig.paths` de
chaque manifeste, sinon `templates`, `src/Resources/views` et `Resources/views` quand ils existent. Un espace de
travail sans gabarits passe.

`phil-dev twigstan` compile les gabarits en PHP et les analyse au niveau maximal, avec les types du contexte avec
lequel le code PHP en produit le rendu. TwigStan exécute son propre PHPStan, sans les extensions des portes. Le
chargeur Twig commun ne connaît que les dossiers de gabarits : un paquet dont les gabarits ont besoin de ses propres
extensions nomme, sous `twig.loader`, un fichier PHP qui renvoie son `Twig\Environment`.

TwigStan est indicatif. Il n'est dans aucune porte, et il passe quoi qu'il trouve, avec une ligne qui donne le code de
sortie de TwigStan : sans les extensions Twig de chaque bundle, le chargeur commun arrête l'analyse de leurs gabarits
avant un verdict, si bien qu'un échec ne dit encore rien des gabarits. `phil-dev twigstan --strict` renvoie le propre
code de sortie de TwigStan.

## Les scripts

`phil-dev js` exécute Biome sur les scripts de chaque paquet analysé — les contrôleurs Stimulus — à partir des
dossiers du `js.paths` de chaque manifeste, sinon `assets` : les règles recommandées, et un format proche du style de
code PHP, quatre espaces, guillemets simples et 120 colonnes. Biome est un binaire unique, sans Node.js : la première
exécution le télécharge dans `var/phil-dev/bin/` par `kocal/biome-js-bundle`, à la version du `js.biome` de la racine
ou à celle qu'épingle ce paquet. Le `js.rules` d'un manifeste change une règle par groupe.

Ensuite, sauf avec `--fix`, la porte exécute les tests de scripts de chaque paquet analysé qui a un dossier `tests/js`,
avec l'exécuteur de tests de Node.js, depuis le dossier du paquet :

```sh
node --import ./tests/js/register.mjs --test 'tests/js/**/*.test.mjs'
```

`--import` n'est donné que quand le paquet a `tests/js/register.mjs`, les hooks de module qui résolvent les
importations de ses contrôleurs — `@hotwired/stimulus` et semblables — vers les stubs de ses tests. Le motif est remis
à Node.js comme un seul argument, sans shell, et Node.js le développe. Un échec de Biome arrête la porte avant les
tests ; les tests de chaque paquet s'exécutent, et la porte échoue quand l'un d'eux échoue. Node.js doit être dans le
`PATH` quand un paquet a des tests de scripts : un espace de travail qui a des tests de scripts sans `node` échoue,
celui qui n'en a pas n'a besoin d'aucun Node.js.

## PHPStan

Le niveau maximal avec les règles strictes, les propriétés non initialisées, les unions bienveillantes et les types
PHPDoc tenus pour certains, pour chaque PHP de la matrice : `phpVersion` va du plancher à la dernière version de la
prochaine version. Chaque exception qui ne trouve plus rien échoue, sauf les exceptions communes des tests. Le
*bleeding edge* apporte dès maintenant les vérifications de la prochaine version majeure de PHPStan. Chaque *worker* a
30 minutes pour sa part des fichiers (`parallel.processTimeout`) : un grand monodépôt analysé par `phil-dev php next`
dans Docker, par un montage lié, dépasse les 10 minutes de PHPStan sur une machine occupée. Dans ce conteneur, PHPStan
écrit son cache dans des dossiers qui lui sont propres : voir
[La matrice des versions](version-matrix.md#exécuter-sur-une-version).

Trois extensions s'y ajoutent :

- `phpstan-deprecation-rules` : un appel à une classe, une méthode ou une fonction obsolète échoue, pour que la
  prochaine version d'une dépendance ne retire rien d'encore utilisé ;
- `tomasvotruba/type-coverage`, à 100 % : chaque paramètre, retour, propriété et constante est typé nativement, un
  type PHPDoc précisant un type natif, jamais le remplaçant ;
- `tomasvotruba/cognitive-complexity` : 25 pour une méthode, 100 pour une classe. Une méthode au-dessus de la barre est
  découpée, ou porte son exception dans le `phil-dev.php` de son paquet, avec la raison.

`config/phpstan-symplify.php` ajoute une sélection des règles de `symplify/phpstan-rules`, une par une : une classe est
finale ou abstraite, aucune constante globale, les exceptions dans un espace de noms `Exception`, les attributs dans un
espace de noms `Attribute`, des valeurs d'enum uniques, aucune visibilité restreinte d'une méthode parente, une classe
par fichier, aucun `static::CONSTANT`, aucun appel de méthode sur un tableau, aucune étiquette de doc mal nommée.
`phpstan/extension-installer` ignore le paquet, qui chargerait chaque ensemble. Une interface reste là où son code la
lit le mieux, à côté de ses adaptateurs ou dans un espace de noms `Contract` : aucune règle n'en choisit un. Une
exception qu'un `phil-dev.php` déclare encore pour `symplify.requiredInterfaceContractNamespace` ne trouve rien et ne
fait rien échouer : la configuration générée lui donne `reportUnmatched: false`, jusqu'à ce que le paquet la retire.

`config/phpstan.neon` charge les règles de ce paquet décrites plus bas : les appels à un journaliseur PSR-3, les types
fantômes d'un mapping Doctrine, le secret de l'application comme clé HMAC, les affectations en chaîne, les propriétés
privées ou statiques déclarées de nouveau, et un tableau fusionné dans lui-même dans une boucle. La règle sur les
requêtes de Doctrine attend derrière un interrupteur : voir [plus bas](#une-requête-est-faite-de-chaînes-littérales).

`config/phpstan-symfony-ux.php` ajoute la règle de ce paquet sur les noms des composants, puis les règles de
`kocal/phpstan-symfony-ux`, une par une, pour qu'une nouvelle règle de ce paquet soit une décision. Elles ne regardent
une classe que quand elle porte `#[AsTwigComponent]` ou `#[AsLiveComponent]`, et un projet sans Symfony UX n'est pas
touché.

### Le nom d'un composant finit par `Component`

`ClassNameMustEndWithComponentRule`, identifiant `phil.componentClassName`, exige qu'une classe qui porte
`#[AsTwigComponent]` ou `#[AsLiveComponent]` ait un nom qui finit par `Component`, avec exactement cette casse.

Un suffixe dit d'un coup d'œil le rôle d'une classe, dans une liste de fichiers, une trace de pile ou une importation,
comme le font `Interface`, `Trait` et `Abstract…` pour les leurs : `AlertComponent` se lit comme un composant avant que
son fichier soit ouvert. Il garde aussi le nom à l'écart des mots que PHP réserve : un composant de liste ne peut pas
s'appeler `List`, alors que `ListComponent` est un nom valide. Le nom qu'utilisent les gabarits reste celui que dit
l'attribut, si bien que `<twig:Alert />` fonctionne toujours.

Refusé, avec le message `Class Alert carries #[AsTwigComponent]: its name must end with "Component", such as
AlertComponent.`, signalé sur la ligne du nom de la classe :

```php
#[AsTwigComponent('Alert')]
final class Alert
{
}
```

Accepté :

```php
#[AsTwigComponent('Alert')]
final class AlertComponent
{
}
```

La règle compare le nom résolu de l'attribut, un alias ou une casse différente compris, et ne charge jamais sa
classe : un projet sans Symfony UX l'exécute comme toute autre, et un paquet doté d'un composant facultatif n'arrête
pas PHPStan. Un attribut de même nom court venu d'un autre espace de noms, et une classe anonyme, sont laissés tels
quels. La règle remplace la `ClassNameMustNotEndWithComponentRule` de `kocal/phpstan-symfony-ux`, qui demande le
contraire et est laissée hors de `config/phpstan-symfony-ux.php`. La règle est chargée même quand `vendor-bin/phpstan`
n'a pas ce paquet, et son témoin, `tests/Witnesses/PhpStan/Alert.php`, prouve que la configuration commune la charge
encore.

### Un message de journal est une constante à paramètres substituables

`PsrLogContextRule` regarde chaque appel à un journaliseur PSR-3, un objet dont le type est
`Psr\Log\LoggerInterface` ou une classe qui l'implémente, de `emergency()` à `debug()` et `log()`, avec des arguments
positionnels ou nommés. Elle signale deux choses, chacune sous son propre identifiant :

| Identifiant | Signalé |
|---|---|
| `phil.psrLogMessage` | Un message construit par interpolation (`"Order {$id}"`), par concaténation (`'Order '.$id`) ou par `sprintf()` et `vsprintf()`, à moins que PHPStan sache que chaque valeur qu'il peut prendre est un littéral. |
| `phil.psrLogContext` | Un objet autre qu'un `Throwable` dans le contexte, à n'importe quelle clé, dans des tableaux imbriqués jusqu'à quatre niveaux, nommé par les clés qui y mènent. |

Un message construit à partir de ses valeurs est un nouveau message pour chaque valeur : un *handler* ne peut plus
regrouper les enregistrements d'un même événement, et la valeur se trouve là où un processeur qui masque ou retire une
clé du contexte ne la voit jamais. Un objet dans le contexte est sérialisé comme bon semble à chaque *handler*, avec
tout ce qu'il contient, renseignements personnels compris ; PSR-3 nomme le `Throwable` sous `exception` comme le seul
objet que porte un contexte. La correction est un message constant à paramètres substituables, et des scalaires,
comme des identifiants, dans le contexte.

Refusés, avec les messages `The message of LoggerInterface::info() is built by interpolation: write a constant message
with placeholders, such as "Order {order} shipped.", and pass the values in the context.` et `The context of
LoggerInterface::warning() holds an object of class App\Entity\Order under "order": only a Throwable, under
"exception", may be an object.` :

```php
$logger->info("Order {$order->getId()} shipped.");
$logger->warning('Order {order} late.', ['order' => $order]);
```

Acceptés :

```php
$logger->info('Order {order} shipped.', ['order' => $order->getId()]);
$logger->error('Order {order} failed.', ['order' => $order->getId(), 'exception' => $exception]);
$logger->debug('A message long enough to be split '.'over two literals.');
```

Un appel *nullsafe*, `$logger?->info()`, est vérifié comme tout autre. Un appel par une liste d'arguments dépaquetée,
un appelable de première classe ou un nom de méthode dynamique est laissé tel quel, tout comme une méthode du même nom
sur un objet qui n'est pas un journaliseur. Un message contenu dans une variable n'est pas suivi : la règle lit
l'expression écrite à l'appel.

Quand un appel doit rester tel quel, l'exception nomme son identifiant et son fichier dans le `phil-dev.php` du paquet,
avec la raison sur la ligne au-dessus, et jamais comme un commentaire `@phpstan-ignore` :

```php
'phpstan' => [
    'ignoreErrors' => [
        // The audit trail logs the subject as received; its normaliser masks the personal fields.
        ['identifier' => 'phil.psrLogContext', 'path' => 'src/Audit/AuditLogger.php'],
    ],
],
```

Les témoins `tests/Witnesses/PhpStan/LogMessage.php` et `LogContext.php` prouvent que la configuration commune charge
encore la règle.

### Un mapping Doctrine se tient à l'écart des types fantômes

`DoctrineMappingTypeRule` lit les attributs Doctrine de chaque classe tels qu'ils sont écrits, sans les charger :

| Identifiant | Signalé |
|---|---|
| `phil.doctrineMutableDate` | Une `#[Column]` de type `date`, `datetime`, `datetimetz`, `datetime_utc` ou `time`, par son nom ou par `Types::DATE_MUTABLE`, `DATETIME_MUTABLE`, `DATETIMETZ_MUTABLE`, `DATETIME_UTC_MUTABLE` ou `TIME_MUTABLE` ; une propriété de type `\DateTime`, déclarée ou promue, d'une entité, d'une classe intégrable ou d'une superclasse mappée, ou qui porte un attribut de mapping. |
| `phil.doctrineDecimal` | Une `#[Column]` de type `decimal`, par son nom ou par `Types::DECIMAL`. |

Doctrine reconnaît un changement en comparant la valeur qu'il a chargée à la valeur qu'il trouve : un `\DateTime`
changé sur place est le même objet, le changement n'est jamais écrit, et une entité qui partage l'instance en change
une autre à son insu. Une colonne `decimal` revient comme une chaîne, que la première opération arithmétique change en
flottant, avec son arrondi. Les formes qui tiennent sont les types de date immuables avec `\DateTimeImmutable`, et un
entier d'unités mineures ou une colonne de chaîne que le domaine analyse. Les témoins sont `DoctrineMutableDate.php` et
`DoctrineDecimal.php`.

### Un instant est stocké en UTC

`datetime_immutable` écrit l'heure murale du fuseau de l'objet et laisse tomber le fuseau : le même instant écrit depuis
deux serveurs, ou avant et après un changement de `date.timezone`, se relit comme deux moments.
`datetime_utc_immutable` écrit et lit chaque valeur en UTC. `UtcInstantRule` signale `phil.utcInstant` partout où l'on
donne à Doctrine `datetime_immutable` ou `datetimetz_immutable` :

- les constantes `Types::DATETIME_IMMUTABLE` et `Types::DATETIMETZ_IMMUTABLE`, dans un mapping, un schéma ou les types
  des paramètres d'une requête ;
- le nom, en minuscules comme Doctrine l'enregistre, passé à `setParameter()`, `createNamedParameter()`,
  `createPositionalParameter()`, `bindValue()`, `setTypeName()`, `addColumn()` ou `getType()`, ou rangé dans un
  tableau, sauf sous la clé `input` d'un formulaire Symfony, qui nomme une classe PHP ;
- une `#[Column]` qui le nomme ;
- une `#[Column]` sans type sur une propriété de type `\DateTimeImmutable` ou `\DateTimeInterface`, nullable ou non,
  que Doctrine mappe en `datetime_immutable`.

Une heure murale gardée à côté de son fuseau, comme le début d'un évènement dans le fuseau de son lieu, n'est pas un
instant : sa ligne porte `@phpstan-ignore phil.utcInstant` avec la raison. La règle attend derrière l'interrupteur
`phil.utcInstants`, éteint dans `config/phpstan.neon` ; un projet l'allume une fois ses colonnes converties, sans base
de référence :

```neon
parameters:
    phil:
        utcInstants: true
```

Les rangées qu'un paquet a écrites avant que ses colonnes passent à `datetime_utc_immutable` gardent l'heure murale du
fuseau dans lequel PHP tournait. `phil-dev utc:convert` les réécrit comme les mêmes instants en UTC (voir
[Les commandes](commands.md#utcconvert)). Ce paquet garde la règle allumée pour lui-même. Le témoin est `UtcInstant.php`.

### Le secret de l'application n'est jamais tel quel une clé HMAC

`HmacSecretKeyRule` regarde la clé de `hash_hmac()`, `hash_hmac_file()`, `hash_init()`, `sodium_crypto_auth()`,
`sodium_crypto_auth_verify()` et `sodium_crypto_generichash()`, et signale `phil.hmacSecretKey` quand la clé est le
secret de l'application tel qu'il est donné : le littéral `%kernel.secret%`, `getParameter('kernel.secret')`, ou une
variable, une propriété ou une clé de tableau nommée `secret`, `kernelSecret`, `appSecret` ou `applicationSecret` — les
noms sous lesquels un bundle reçoit `%kernel.secret%`.

Deux bundles qui calculent leurs empreintes avec le même secret font des empreintes qui concordent : un pseudonyme
fait par l'un reconnaît la personne derrière un pseudonyme fait par l'autre, et une signature faite pour un usage
passe pour un autre. Chaque usage dérive sa propre clé, sous un libellé qui lui est propre :

```php
$this->key = hash_hkdf('sha256', $secret, 32, 'phil_forms.email_digest');

return hash_hmac('sha256', $email, $this->key);
```

Une clé qui n'est pas celle de l'application, comme le germe d'un TOTP ou le secret partagé d'un fournisseur de
*webhooks*, est nommée d'après ce qu'elle est (`$seed`, `$signingKey`). Le témoin est `HmacSecretKey.php`.

### Une affectation en chaîne ne partage rien

`ChainedAssignmentRule` signale `phil.chainedAssignment` sur l'affectation extérieure d'une chaîne dont la valeur est
un `new`, comme dans `$a = $b = new Cart()`, qui donne aux deux cibles un même objet, ou qui écrit une propriété dotée
d'un hook `set`, comme dans `$total = $order->total = $amount`, qui donne à `$total` la valeur écrite plutôt que la
valeur que le hook a stockée. Une affectation par cible dit ce qui est voulu. Le témoin est `ChainedAssignment.php`.

### Une propriété privée ou statique n'est pas déclarée de nouveau

`InheritedPropertyRedeclarationRule` signale `phil.propertyRedeclaration` sur une propriété, déclarée ou promue,
qu'un parent déclare `private` ou `static`. Aucune n'est remplacée : une propriété privée déclarée de nouveau est une
seconde propriété que les méthodes du parent ne voient jamais, une propriété statique une seconde valeur que `self::`
dans le parent et `static::` dans l'enfant lisent séparément. Le témoin est `PropertyRedeclaration.php`.

### Un tableau n'est pas fusionné dans lui-même dans une boucle

`ArrayMergeInLoopRule` signale `phil.arrayMergeInLoop` sur `$all = array_merge($all, $part)`, ou sur
`array_merge_recursive()`, dans un `for`, un `foreach`, un `while` ou un `do` : chaque tour copie tout le tableau, et n
parties coûtent n² copies. Les parties sont recueillies et fusionnées une seule fois après la boucle,
`array_merge(...$parts)`, ou ajoutées avec `[]=`. Une fermeture ou une fonction dans la boucle n'est pas regardée,
puisque la boucle ne l'exécute pas. Le témoin est `ArrayMergeInLoop.php`.

### Une durée s'ajoute avec un intervalle

Dans un fuseau qui change d'heure, `modify()` déplace les aiguilles et relit le fuseau. `+30 minutes` à partir de
1 h 30 la nuit où l'on recule l'heure dure une heure et demie, `-1 second` à partir du second 1 h recule d'une heure et
une seconde, et `+2 hours` à cheval sur le changement du printemps n'en dure qu'une : une échéance, un bail ou la durée
de vie d'un jeton est faux d'une heure. Une horloge en UTC le cache, et une application règle `date.timezone`.

`ElapsedTimeRule` signale `phil.elapsedTime` sur des heures, des minutes ou des secondes passées au `modify()` d'une
date, ou à `DateInterval::createFromDateString()`, dont les intervalles se comportent de même. Elle lit une constante,
une concaténation, une chaîne interpolée, le format d'un `sprintf()` et les deux côtés d'un ternaire. Un intervalle du
constructeur dure ce qu'il dit :

```php
$expiresAt = $now->add(new DateInterval(\sprintf('PT%dS', $seconds)));
$since = $now->sub(new DateInterval('PT24H'));
```

`PT-5S` est refusé : un nombre de secondes qui peut être négatif passe par `setTimestamp()`, qui laisse tomber la
fraction de seconde, ou choisit `add()` ou `sub()` selon son signe. Les jours, les semaines et les mois avancent sur le
calendrier et restent à `modify()` ; une heure du jour se pose avec `setTime()`. La configuration partagée laisse les
tests de côté : ils avancent une horloge qu'ils ont réglée eux-mêmes. Le témoin est `ElapsedTime.php`.

### Un motif ancré à la fin refuse un saut de ligne final

Sans le modificateur `D`, `$` correspond aussi juste avant un saut de ligne final : `/^[a-z]+$/` accepte `"abc\n"`, qui
passe ensuite dans un identifiant, un en-tête ou un nom de fichier. `RegexEndAnchorRule` signale `phil.regexEndAnchor`
sur un motif qui commence par `^` et finit par `$` sans `D` : passé à une fonction `preg_*()` ou à la contrainte `Regex`
de Symfony, seul ou dans un tableau, ou rangé dans une constante de classe. Un motif assemblé par concaténation est lu
par ses deux bouts. `\z` est accepté, et le modificateur `m` aussi, avec lequel `$` est la fin d'une ligne.

La règle attend derrière l'interrupteur `phil.regexEndAnchors`, éteint dans `config/phpstan.neon` ; un projet l'allume
une fois que ses motifs portent `D`, sans baseline. Ce paquet la garde allumée pour lui-même. Le témoin est
`RegexEndAnchor.php`.

### Une requête est faite de chaînes littérales

`SqlLiteralRule` signale `phil.sqlLiteral` sur du SQL ou du DQL donné à Doctrine qui n'est pas une chaîne littérale.
Elle regarde la requête de `Connection::prepare()`, `executeQuery()`, `executeCacheQuery()`, `executeStatement()`,
`fetch*()` et `iterate*()` ; la table et les clés des données et des critères de `Connection::insert()`, `update()` et
`delete()` ; le DQL de `EntityManagerInterface::createQuery()` et le SQL de `createNativeQuery()` ; chaque argument de
`select()`, `addSelect()`, `from()`, des jointures, des familles `where()`, `having()` et `groupBy()`, de `orderBy()`,
`addOrderBy()`, `set()`, `update()`, `delete()`, `insert()` et `values()` du constructeur de requêtes de DBAL, clés et
valeurs d'un tableau comprises ; et chaque argument de `select()`, `addSelect()`, `orWhere()`, de la famille
`having()`, de `groupBy()`, `addGroupBy()`, `orderBy()`, `addOrderBy()` et `set()` du constructeur de requêtes de
l'ORM. Le reste du constructeur de l'ORM, `from()`, les jointures, `where()`, `andWhere()`, `update()` et `delete()`,
est vérifié par les stubs de phpstan-doctrine sous son paramètre `literalString`. Ces stubs couvrent aussi la connexion
de DBAL 4, mais phpstan-doctrine les choisit selon la version installée à côté de PHPStan, dans `vendor-bin/phpstan`,
qui n'a pas DBAL : la règle couvre elle-même la connexion.

Acceptés : une chaîne littérale, un entier, une *class-string*, null, un objet d'expression de l'ORM (`Expr\*`) ou une
`CompositeExpression`, un cas de `SortDirection`, et un tableau de ceux-là. L'est aussi une chaîne assemblée, par
concaténation, interpolation, `sprintf()` ou `implode()`, de parties acceptées et de ce que Doctrine écrit lui-même :

| Partie | Pourquoi elle est sûre |
|---|---|
| `getSQL()` du constructeur de requêtes de DBAL, `getDQL()` de celui de l'ORM | Le constructeur l'a écrite à partir des fragments que la règle vérifie. |
| `quoteIdentifier()`, `quoteSingleIdentifier()` de la connexion ou de la plateforme | Rien dans l'identifiant entre guillemets ne peut fermer ses guillemets. |
| `getTableName()`, `getColumnName()` de `ClassMetadata` | Les attributs de correspondance de l'entité déclarent le nom. |
| Un `get…SQL()`, un `get…Expression()` ou `modifyLimitQuery()` d'`AbstractPlatform` | La plateforme écrit le SQL ; chaque argument est vérifié comme une partie. |

```php
$connection->executeStatement('DELETE FROM '.$connection->quoteSingleIdentifier($table).' WHERE id = ?', [$id]);
$connection->executeQuery('SELECT id FROM ('.$builder->getSQL().') AS recent LIMIT '.$limit);   // int $limit
$connection->executeStatement($platform->getTruncateTableSQL($table));                        // reported: string
```

Une variable qui garde une requête assemblée plus tôt est une `string` pour PHPStan, quoi qu'elle contienne : la requête
s'écrit là où elle est donnée, ou la variable déclare `@var literal-string` après relecture.

Une valeur atteint la requête comme paramètre lié ; un identifiant vient d'une constante, d'une méthode qui le met
entre guillemets, ou du seul validateur de noms qui le vérifie et déclare ce qu'il rend :

```php
/**
 * @return literal-string
 */
private static function tableName(string $name): string
{
    if (1 !== preg_match('/^[a-z][a-z0-9_]{0,62}$/', $name)) {
        throw new InvalidTableName($name);
    }

    /** @var literal-string $name */
    return $name;
}
```

`grep -rn '@var literal-string'` liste alors chaque endroit où une chaîne devient littérale, à revoir. Un objet
d'expression est cru tel quel : ce dont il est fait revient à l'analyse de propagation (voir
[Les vérifications de sécurité](security.md#lanalyse-de-propagation)).

La règle et les stubs `literalString` attendent derrière un seul interrupteur, `phil.sqlLiteral`, éteint dans
`config/phpstan.neon`. Un projet l'allume dans son propre `phpstan.neon` une fois que chaque validateur de noms qu'il
garde déclare `@return literal-string`, sans base de référence :

```neon
parameters:
    phil:
        sqlLiteral: true
```

`doctrine.literalString` suit l'interrupteur. Ce paquet le garde allumé pour lui-même. Le témoin est `SqlLiteral.php`.

L'interrupteur charge aussi `resources/phpstan/dbal.stub` : les paramètres substituables de `createNamedParameter()` et
de `createPositionalParameter()`, un identifiant entre guillemets et le SQL qu'une plateforme écrit autour de fragments
littéraux sont des `literal-string`, pour passer par une variable ou un assistant. Un projet ne garde aucune copie de ce
stub.

Quel que soit l'interrupteur, `sprintf()` d'un format littéral et de chaînes littérales ou d'entiers est un
`literal-string`, comme leur concaténation : PHPStan l'oublie sauf si chaque argument est une constante.

### Les règles de `kocal/phpstan-symfony-ux`

| Sur | Les règles vérifient |
|---|---|
| Les Live Components | le `method` et le `fetchCredentials` de l'attribut ; les méthodes `#[LiveAction]` et `#[LiveListener]` sont publiques ; les méthodes de `hydrateWith`, `dehydrateWith` et `modifier` existent, avec la bonne signature ; une `LiveResponse` vient d'une action ou d'un écouteur *live* |
| Chaque composant | la classe est finale, `exposePublicProps` vaut `false`, aucune propriété `class` ni `attributes`, aucune propriété en lecture seule hors du constructeur, aucune méthode protégée, des propriétés publiques en camelCase ; `#[PreMount]`, `#[PostMount]` et `FromMethod` ont la bonne signature |

Avec `exposePublicProps: false`, un gabarit lit `this.limit`, pas `limit`. Une classe de composant en lecture seule qui
ne contient que ses services injectés reste permise : Rector demande ce mot-clé, si bien que
`symfonyUX.twigComponent.forbiddenReadonlyClass` est ignorée dans `config/phpstan.neon`.
`ForbiddenAttributesPropertyRule` a besoin de la classe de l'attribut : elle n'est chargée que quand le projet depuis
lequel elle s'exécute a Symfony UX, puisqu'un paquet doté d'un composant facultatif arrêterait sinon PHPStan. Un projet
dont le `vendor-bin/phpstan` n'a pas le paquet ne reçoit aucune de ces règles, et garde la règle sur le suffixe.

### Les appels interdits et leurs témoins

Les appels interdits sont les ensembles de `spaze/phpstan-disallowed-calls` — appels dangereux, d'exécution, non
sécurisés, laxistes et non sûrs face au temps — et ceux-ci, chacun avec son identifiant :

| Identifiant | Interdit | Permis dans les suites de tests |
|---|---|---|
| `phil.unserialize` | `unserialize()` | non |
| `phil.serialize` | `serialize()` | oui |
| `phil.dump` | `var_dump()`, `print_r()`, `var_export()`, `dd()`, `dump()` | oui |
| `phil.weakRandom` | `uniqid()`, `rand()`, `mt_rand()`, `shuffle()`, `array_rand()` | non |
| `phil.parseUrl` | `parse_url()` et `FILTER_VALIDATE_URL` : une adresse est analysée et validée par `phil/url`, selon la norme URL de WHATWG que suivent les navigateurs | oui |
| `phil.processState` | `setlocale()`, `putenv()`, `date_default_timezone_set()`, `ini_set()` : ce qu'ils fixent survit à la requête dans un *worker* ; la locale va aux formateurs intl, le fuseau horaire à la date. `exit` et `die` : un `exit` arrête le *worker*, pas la requête. `header()`, `header_remove()`, `setcookie()`, `setrawcookie()`, `http_response_code()`, `session_start()` : ils écrivent autour de la `Response`. `register_shutdown_function()` : elle s'exécute quand le *worker* s'arrête. Les superglobales `$_GET`, `$_POST`, `$_COOKIE`, `$_FILES`, `$_REQUEST`, `$_SESSION`, `$_SERVER` et `$_ENV` : la requête vient de la `Request`, la configuration du conteneur | oui |
| `phil.componentDispatcher` | l'`EventDispatcherInterface` du composant | non |
| `phil.systemTime` | l'heure du système : `time()`, `microtime()`, `new DateTimeImmutable()` et `new DateTime()` sans moment ou avec `now`, `date()` et `gmdate()` sans horodatage, `strtotime()` sans horodatage de base, `date_create()` et `date_create_immutable()` sans moment ; le code de production lit l'heure d'une horloge PSR-20, qu'un test fige, et mesure une durée avec `hrtime()` | oui, et les bancs d'essai et les cibles de fuzz |

Les nouvelles règles de `phil.processState` permettent, outre les suites de tests, les tests qui servent une
application par un contrôleur frontal qui leur est propre : un routeur du serveur intégré sous `tests/Browser`, un
script de *worker* sous `tests/Worker`, un serveur de conformité sous `tests/Conformance`. Un script sous `bin/` est un
point d'entrée de la console, qui peut sortir avec son code et lire `$_SERVER` et `$_ENV` ; une commande de la console
— une sous-classe de la `Command` de Symfony, ou une classe dotée de `#[AsCommand]` — peut lire `$_SERVER` et `$_ENV`
aussi, l'environnement de son propre processus.

Un **témoin** est un fichier sous `tests/Witnesses/PhpStan` qui doit échouer : son docblock annonce l'identifiant qui
l'arrête, entre accents graves après `Expected identifier:`. `phil-dev witnesses` échoue quand PHPStan ne signale plus
cet identifiant dans ce fichier, pour qu'une règle devenue muette fasse échouer la porte. Un témoin qui annonce `none`
est l'autre moitié : ce que les règles doivent accepter, comme `filter_var($email, FILTER_VALIDATE_EMAIL)` ou une clé
dérivée par `hash_hkdf()` ; il échoue quand PHPStan y signale quoi que ce soit, pour qu'une règle devenue trop large
échoue aussi. Les témoins se trouvent à côté des suites de tests, qui sont permises par leur nom (`tests/Unit`,
`tests/Integration`, `tests/Functional`, `tests/Support`, `tests/Fixtures`), pour rester sous chaque règle. Les règles
de ce paquet ont leurs jeux de données d'essai acceptés et refusés sous `tests/Fixtures/phpstan`, lus par leurs tests
unitaires.

Un espace de travail sans dossier `tests/Witnesses/PhpStan` vérifie les témoins de ce paquet, qui prouvent les règles
partagées dans sa propre installation de PHPStan. Un dossier sans fichier PHP échoue : rien ne serait vérifié.

## Rector

Les ensembles PHP lus dans `composer.json`, les ensembles Symfony, Doctrine et PHPUnit des versions installées, et les
ensembles préparés, sans qu'aucun numéro de version soit écrit nulle part. Il saute, dans les couches `Domain\Model`,
la règle qui rendrait une entité `readonly`, et trois règles dont les paquets font le choix inverse ; depuis Rector
2.9, aucun ensemble n'enregistre les règles qui apporteraient des collections Doctrine ou des constantes DBAL dans une
couche `Domain`. Rector signale, à la fin de l'exécution, chaque exclusion qui n'a rien trouvé
(`reportUnusedSkips()`) : le `rector.skip` d'un paquet se défait des exceptions dont il n'a plus besoin. Le rapport ne
fait rien échouer.

Les classes qui portent `#[AsCommandHandler]` ou `#[AsQueryHandler]`, les gestionnaires de `phil/ddd-bundle`, échappent à
`RemoveEmptyClassMethodRector` et à `RemoveUnusedPublicMethodParameterRector` : le bus passe le message, que le
gestionnaire le lise ou non. Le rapport peut nommer ces fichiers comme des exclusions dont les règles n'avaient pas besoin.

Dès que le projet exige [`phil/rector`](https://github.com/parler-haut-interagir-librement/rector), la configuration
prend ses règles : après la mise à jour d'un paquet PHIL, `composer rector:fix` renomme ce que la nouvelle version a
renommé.

Une règle est propre à ce paquet : `BenchAnnotationToAttributeRector` écrit les annotations de PHPBench en attributs de
phil/bench ; voir [Les bancs d'essai](benchmarks.md#depuis-phpbench).

## Deptrac et Arkitect

Deptrac vérifie où pointent les dépendances — voir [Les dépendances](dependencies.md). Arkitect vérifie ce qu'est une
classe : chaque classe dans un espace de noms des paquets ; `Domain\Model` finale et pas en lecture seule ;
`Domain\ValueObject` finale et en lecture seule ; des interfaces `Domain\Repository` nommées `*Repository` ; rien de
Doctrine dans un domaine sauf les attributs de mapping, ni le validateur, le conteneur, HTTP, Messenger, le
sérialiseur, les formulaires ou la sécurité ; ni ORM ni DBAL dans une couche d'application ; aucun événement de domaine
qui soit une enveloppe de Messenger. Chaque règle s'applique à `<Namespace>\<Layer>` et à `<Namespace>\*\<Layer>`.

## Les diagnostics de Symfony Language Tools

`phil-dev lsp` exécute `symfony lsp:check`, par le Symfony CLI, sur chaque application Symfony de l'espace de
travail : la racine et chaque membre dont le type de `composer.json` est `project` et qui a un `bin/console`, comme un
site ou un gabarit de projet. Il signale ce que le serveur de langage signale dans un éditeur : une route, un gabarit,
un service, une traduction ou un contrôleur Stimulus qui n'existe pas, une clé ou une option de configuration
inconnue, un *handler* qui a la mauvaise signature.

Chaque code est bloquant. La commande lit les codes que liste `symfony lsp:check --list-codes` et les donne tous à
`--fail-on`, et ne lit aucune référence : une application part propre et reste propre. Sous GitHub Actions, le rapport
emploie le format `github`, qui annote les fichiers. Les arguments après `--` vont à l'outil ; `--source-only`
l'empêche de démarrer l'application, ce qu'il fait sinon pour indexer ce que l'application enregistre à l'exécution.

Un bundle est vérifié par son noyau de test fonctionnel, `tests/Functional/App/TestKernel.php` : l'outil n'analyse
qu'une application, si bien que la commande copie le bundle sous le répertoire temporaire du système, à son chemin
relatif à la racine, avec un `composer.json` qui exige FrameworkBundle et un `vendor/` de liens vers celui de l'espace
de travail, dont l'`autoload.php` charge d'abord les espaces de noms du bundle depuis la copie. Un `.symfony-lsp.json`
généré à côté de la copie nomme le noyau, dans l'environnement `test`, sous le chemin du bundle ; rien n'est écrit dans
le dépôt, et la copie est retirée une fois vérifiée. Les diagnostics nomment les fichiers comme le dépôt. Un noyau qui
ne démarre pas — dont le constructeur demande plus qu'un environnement et un drapeau de débogage, par exemple — est
vérifié de nouveau avec `--source-only`, avec une note.

Un paquet qui a un `bin/console` sans être une application ni avoir de noyau de test est sauté avec une note, et un
espace de travail qui n'a ni l'un ni l'autre passe. `PHIL_DEV_PACKAGES` restreint les paquets vérifiés. Le Symfony CLI
doit être dans le `PATH` ; le `'gates' => ['lsp' => false]` de la racine désactive la porte.

Ce que l'outil ne voit pas dans un noyau de test apparaît comme manquant : un gabarit de l'application de test nommé
relativement au répertoire de projet du noyau, quand ce répertoire est `tests/Functional/App` et non la racine du bundle
(l'outil lit les chemins de `debug:twig` relativement au projet qu'il analyse) ; un gabarit d'une intégration que le
noyau n'enregistre pas, comme `@WebProfiler` ou `@EasyAdmin` ; une route ou un composant que le noyau ne charge pas ; un
gabarit d'un `ArrayLoader`. Chacun se corrige dans le noyau, ou dans le code qui le nomme.

## Les applications de test fonctionnel

`phil-dev lint-apps` vérifie la petite application que chaque bundle démarre pour ses tests fonctionnels, par la
propre console de cette application. Il trouve les noyaux sous `tests/Functional/` de chaque paquet analysé : les
classes concrètes dont le nom du parent finit par `Kernel`, lues dans les fichiers sans être chargées. Chaque noyau
démarre dans un processus qui lui est propre, dans l'environnement `test` avec le débogage activé et `TMPDIR` sous le
`var/tmp/` de la racine, comme pour les tests, et exécute :

| Commande | Vérifie |
|---|---|
| `lint:container` | chaque service : ses arguments et leurs types, tels que le conteneur les compile |
| `lint:expressions` | les expressions des attributs de contrôleur, comme `#[IsGranted]`, et celles que liste la configuration, comme le `allow_if` de `access_control` (Symfony 8.2) |
| `lint:translations` | chaque message de chaque catalogue que charge le traducteur, traduit dans chaque locale que l'application active, sinon en `en` et en `fr` : un message ICU qui ne se compile pas échoue |
| `lint:yaml --check-schema` | les fichiers YAML du dossier `config/` de l'application, selon le schéma JSON de sa configuration |

La porte échoue quand l'une d'elles échoue, ou quand le noyau ne démarre pas. Les tests démarrent les mêmes noyaux,
mais un service qu'aucun test ne demande n'est jamais construit : un mauvais type d'argument, une expression à qui il
manque une fonction ou une clé de configuration mal orthographiée atteint la porte avant d'atteindre une application.
Une expression que lit `lint:expressions` est une expression qu'un bundle déclare au collecteur d'expressions de
Symfony 8.2.

Une commande que l'application n'a pas est sautée avec une note : `lint:expressions` avant Symfony 8.2,
`lint:translations` sans le traducteur, `lint:yaml` sans fichiers YAML. Sans `opis/json-schema`, dont Symfony a besoin
pour `--check-schema`, `lint:yaml` ne vérifie que la syntaxe et le dit ; une racine qui l'exige dans `require-dev`
reçoit la vérification du schéma. Un noyau dont le constructeur a besoin de plus que `$environment` et `$debug` est
sauté aussi, puisqu'aucune console ne pourrait le construire. Un paquet laisse un noyau de côté par son nom de classe,
avec la raison, dans son `phil-dev.php` :

```php
return [
    // The API Platform processor of Mercure is defined without Mercure installed.
    'apps' => ['skip' => ['Phil\ExampleBundle\Tests\Functional\App\OpenApiKernel']],
];
```

## Doctrine Doctor

`phil-dev doctrine:audit`, ou `composer doctrine:audit`, exécute le `doctrine:doctor:analyze` de
[Doctrine Doctor](https://github.com/ahmed-bhs/doctrine-doctor) dans chaque application de test fonctionnel des paquets
qui requièrent `doctrine/orm` ou `doctrine/doctrine-bundle` : les noyaux que trouve `lint-apps`, chacun dans un
processus qui lui est propre, dans l'environnement `test` avec le débogage désactivé, pour que Symfony ne réécrive pas
le `reference.php` et le `schema.json` de l'application avec Doctrine Doctor dedans. Ses analyseurs lisent le mapping des
entités, la configuration de Doctrine et les dossiers de sources du paquet : une injection dans une requête, une
cascade ou un mode de chargement qui charge trop, un type qui ne convient pas à sa colonne, et bien d'autres
vérifications.

Les applications de test n'enregistrent pas Doctrine Doctor : la commande ajoute son bundle à ceux qu'enregistre chaque
noyau et construit le conteneur sous un `TMPDIR` qui lui est propre, vidé pour chaque noyau, pour qu'un conteneur
compilé sans lui ne soit jamais réutilisé. Un noyau sans DoctrineBundle est sauté, de même qu'un noyau dont le
constructeur demande plus que `$environment` et `$debug`. Les constats nomment leurs fichiers par rapport à la racine de
l'espace de travail, pour qu'une base de référence écrite dans une copie de travail corresponde dans une autre. Sans
l'ORM, l'analyseur des requêtes SQL brutes et celui de leurs sources sont laissés de côté : Doctrine Doctor 2.25 garde
le second sans le premier, et le conteneur ne se compilerait pas.

Le premier passage sur un paquet écrit sa base de référence, `tests/doctrine-doctor-baseline.json`, avec chaque constat
de ses noyaux, et passe ; la base de référence est commitée avec le paquet. Les passages suivants échouent sur un
constat que la base ne contient pas, à partir de la gravité `doctrine.fail_on` du `phil-dev.php` de la racine :
`info`, la valeur par défaut, `warning` ou `critical`. `--generate-baseline` réécrit les bases de référence, une fois
un constat corrigé ou accepté. Un paquet laisse un noyau de côté par son nom de classe, avec la raison, sous le
`doctrine.skip` de son `phil-dev.php`.

La racine requiert `ahmed-bhs/doctrine-doctor` en `require-dev`, avec ce que chargent ses services : `symfony/yaml`,
`twig/twig` et `symfony/validator`. Le script n'est pas l'une des portes tant que les constats existants sont mesurés.

## Les catalogues de traduction

`phil-dev check-catalogs`, ou `composer catalogs`, lit les catalogues sous `translations/` de chaque paquet avec les
chargeurs de Symfony — les fichiers nommés `<domain>[+intl-icu].<locale>.<format>`, le format étant `php`, `yaml`,
`yml` ou `json` — et les vérifie comme un traducteur les emploie. Un catalogue PHP peut nommer les constantes d'une
classe de son paquet ou d'un autre membre du monodépôt. `PHIL_DEV_PACKAGES` ou les paquets nommés restreignent les
membres.

| Code | Signifie |
|---|---|
| `catalog-unreadable` | Un catalogue qui ne se charge pas : une erreur de syntaxe, un fichier PHP qui ne renvoie aucun tableau. |
| `catalog-icu` | Un message d'un catalogue ICU, dont le domaine finit par `+intl-icu`, qui ne se compile pas avec le `MessageFormatter` d'intl. |
| `catalog-plural` | Un argument pluriel d'un message ICU sans une catégorie dont sa locale a besoin pour les nombres entiers, telles qu'ICU les applique : `one` et `other` en anglais et en français, `one`, `few`, `many` et `other` en polonais. Un cas explicite comme `=0` ou `=1` est bienvenu et ne tient jamais lieu de catégorie ; une catégorie qu'ICU ne donne qu'à de plus grands nombres, comme `many` pour un million en français, est bienvenue et jamais exigée. |
| `catalog-icu-outside` | Un `plural`, un `selectordinal` ou un `select` ICU dans un catalogue dont le domaine n'est pas `+intl-icu` : le traducteur l'affiche tel quel. |
| `catalog-choice` | Un message à barre, hors ICU, que `trans()` ne peut pas formater avec `%count%` à 0, 1, 2, 1,5 ou 1000000 : `{1}One\|]1,Inf[Many` n'a pas de forme pour 0, et lève une exception. |
| `catalog-keys` | Une clé d'un domaine que les catalogues anglais ont et que les catalogues français n'ont pas, ou l'inverse, ou un domaine sans ses catalogues français. Une clé que les catalogues anglais laissent de côté n'est pas signalée quand elle contient une espace : c'est alors la phrase anglaise que le traducteur affiche, comme le font les validateurs de Symfony. |

Chaque constat fait échouer la commande. Les catégories sont demandées à ICU, de 0 à 1 000, plutôt que recopiées d'une
table. Une locale autre que `en` et `fr` est compilée et vérifiée, jamais comparée.

## PHPUnit

`Unit` s'exécute sans noyau ni serveur ; `Integration` démarre un noyau ou parle à un vrai serveur, et est sautée sans
lui — ou rejoue ses enregistrements, voir [Les enregistrements HTTP](http-recordings.md). Les dépréciations, les avis,
les avertissements et les tests risqués font échouer l'exécution, sur chaque PHP de la matrice (`failOnRisky`) : un
test qui n'affirme rien, qui affiche quelque chose, ou qui laisse derrière lui un gestionnaire d'erreurs ou
d'exceptions.

`phil-dev test` exécute les suites avec ParaTest, un processus par cœur. Chaque test nomme ce qu'il couvre, avec
`#[CoversClass]` ou `#[CoversNothing]` (`requireCoverageMetadata`) : la couverture ne compte que ce qu'un test entend
tester, et Infection ne rejoue que les tests qui couvrent un mutant. `ergebnis/phpunit-slow-test-detector` liste les
tests qui dépassent une demi-seconde ; un test lent à dessein le dit avec `#[MaximumDuration]`.

Un test tient dans n'importe quel fuseau horaire. `composer test:timezones` exécute les suites une fois dans chaque
fuseau de `config/matrix.json`, America/Toronto, derrière UTC, et Asia/Kathmandu, devant lui de cinq heures trois
quarts : un test qui construit une date sans fuseau, ou relit ce qu'une base a stocké, y échoue quand il ne tient
qu'en UTC. C'est un script à part, une fois par nuit, jusqu'à ce que les suites qui échouent hors UTC soient corrigées ;
`phil-dev test --timezone=<name>` exécute un seul fuseau. Voir [Les commandes](commands.md#test).

## Infection

Infection 0.35 s'exécute depuis `vendor-bin/infection/`. La configuration est générée sous
`var/phil-dev/infection.json` : les dossiers sources de chaque paquet analysé, leurs exclusions et les exceptions
nommées de chaque manifeste. La barre est de 100 % de mutants tués et de mutants couverts tués. Un mutant qui survit
est un test manquant, ou du code que rien ne peut atteindre ; un mutant qu'aucun test ne peut distinguer est nommé
dans le manifeste du paquet avec sa raison, jamais excusé en abaissant la barre.

Un mutant dont les tests durent plus longtemps que le délai compte comme hors délai. Le délai d'Infection, 10
secondes, reste la valeur par défaut ; un paquet dont les tests sont lents à dessein, comme un index de recherche
construit pour chaque test, donne le sien dans son `phil-dev.php` :

```php
return [
    'infection' => ['timeout' => 60],
];
```

Infection lit une seule configuration, si bien que `var/phil-dev/infection.json` prend le plus long délai des paquets
analysés : tout le monodépôt dans l'exécution globale, les membres que nomme `PHIL_DEV_PACKAGES` quand il les
restreint. La valeur est un entier positif ; toute autre arrête la commande.

Infection et son exécution initiale des tests, qui recueille la couverture de la suite, s'exécutent avec la limite de
mémoire du `infection.memoryLimit` de la racine, `4G` par défaut : la suite d'un monodépôt de milliers de tests sous
couverture dépasse la limite d'un `php.ini`. La valeur est une limite de `php.ini`, des chiffres avec un `K`, un `M`
ou un `G` facultatif, ou `-1` pour aucune ; toute autre arrête la commande. Infection donne ensuite à l'exécution de
chaque mutant une limite tirée de ce qu'a utilisé l'exécution initiale.

```php
return [
    'infection' => ['memoryLimit' => '6G'],
];
```

`infection --changed` n'exécute que les tests des paquets qui contiennent les fichiers changés : un fichier appartient
au membre dont le dossier le contient, sinon à la racine. Les autres sont laissés hors de la configuration PHPUnit
qu'il génère, comme le sont les paquets prévus quand ils sont sautés — leurs dossiers de tests retirés de chaque suite
et exclus, leur code exclu de la source —, si bien que ni l'exécution initiale ni un mutant n'exécute leurs tests, et
que seul le code des paquets changés est couvert. Les propres chemins de la racine restent. Un changement à un membre
d'un grand monodépôt exécute les tests de ce membre, pas ceux de tout le monodépôt.

Infection reçoit chaque fichier changé comme un chemin absolu, un argument par fichier, après un `--` qui empêche une
option dont la valeur est facultative, comme `--ignore-msi-with-no-mutations`, de prendre le premier fichier pour sa
valeur. Il lit un chemin situé dans un dossier source de sa configuration comme un fichier à muter et tout autre
chemin existant comme un chemin de test qu'il remet à PHPUnit, et il résout un chemin relatif par rapport au dossier de
la configuration, `var/phil-dev/` ; seuls les fichiers changés situés dans les dossiers sources des paquets analysés
sont donc passés. Un fichier d'un paquet prévu qui est sauté, ou hors des `infection.directories` de son paquet, est
laissé de côté, et quand il n'en reste aucun, rien n'est muté. Une commande git qui échoue — une référence que git ne
connaît pas, ou un *worktree* dont git ne peut pas atteindre le dépôt — arrête la commande avec une erreur plutôt que
de passer pour un changement sans rien à muter.

Infection lit les suites et la source de `var/phil-dev/phpunit/phpunit.xml` quand la configuration PHPUnit de la
racine contient un motif : chaque `packages/*/src` ou `packages/*/tests/Unit` est écrit comme la liste des dossiers
qu'il trouve au moment où la configuration est générée. Infection réécrit les chemins de la configuration qu'il copie,
si bien que la liste qu'il lit ne dépend pas de la façon dont PHPUnit développe un motif à partir de cette copie, où
que se trouve la copie de travail.

`composer infection:changed` mute les fichiers ajoutés, modifiés ou renommés depuis le point où la branche a quitté la
référence de base, validés ou non, et les fichiers non suivis que git n'ignore pas. La base, sans
`PHIL_DEV_BASE_REF`, est celle de `origin/main` et de `main` que la branche a quittée en dernier : les fusions d'un
`main` local qui n'est pas encore poussé ne sont pas des changements de la branche. Pour les mêmes fichiers, le nombre
de mutants est le même d'une passe à l'autre ; il bouge avec les fichiers eux-mêmes — un fichier créé mais pas indexé,
un fichier indexé depuis, un renommage, une référence de base déplacée par un push ou un rebase — et c'est pourquoi
chacun d'eux compte de la même façon. Sous `--threads=max`, la part de mutants tués, hors délai ou échappés peut encore
bouger quand la machine est occupée : un mutant proche de son délai est tué à une passe et hors délai à la suivante, et
un paquet dont les tests sont lents à dessein donne son `infection.timeout`.

| Quand | Sur | Script |
|---|---|---|
| Une fois par lot, avant son commit | les fichiers changés depuis la référence de base, sur le PHP plancher | `composer infection:changed` |
| Chaque semaine et avant chaque version | tout le code, sur le PHP plancher | `composer infection` |
| Chaque semaine et avant chaque version | tout le code, sur le prochain PHP | `composer infection:next` |

Une passe qui signale des mutants qui « required more time than configured » ne les a pas jugés : Infection laisse de
côté un mutant dont les tests couvrants ont pris plus longtemps que le délai à l'exécution initiale, et le MSI couvert
ne le compte pas. Une machine occupée ou un pilote de couverture ralentit l'exécution initiale ; le paquet dont les
tests sont lents donne son `infection.timeout`, et la passe est relancée sur une machine plus calme.

### Des passes côte à côte

Chaque copie de travail écrit ses configurations sous son propre `var/phil-dev/` et les fichiers temporaires et les
journaux d'Infection sous son propre `var/infection/`, si bien que des passes de `--changed` s'exécutent en même temps
depuis des *worktrees* différents ; deux passes depuis une même copie de travail écrasent la configuration l'une de
l'autre. Dans le conteneur de `phil-dev php`, le dépôt d'un *worktree* est monté en lecture seule à côté du projet —
voir [La matrice des versions](version-matrix.md) —, si bien que `--changed` y liste les fichiers changés d'un
*worktree* comme sur l'hôte :

```sh
vendor/bin/phil-dev php floor -- php vendor/bin/phil-dev infection --changed
```

Infection démarre un processus par cœur moins un avec `--threads=max` : avec deux ou trois passes, chacune prend sa
part des cœurs, donnée après `--`.

```sh
vendor/bin/phil-dev infection --changed -- --threads=4
```

Une passe restreinte aux paquets de ses changements a besoin de peu de mémoire : l'exécution initiale de trois
bundles, 710 tests, culmine sous 300 Mio, bien en dessous de `infection.memoryLimit`. La valeur par défaut de `4G` reste
pour l'exécution complète, dont l'exécution initiale couvre tout le monodépôt. L'exécution de chaque mutant reçoit une
limite tirée de ce qu'a utilisé l'exécution initiale, si bien que la mémoire d'une passe croît avec ses fils
d'exécution, pas avec la taille du monodépôt.

Sur un monodépôt de 233 paquets et de 40 057 tests Unit, avec Xdebug comme pilote de couverture sur une machine à huit
cœurs, un changement à trois bundles exécute l'exécution initiale de leurs 710 tests et ses mutants en deux à sept
minutes, selon la charge de la machine. Mutée avec tous les tests et tout le code du monodépôt, la même modification
n'avait pas fini son exécution initiale après 57 minutes. Deux passes côte à côte, à quatre fils d'exécution chacune,
ont pris 2 minutes 14 secondes pour les trois bundles et 1 minute 13 secondes pour un autre bundle, chacune sous
220 Mio.

## Le miroir français de la documentation

Chaque paquet est documenté en anglais et en français. L'anglais ne bouge pas : `README.md` et `doc/<name>.md`. Le
français se trouve à côté, dans `README.fr.md` et `doc/fr/<name>.md`, avec les mêmes noms et la même arborescence.
`phil-dev check-translations`, ou `composer docs:translations`, compare les deux pour chaque paquet ;
`PHIL_DEV_PACKAGES` ou les noms qu'on lui donne les restreignent.

| Code | Sens | Effet |
|---|---|---|
| `translation-missing` | Un document anglais sans son miroir. | Échoue. |
| `translation-twin-missing` | Un document à la racine sans son jumeau français. | Signalé ; échoue là où `docs.twins` vaut `blocking`, ou avec `--require-twins`. |
| `translation-orphan` | Un miroir ou un jumeau sans son document anglais. | Échoue. |
| `translation-headings` | Pas autant de titres d'un niveau que l'anglais, code délimité laissé de côté. | Échoue. |
| `translation-code` | Un bloc de code délimité, chaîne d'information comprise, qui diffère de l'anglais, ou pas autant de blocs. | Échoue. |
| `translation-late` | L'anglais a changé depuis la traduction, ou le miroir n'a pas d'estampille. | Signalé. |

Une traduction en retard dont la structure a dérivé échoue aussi, sur ses titres ou sur son code.
`doc/fr-glossary.md`, écrit en français, n'a pas de document anglais.

### Les jumeaux français à la racine

Les autres documents à la racine d'un paquet — `CHANGELOG.md`, `CONTRIBUTING.md`, `CODE_OF_CONDUCT.md`, `SECURITY.md`
et tout autre `.md` — ont leur jumeau français à côté d'eux : `CHANGELOG.fr.md`, `CONTRIBUTING.fr.md`… Il en va de
même des documents à la racine d'un monodépôt, son `README.md` compris ; ils sont vérifiés avec les membres quand
aucun membre n'est désigné par son nom ou par `PHIL_DEV_PACKAGES`. `AGENTS.md`, écrit pour les agents de programmation,
et la licence n'ont pas de jumeau.

Un jumeau est comparé à son anglais comme l'est un miroir : son estampille, ses titres et ses blocs de code. Un jumeau
encore à écrire est signalé, sans échec, sur une ligne par paquet ; `-v` les liste un par un :

```text
packages/example: no French twin of CHANGELOG.md, SECURITY.md
0 blocking, 0 late, 2 missing, 0 advisory.
```

`--require-twins`, ou `docs.twins` fixé à `blocking` dans le `phil-dev.php` du paquet ou de la racine, fait de chacun
un échec d'un paquet bloquant :

```php
return [
    'docs' => ['twins' => 'blocking'],
];
```

`stamp-translations` estampille les jumeaux des paquets qu'il nomme avec leurs miroirs, et ceux à la racine d'un
monodépôt quand celui-ci est nommé par `.` ou par son nom Composer :

```sh
phil-dev stamp-translations . --file=CHANGELOG.md
```

### Comment une traduction en retard est trouvée

La première ligne d'un miroir est un commentaire HTML, qu'aucun lecteur ne voit, avec le SHA-256 du fichier anglais à
partir duquel il a été traduit :

```markdown
<!-- phil-dev source-sha256=c5c7ca5b657240367e91e4363fc79313246bb93458625263129fda313c8c3214 -->
```

La porte recalcule l'empreinte de l'anglais et compare. Les dates des fichiers ne disent rien, puisqu'une copie de
travail les réécrit. L'historique de git ne vaudrait pas mieux : un clone superficiel et un dépôt scindé ne l'ont pas,
et un commit qui touche les deux fichiers ne dit pas que le français a rattrapé son retard. Le contenu n'a besoin ni
de l'un ni de l'autre, et la même vérification donne la même réponse sur chaque machine. Les fins de ligne sont
normalisées avant le calcul de l'empreinte, pour qu'une copie de travail qui les convertit ne change rien.

Une fois que le français a rattrapé son retard, consignez-le :

```sh
phil-dev stamp-translations phil/example
phil-dev stamp-translations phil/example --file=doc/installation.md
```

La commande nomme ses paquets, pour qu'aucune exécution ne marque tout un monodépôt comme traduit, et `--file`, avec
le chemin anglais ou français, en garde dehors un document encore à traduire. Une estampille dit que cet anglais a été
lu : n'estampillez que ce qui a été traduit.

### Pendant que les paquets existants rattrapent leur retard

Le `docs.translations` de `phil-dev.php` dit si les échecs d'un paquet arrêtent la porte : `blocking` ou `advisory`.
La propre valeur d'un paquet l'emporte sur celle de la racine. Sans l'une ni l'autre, la porte suit `docs.public` : un
paquet public est bloquant, tout autre est indicatif, pour qu'un nouveau paquet passe avant que sa documentation
française soit écrite. Un paquet indicatif n'échoue jamais : il est résumé sur une ligne, et `-v` liste ses constats.

Pour laisser un monodépôt rattraper son retard, rendez la racine indicative :

```php
return [
    'docs' => ['translations' => 'advisory'],
];
```

La porte devient bloquante à la publication. `phil-dev new` n'écrit aucune ligne `translations` : le nouveau paquet
est indicatif jusqu'à ce qu'il soit scindé vers son dépôt public. Sa publication fixe `public`, qui est bloquant à lui
seul dans une racine sans `docs.translations` ; sous une racine indicative, la publication active aussi la porte dans
le propre `phil-dev.php` du paquet :

```php
return [
    'paths' => ['src', 'tests'],
    'docs' => ['public' => true, 'translations' => 'blocking'],
];
```

Un paquet traduit plus tôt peut activer la porte avant sa publication avec la même ligne. Quand le dernier paquet a
rattrapé son retard, la clé quitte la racine.

Le français suit [le glossaire](../fr-glossary.md) : ses mots, son ton et ce qui reste en anglais.
