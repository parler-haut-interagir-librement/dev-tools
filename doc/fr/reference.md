<!-- phil-dev source-sha256=6849c507c816a2874eca209315d34c11eeeb48288605b5e72553e8d498e966a6 -->
# Référence

| Type | Rôle |
|---|---|
| `Console\Application` | `phil-dev` et ses commandes. |
| `Command\*Command` | Une classe par commande ; `WorkspaceCommand` leur donne la racine et l'exécuteur de processus. |
| `Workspace\Workspace`, `Package`, `PackageRole`, `Manifest` | La racine, les membres et les paquets installés, avec leur `composer.json` et leur `phil-dev.php`. |
| `Workspace\MemberAutoloader` | Ajoute au `ClassLoader` de Composer les préfixes PSR-4 des membres, lus dans leur propre `composer.json`. |
| `Config\Tooling` | Ce que lisent les configurations communes de PHP-CS-Fixer, de Rector, de PHPStan et d'Arkitect. |
| `Config\DeptracConfig`, `Layer`, `LayerKind` | La configuration de Deptrac générée. |
| `Config\NamespaceExpression` | L'espace de noms par lequel commence une expression rationnelle d'une couche, et une expression resserrée par celles qui commencent à l'intérieur, pour qu'une classe ne soit que dans une seule couche générée. |
| `Config\Integrations` | Les intégrations facultatives des bundles : les dossiers que regroupe la couche `Integration` d'un bundle, et les couches `Suggested…` des paquets qu'il suggère. |
| `Config\InfectionConfig` | La configuration d'Infection générée. |
| `Config\PsalmConfig` | La configuration de Psalm générée pour l'analyse de propagation. |
| `Config\TwigStanConfig` | La configuration de TwigStan générée et sa configuration PHPStan. |
| `Config\BiomeConfig` | La configuration de Biome générée et la version de Biome. |
| `Config\ChurnConfig` | La configuration de churn-php générée. |
| `Config\DocsLintConfig` | Les configurations générées de cspell, de markdownlint et de Vale, et les fichiers qu'elles lisent. |
| `Config\CaptainHookConfig` | Le `captainhook.json` qu'écrit `init` : des lignes de commande fixes, les fichiers indexés lus par `phil-dev staged`. |
| `Config\YamlWriter` | Le YAML des configurations générées. |
| `Matrix\Matrix`, `Version`, `VersionStatus` | Les versions de PHP et de Symfony de `config/matrix.json`. |
| `Init\Initializer`, `ComposerJson`, `InitResult`, `InitStatus` | Ce qu'écrit `init`. |
| `Skeleton\PackageName`, `SkeletonWriter` | Ce qu'écrit `new`. |
| `Docs\DocsChecker`, `Finding` | Les vérifications de la documentation. |
| `Docs\TranslationChecker` | Les vérifications du miroir français, et si les échecs d'un paquet sont bloquants. |
| `Docs\Mirrors` | Où vit le miroir français d'un document, et quels documents en ont un. |
| `Docs\SourceStamp` | Le SHA-256 de la source anglaise sur la première ligne d'un miroir. |
| `Docs\MarkdownStructure` | Les titres par niveau et les blocs de code délimités d'un texte Markdown. |
| `Docs\FrenchDictionary` | Le dictionnaire français de cspell : sa version épinglée, où il est installé, la commande npm qui l'installe. |
| `Workspace\TestKernels` | Les noyaux des applications de test fonctionnel d'un paquet, trouvés par la lecture des fichiers. |
| `Witness\WitnessChecker` | Les témoins des règles PHPStan. |
| `PhpStan\Rules\ClassNameMustEndWithComponentRule` | La règle PHPStan sur les noms des Twig Components et des Live Components ; voir [plus bas](#les-règles-phpstan). |
| `PhpStan\Rules\PsrLogContextRule` | La règle PHPStan sur le message et le contexte des appels à un journaliseur PSR-3 ; voir [plus bas](#les-règles-phpstan). |
| `PhpStan\Rules\DoctrineMappingTypeRule`, `HmacSecretKeyRule`, `ChainedAssignmentRule`, `InheritedPropertyRedeclarationRule`, `ArrayMergeInLoopRule`, `LoopAssignmentFinder` | Les règles PHPStan sur les mappings Doctrine, les clés HMAC, les affectations en chaîne, les propriétés déclarées de nouveau et les fusions dans les boucles ; voir [plus bas](#les-règles-phpstan). |
| `PhpStan\Rules\ElapsedTimeRule`, `RegexEndAnchorRule` | Les règles PHPStan sur les heures, les minutes et les secondes ajoutées à une date, et sur les motifs qui acceptent un saut de ligne final, la seconde derrière l'interrupteur `phil.regexEndAnchors` ; voir [plus bas](#les-règles-phpstan). |
| `PhpStan\Rules\SqlLiteralRule` | La règle PHPStan sur le SQL et le DQL donnés à Doctrine, derrière l'interrupteur `phil.sqlLiteral` ; voir [plus bas](#les-règles-phpstan). |
| `PhpStan\Rules\UtcInstantRule` | La règle PHPStan qui stocke chaque instant en `datetime_utc_immutable`, derrière l'interrupteur `phil.utcInstants` ; voir [plus bas](#les-règles-phpstan). |
| `PhpStan\SprintfLiteralStringExtension` | Le type de `sprintf()` d'arguments littéraux : un `literal-string`. |
| `Rector\BenchAnnotationToAttributeRector`, `BenchAnnotations` | La règle Rector qui écrit les annotations de PHPBench en attributs de phil/bench ; voir [Les bancs d'essai](benchmarks.md#depuis-phpbench). |
| `PhpStan\DbalStubFiles` | Le stub `literal-string` de DBAL, derrière l'interrupteur `phil.sqlLiteral`. |
| `Doctrine\UtcConversion`, `UtcConversionReport` | Les rangées d'une colonne passées de l'heure murale d'un fuseau à UTC, pour `utc:convert`. |
| `Conventions\ConfigurationConventions`, `ConfigurationTreeReader`, `RecipeReader`, `ConfigurationOption`, `TreeFrame`, `TreeFrameKind` | Les conventions de la configuration d'un bundle que signale `check-config`. |
| `Fuzz\RegexGenerator`, `Fuzz\Regex\*` | Les chaînes qu'une expression régulière accepte, tirées avec un germe fixe, pour les cibles de fuzzing et les tests ; voir [Les vérifications de sécurité](security.md#des-chaînes-tirées-dune-expression-régulière). |
| `Process\ProcessRunner`, `LocalProcessRunner`, `ProcessResult` | Les processus qu'exécutent les commandes, sans shell, avec un délai quand on en donne un, leur sortie d'erreur capturée avec la sortie standard sur demande. |
| `Split\SecurityFiles` | Les fichiers de sécurité d'un dépôt scindé et d'un monodépôt, le dépôt vers lequel un paquet est scindé, et son badge OpenSSF Scorecard. |
| `Split\ArchiveRules` | Ce que l'archive Composer d'un paquet laisse de côté, d'après son `.gitattributes` et son `archive.exclude`, et ce qu'elle doit garder. |
| `Split\SecurityCommit` | Le commit des fichiers de sécurité par-dessus un commit scindé, et la pointe de la branche publiée qu'il fusionne. |
| `Merge\MergeLock`, `LockHolder`, `LockTakeover` | Le verrou des fusions d'un dépôt, ce qu'il dit de la fusion qui le détient, et sa reprise à une fusion qui s'est arrêtée. |
| `Merge\MergeMessage`, `Worktrees`, `MergeFailure` | Le message du commit de fusion d'un lot, le *worktree* de chaque branche, et le code de sortie de chaque étape de `merge-lot`. |
| `Process\Executables` | Les programmes du `PATH` : splitsh-lite, cspell, markdownlint-cli2, Vale, npx. |
| `Bench\WorkerBench`, `WorkerBenchResult` | Les requêtes du banc d'essai en mode *worker* et leurs centiles. |
| `Services\TestServices` | Les vrais serveurs et leurs variables. |
| `Testing\ServiceUrl`, `HttpRecording`, `FreePort` | Les assistants des tests d'intégration et des tests navigateur. |
| `Testing\RouteSmokeTesting`, `SmokeRoutes` | Le test de fumée des routes d'un noyau de test, et les routes GET qu'il demande ; voir [Les tests](testing.md#le-test-de-fumée-des-routes). |
| `Testing\QueryBudget`, `Testing\Query\QueryCountingMiddleware`, `QueryLog`, `QueryShape` | Le budget de requêtes d'une page de liste dans un noyau de test, et le middleware DBAL qui compte ses requêtes par forme ; voir [Les tests](testing.md#le-budget-de-requêtes). |
| `Castor\Settings`, `Commands` | Ce que les tâches Castor communes lisent de `PHIL_CASTOR`, et les commandes et les résumés de couverture qu'elles construisent et lisent ; voir [Les tâches Castor](castor.md). |
| `DevTools`, `Files` | Où se trouve ce paquet, la lecture de ses fichiers et le retrait des dossiers qu'il génère. |
| `Exception\DevToolsException` | Implémentée par chaque exception du paquet. |
| `Exception\InvalidCastorSettings` | Un réglage de `PHIL_CASTOR` que refusent les tâches Castor communes. |
| `Exception\UnsupportedPattern`, `RejectedCaseAccepted` | Un motif dont le générateur d'expressions régulières ne peut rien tirer ; un cas rejeté que son motif accepte, ou aucun cas donné. |

| Fichier | Rôle |
|---|---|
| `config/php-cs-fixer.php`, `rector.php`, `arkitect.php` | Les configurations communes qu'appellent les minces fichiers. |
| `config/phpstan.neon`, `phpstan-disallowed.neon` et `.php`, `phpstan-symplify.php`, `phpstan-symfony-ux.php`, `phpstan-workspace.php` | La configuration commune de PHPStan. |
| `config/twig-loader.php` | L'environnement Twig avec lequel TwigStan compile, quand aucun paquet ne nomme le sien. |
| `config/phpstan-witnesses.neon` et `.php` | L'analyse des témoins. |
| `config/matrix.json` | La matrice des versions. |
| `resources/init/`, `resources/skeleton/` | Les gabarits de `init` et de `new`, le miroir français de la documentation compris. |
| `doc/fr-glossary.md` | Les mots et le ton de la documentation française. |
| `resources/security/split/`, `resources/security/monorepo/` | Les gabarits Dependabot et OpenSSF Scorecard d'un dépôt scindé ; la politique et le workflow Snyk d'un monodépôt public. |
| `resources/castor/tasks.php` | Les tâches Castor communes qu'importe le `castor.php` d'une application ; voir [Les tâches Castor](castor.md). |
| `resources/compose.yaml` | Les vrais serveurs, et FrankenPHP pour le banc d'essai en mode *worker*, sur l'image simple et sur `bench-ext`. |
| `resources/bench-ext/Dockerfile` | L'image des bancs d'essai dotée d'extensions PHP, construite à la demande. |
| `resources/lint/app.php` | Vérifie une application de test fonctionnel par sa propre console, pour `lint-apps`. |
| `resources/doctrine/audit.php` | Exécute Doctrine Doctor dans une application de test fonctionnel, pour `doctrine:audit`. |
| `package.json` | Les dépendances npm de développement : le dictionnaire français de cspell. |
| `resources/biome/download.php` | Télécharge Biome par `kocal/biome-js-bundle`, sans noyau Symfony. |
| `resources/docs/words.txt`, `resources/docs/vale/Phil/` | Les mots communs de cspell, et le style de Vale. |
| `resources/php/Dockerfile` | L'image d'un PHP de la matrice. |
| `resources/psalm/request-host.phpstub` | Le modèle de la propagation `request_host` de `phil-dev taint`. |
| `resources/psalm/request-input.phpstub` | Ce qu'un client envoie par une requête Symfony, comme source de propagation de `phil-dev taint`. |
| `resources/psalm/sql.phpstub` | Les puits SQL des constructeurs de requêtes de DBAL et de l'ORM et d'un gestionnaire d'entités, pour `phil-dev taint`. |
| `resources/autoload-members.php` | Le chargeur automatique des membres, pour l'`autoload-dev` d'un monodépôt. |

## Les règles PHPStan

Les règles de ce paquet s'exécutent dans PHPStan, qui les charge depuis le `config/phpstan.neon` commun qu'inclut
chaque projet : la règle sur les composants par `config/phpstan-symfony-ux.php`, les autres directement. Elles ne
dépendent de rien d'autre à l'exécution, et lisent les attributs et les noms tels qu'ils sont écrits, sans charger
leurs classes.

| Règle | Identifiant | Exige |
|---|---|---|
| `ClassNameMustEndWithComponentRule` | `phil.componentClassName` | Une classe qui porte `#[AsTwigComponent]` ou `#[AsLiveComponent]` a un nom qui finit par `Component`, avec exactement cette casse. |
| `PsrLogContextRule` | `phil.psrLogMessage` | Le message d'un appel à un journaliseur PSR-3 n'est pas construit par interpolation, par concaténation, par `sprintf()` ou par `vsprintf()`, à moins que sa valeur soit un littéral. |
| `PsrLogContextRule` | `phil.psrLogContext` | Le contexte d'un appel à un journaliseur PSR-3 ne contient aucun objet autre qu'un `Throwable`, jusqu'à quatre niveaux de tableaux imbriqués. |
| `DoctrineMappingTypeRule` | `phil.doctrineMutableDate` | Un mapping Doctrine n'a aucun type de date mutable (`Types::DATE_MUTABLE`, `DATETIME_MUTABLE`, `DATETIMETZ_MUTABLE`, `DATETIME_UTC_MUTABLE`, `TIME_MUTABLE` ou leurs noms) ni aucune propriété `\DateTime` mappée. |
| `DoctrineMappingTypeRule` | `phil.doctrineDecimal` | Un mapping Doctrine n'a aucune colonne `decimal`. |
| `HmacSecretKeyRule` | `phil.hmacSecretKey` | Le secret de l'application n'est pas tel quel la clé d'un HMAC : `hash_hkdf()` en dérive une par usage. |
| `ChainedAssignmentRule` | `phil.chainedAssignment` | Une affectation en chaîne ne donne pas un même nouvel objet à plusieurs cibles et ne transmet pas la valeur écrite dans une propriété dotée d'un hook `set`. |
| `InheritedPropertyRedeclarationRule` | `phil.propertyRedeclaration` | Une classe ne déclare pas de nouveau une propriété qu'un parent déclare `private` ou `static`. |
| `ArrayMergeInLoopRule` | `phil.arrayMergeInLoop` | Une boucle ne fusionne pas un tableau dans lui-même avec `array_merge()` ou `array_merge_recursive()`. |
| `ElapsedTimeRule` | `phil.elapsedTime` | Des heures, des minutes et des secondes s'ajoutent à une date avec `add()` ou `sub()` et un intervalle du constructeur, jamais avec `modify()` ni `DateInterval::createFromDateString()`. |
| `RegexEndAnchorRule` | `phil.regexEndAnchor` | Un motif ancré de `^` à `$` porte le modificateur `D`, ou finit par `\z` ; éteinte tant qu'un projet n'allume pas `phil.regexEndAnchors`. |
| `UtcInstantRule` | `phil.utcInstant` | On ne donne jamais à Doctrine `datetime_immutable` ni `datetimetz_immutable`, par constante, par nom ou par une `#[Column]` sans type sur un `\DateTimeImmutable` : un instant est `datetime_utc_immutable` ; éteinte tant qu'un projet ne règle pas `phil.utcInstants`. |
| `SqlLiteralRule` | `phil.sqlLiteral` | Le SQL ou le DQL donné à une connexion, un gestionnaire d'entités ou un constructeur de requêtes de Doctrine est une chaîne littérale, un entier, une *class-string*, null, un objet d'expression ou un cas de `SortDirection`, ou une chaîne assemblée de ceux-là et du SQL qu'écrit Doctrine (`getSQL()`, un identifiant entre guillemets, un nom de la correspondance, le SQL d'une plateforme), par concaténation, `sprintf()` ou `implode()` ; éteinte tant qu'un projet ne règle pas `phil.sqlLiteral`. |

Un suffixe dit d'un coup d'œil le rôle d'une classe, comme le font `Interface`, `Trait` et `Abstract…`, et garde un nom
à l'écart des mots que PHP réserve : `ListComponent` est un nom de classe valide, `List` ne l'est pas. La règle
remplace la `ClassNameMustNotEndWithComponentRule` de `kocal/phpstan-symfony-ux`, qui demande le contraire et n'est
plus chargée. Elle compare le nom résolu de l'attribut sans charger sa classe, si bien qu'un projet sans Symfony UX
l'exécute sans risque.

```php
// Refused: Class Alert carries #[AsTwigComponent]: its name must end with "Component", such as AlertComponent.
#[AsTwigComponent('Alert')]
final class Alert
{
}

// Accepted.
#[AsTwigComponent('Alert')]
final class AlertComponent
{
}
```

Voir [Les portes de qualité](quality-gates.md#le-nom-dun-composant-finit-par-component) pour les détails.

Un message de journal construit à partir de ses valeurs est un nouveau message pour chaque valeur, qu'un *handler* ne
peut pas regrouper et qu'un processeur ne peut pas masquer ; un objet dans le contexte est sérialisé comme bon semble
à chaque *handler*. Le journaliseur est reconnu par son type, comparé par son nom, si bien qu'un projet sans
`psr/log` exécute la règle sans risque.

```php
// Refused: phil.psrLogMessage, then phil.psrLogContext.
$logger->info("Order {$order->getId()} shipped.");
$logger->warning('Order {order} late.', ['order' => $order]);

// Accepted.
$logger->info('Order {order} shipped.', ['order' => $order->getId()]);
$logger->error('Order {order} failed.', ['order' => $order->getId(), 'exception' => $exception]);
```

Voir [Les portes de qualité](quality-gates.md#un-message-de-journal-est-une-constante-à-paramètres-substituables)
pour les détails et la façon de déclarer une exception.
