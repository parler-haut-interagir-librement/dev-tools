<!-- phil-dev source-sha256=22b5cebc2683019eaca684d44a5272311ccbe7ab27c45a305f6d072acdb14a1f -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/dev-tools` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/), et les versions suivent le
[versionnage sémantique](https://semver.org/).

## Non publié

La prochaine version est la 0.11.0-alpha.

### Ajouté

- La configuration Rector partagée prend les règles de `phil/rector`, qui font passer un projet d'une version d'un paquet
  PHIL à la suivante, dès que le projet l'exige. Voir `doc/fr/quality-gates.md`.

### Corrigé

- `phil-dev merge-lot` retire aussi les dossiers temporaires que les tests du *worktree* ont laissés sous `/tmp`, une
  fois le *worktree* retiré. Voir `doc/fr/workflow.md`.
- `phil-dev check-packages` retire la copie d'un paquet quand une étape lance une exception, et les copies laissées par
  une exécution tuée. Voir `doc/fr/commands.md`.

## 0.10.0-alpha - 2026-12-26

### Ajouté

- `BenchAnnotationToAttributeRector`, dans la configuration commune de Rector : les annotations de PHPBench des classes
  nommées `*Bench` deviennent des attributs de phil/bench, qui les refuse. Voir `doc/fr/benchmarks.md`.

### Modifié

- **Rupture.** `phil-dev bench` exécute phil/bench, dans `vendor/` ou dans `vendor-bin/bench`, et non plus PHPBench :
  sans phil/bench, la commande échoue et dit quoi installer. Le seuil de `--compare` est de 5 % par défaut, au lieu de
  10. Voir `doc/fr/benchmarks.md`.

### Retiré

- `config/phpbench.json`, ainsi que le `phpbench.json` et le `vendor-bin/phpbench` qu'écrivait `phil-dev init` : PHPBench
  exige `doctrine/annotations`, qui est abandonné.

## 0.9.0-alpha - 2026-12-22

### Ajouté

- `SprintfLiteralStringExtension` : PHPStan garde `literal-string` à travers `sprintf()` d'un format littéral et de
  chaînes littérales ou d'entiers. Voir `doc/fr/quality-gates.md`.
- `resources/phpstan/dbal.stub`, chargé avec `phil.sqlLiteral` : les paramètres substituables du constructeur de requêtes
  de DBAL, un identifiant entre guillemets et le SQL d'une plateforme sont des `literal-string`. Un projet qui gardait son
  propre `phpstan-dbal.stub` le retire.
- `phil-dev infection --changed` prend des fichiers et des dossiers de code source après `--`, et ne garde que les
  fichiers changés qu'ils contiennent ; l'exécution initiale des tests charge Xdebug quand PHP ne charge aucun pilote de
  couverture et que Xdebug est installé. Voir `doc/fr/commands.md`.
- `hygiene.maxFileSize` dans le `phil-dev.php` de la racine : `staged hygiene` refuse un fichier indexé qui dépasse cette
  taille ; aucune limite par défaut. Voir `doc/fr/commands.md`.
- `UtcInstantRule` (`phil.utcInstant`) : un instant va en base en `datetime_utc_immutable`. La règle signale
  `Types::DATETIME_IMMUTABLE` et `Types::DATETIMETZ_IMMUTABLE`, les noms `datetime_immutable` et `datetimetz_immutable`
  passés aux méthodes de DBAL qui prennent un type ou rangés dans un tableau (sauf l'option `input` d'un formulaire
  Symfony), une `#[Column]` qui les nomme, et une `#[Column]` sans type sur une propriété `\DateTimeImmutable` ou
  `\DateTimeInterface`. Derrière l'interrupteur `phil.utcInstants`, éteint dans `config/phpstan.neon`, allumé dans ce
  paquet ; témoin `UtcInstant.php`. Voir `doc/fr/quality-gates.md`.
- `phil-dev utc:convert <table.colonne…> --from=<fuseau>` réécrit les rangées qu'une colonne a écrites comme l'heure
  murale d'un fuseau en mêmes instants en UTC, pour les paquets qui passent à `datetime_utc_immutable` : une URL Doctrine
  de MySQL, MariaDB, PostgreSQL ou SQLite par `--url` ou `DATABASE_URL`, rien d'écrit sans `--force`, une transaction
  par colonne, aucune clé primaire requise, heures murales répétées et sautées comptées. Exige `ext-pdo`. Voir
  `doc/fr/commands.md`.
- `QueryBudget`, un trait pour un `KernelTestCase` : `assertQueryBudget()` échoue quand une action envoie à la base plus
  de requêtes que son budget, et les donne par forme, la plus répétée d'abord. `QueryCountingMiddleware::register()`
  ajoute à un noyau de test le middleware DBAL qui compte. `doc/fr/testing.md` donne aussi les règles pour lire une liste
  avec Doctrine : une collection par jointure au plus, aucune sous `setMaxResults()`, et l'indication de lecture seule.
- `ElapsedTimeRule` (`phil.elapsedTime`) : des heures, des minutes ou des secondes passées à `modify()` ou à
  `DateInterval::createFromDateString()` sont fausses d'une heure autour d'un changement d'heure ; `add()` et `sub()`
  avec un intervalle du constructeur ne le sont pas. Active pour tous les projets, sauf dans les tests ; témoin
  `ElapsedTime.php`. Voir `doc/fr/quality-gates.md`.
- `RegexEndAnchorRule` (`phil.regexEndAnchor`) : un motif ancré de `^` à `$` sans le modificateur `D` accepte un saut de
  ligne final. Derrière l'interrupteur `phil.regexEndAnchors`, éteint dans `config/phpstan.neon`, allumé dans ce
  paquet ; témoin `RegexEndAnchor.php`. Voir `doc/fr/quality-gates.md`.

### Modifié

- `phil-dev bench` exécute phil/bench là où il est installé, dans `vendor/` ou dans `vendor-bin/bench`, et garde ses
  options : la référence va dans `var/bench`, et `--compare` échoue sur plus de requêtes SQL, ou sur un ralentissement
  au-delà du seuil que le test de Mann-Whitney distingue du bruit. Un chemin après `--` remplace les répertoires
  `tests/`. Sans phil/bench, PHPBench s'exécute comme avant. Voir `doc/fr/benchmarks.md`.
- `phil-dev test` lance ParaTest, ou PHPUnit sans lui, avec un `memory_limit` de 3 Go ; les processus de travail de
  ParaTest gardent celui de `php.ini`. La suite d'un monodépôt de 80 000 tests manquait de mémoire à 1 Go après son
  dernier test.
- `phil-dev witnesses` vérifie les témoins de ce paquet dans un espace de travail qui n'en a pas, au lieu de passer sans
  rien vérifier, et échoue quand un dossier de témoins ne contient aucun fichier PHP.
- `phil.doctrineMutableDate` signale aussi `datetime_utc` (`Types::DATETIME_UTC_MUTABLE`), le type UTC mutable, et
  propose `Types::DATETIME_UTC_IMMUTABLE`.

### Corrigé

- La configuration Rector partagée saute `RemoveEmptyClassMethodRector` et `RemoveUnusedPublicMethodParameterRector` sur
  les classes qui portent `#[AsCommandHandler]` ou `#[AsQueryHandler]`, dont le bus passe le message, qu'elles le lisent
  ou non.
- `phil-dev merge-lot` efface les caches des noyaux de test du *worktree* après un rebasage qui a déplacé la branche : un
  conteneur compilé avant lui nommait des gabarits et des classes que le nouveau `main` avait retirés, et les tests
  échouaient.
- Les noms, les versions, les URL et les options que lit ce paquet refusent un saut de ligne final, et une clé YAML qui
  finit par un saut de ligne est mise entre guillemets.

## 0.8.0-alpha - 2026-12-18

### Ajouté

- `phil-dev lsp` vérifie aussi chaque paquet qui a un noyau de test fonctionnel, `tests/Functional/App/TestKernel.php`,
  chaque code bloquant comme pour une application. Le bundle est copié hors du dépôt, sous le répertoire temporaire du
  système, avec FrameworkBundle dans `require` et un `vendor/` dont l'autoloader charge le bundle depuis la copie, et un
  `.symfony-lsp.json` généré nomme le noyau dans l'environnement `test` sous le chemin du bundle (`LspBundleCopy`). Un
  noyau qui ne démarre pas est vérifié de nouveau avec `--source-only`, avec une note. `PHIL_DEV_PACKAGES` restreint les
  paquets vérifiés. Voir `doc/fr/quality-gates.md`.
- Une extension de Symfony AI Mate, par l'`extra.ai-mate` de `composer.json` : les outils `phil-dev-check-packages`
  et `phil-dev-check-docs` rendent le rapport JSON de leur commande, et `phil-dev-merge-lock` l'état du verrou de
  fusion (`MergeLock::inspect()`). `symfony/ai-mate` est suggéré, 1.0 bêta ou plus récente. Voir `doc/commands.md`.
- `--format=json` sur `check-packages`, `check-docs`, `check-config`, `check-catalogs`, `check-translations`,
  `lint-docs`, `audit`, `bc` et `merge-lot` : un document JSON sur la sortie standard, un objet par constat (paquet,
  fichier, ligne, règle, gravité, message) et un résumé, le code de sortie inchangé ; la sortie des commandes qu'elles
  exécutent va sur la sortie d'erreur. Le résumé de `merge-lot` donne les portes passées et échouées avec leur durée,
  le verrou et le commit de fusion. Le texte reste le défaut. Voir `doc/commands.md`.
- `phil-dev doctrine:audit`, et le script `doctrine:audit` qu'écrit `init`, exécutent le `doctrine:doctor:analyze` de
  `ahmed-bhs/doctrine-doctor` dans chaque application de test fonctionnel des paquets qui requièrent `doctrine/orm` ou
  `doctrine/doctrine-bundle`, Doctrine Doctor ajouté aux bundles qu'enregistre le noyau. Le premier passage sur un
  paquet écrit sa base de référence, `tests/doctrine-doctor-baseline.json`, avec les constats de tous ses noyaux ; les
  passages suivants échouent sur un constat qu'elle ne contient pas, à partir de la gravité `doctrine.fail_on` du
  `phil-dev.php` de la racine, `info` par défaut. `--generate-baseline` réécrit les bases de référence, `doctrine.skip`
  laisse un noyau de côté et `'gates' => ['doctrine' => false]` désactive le script. Les constats nomment leurs
  fichiers par rapport à la racine de l'espace de travail, pour qu'une base de référence corresponde dans chaque copie
  de travail. Voir `doc/quality-gates.md`.
- `phil-dev merge-lot --processes=<n>` exécute les tests des portes avec `n` processus de ParaTest au lieu d'un par
  cœur, par `PHIL_DEV_TEST_PROCESSES`, que lit désormais `phil-dev test` : une fusion pendant la journée laisse la
  machine à son utilisateur. Voir `doc/workflow.md`.
- Le workflow gitleaks d'un monodépôt, `.github/workflows/gitleaks.yml` avec son `.gitleaks.toml`, que
  `phil-dev split --security-files` copie à la racine quand ils manquent : gitleaks 8.30.1, épinglé par version et
  vérifié selon le SHA-256 de sa version, cherche des secrets dans les commits de chaque push sur `main` et de chaque
  demande de tirage, sans `tests/`. Voir `doc/workflow.md`.
- Des URL de test permanentes : `phil-dev services env --permanent` affiche les `PHIL_TEST_MYSQL_URL` et
  `PHIL_TEST_POSTGRESQL_URL` à garder dans un profil de shell, qui nomment `phil_test` elle-même. `services test` et
  `services record` donnent à une URL permanente la base de l'extraction, et `check-packages` donne à la copie de
  chaque paquet une base à elle, `phil_test_` avec le nom du paquet et une empreinte, créée avant ses tests : deux
  paquets ne suppriment jamais les tables l'un de l'autre. Les serveurs de `services` redémarrent avec Docker jusqu'à
  `services down`. Voir `doc/services.md`.

### Sécurité

- `phil-dev staged hygiene`, la première action du `captainhook.json` qu'écrit `init`, s'exécute à chaque commit et
  refuse ce que l'index ajoute d'un marqueur de conflit, partout, et hors de `tests/` d'un fichier de secrets d'après
  son nom (`.env.local`, `*.pem`, `*.key`, `*.p12`, `*.pfx`, clés SSH), d'un nouveau `.env` et d'une ligne qui contient
  une clé privée ou un jeton d'un des dix formats publiés. Un constat nomme le fichier, la ligne et la sorte de secret,
  jamais le secret. Voir `doc/commands.md`.
- `phil-dev new` refuse un dossier, `--dir` ou celui par défaut, qui est absolu, qui remonte par `..` ou qui sort de la
  racine par un lien symbolique, avant toute écriture : la leçon de la traversée de chemin que Copier 9.15.2 a corrigée.

- Les exigences de développement de ce dépôt envers `symfony/browser-kit`, `symfony/http-client`,
  `symfony/http-foundation`, `symfony/http-kernel` et `symfony/routing` partent de 8.2.2, et le verrou installe
  Symfony 8.2.2, qui corrige les avis que `composer audit` signale contre 8.2.0, comme CVE-2026-151737 du client HTTP.

### Corrigé

- Le compte des tests de MySQL peut créer les bases `phil_test_*`, accordé au démarrage du serveur et de nouveau par
  `services up` : un amorçage de tests qui donne à chaque processus de ParaTest sa propre base ne se rabat plus sur une
  base commune, où les tests d'intégration de plusieurs paquets supprimaient les tables les uns des autres.
- `check-docs` accepte `X-Hub-Signature-256` et `X-Hub-Signature`, les en-têtes des webhooks de GitHub, écrits comme
  GitHub les écrit, sans y voir un emploi d'un terme interdit `Hub`.

## 0.7.0-alpha - 2026-12-15

### Ajouté

- `phil-dev check-packages` fait échouer un membre d'un monodépôt quand une contrainte du `require` ou du `require-dev`
  de la racine refuse son alias de branche, comme `^0.8@dev` une fois l'alias à `0.9.x-dev` : le require-dev de la
  racine resté en arrière de `phil/ux-kit` à la sortie du 2026-12-11 était passé. Elle lit `^`, `~`, les jokers et les
  comparaisons (`BranchAlias`) et laisse à Composer une contrainte qu'elle ne sait pas lire.

### Corrigé

- La couche `Forbidden` que génère `phil-dev deptrac` est un collecteur `bool` : toute classe dans un espace de noms,
  sauf celles des expressions de `must_not`, les expressions des autres couches réunies en alternatives d'au plus
  8 000 caractères (`Exclusions::MAX_LENGTH`). L'expression unique d'anticipations négatives qu'elle était
  grandissait à chaque couche, et PCRE ne la compilait plus au-delà d'environ 38 000 caractères, un millier de
  couches : Deptrac s'arrêtait sur « Invalid regex pattern » dès qu'un paquet de plus entrait dans phil. Une
  expression qui porte sa propre alternative ne s'échappe plus non plus de l'ancre du début du nom de classe.

## 0.6.0-alpha - 2026-12-11

### Modifié

- `phil.sqlLiteral` accepte un cas de `SortDirection`, que prend `orderBy()` du constructeur de requêtes de l'ORM, et
  une chaîne assemblée, par concaténation, interpolation, `sprintf()` ou `implode()`, de parties acceptées et du SQL
  qu'écrit Doctrine : le `getSQL()` du constructeur de requêtes de DBAL et le `getDQL()` de celui de l'ORM, un
  identifiant que `quoteIdentifier()` ou `quoteSingleIdentifier()` de la connexion ou de la plateforme met entre
  guillemets, le `getTableName()` et le `getColumnName()` de `ClassMetadata`, et un `get…SQL()`, un `get…Expression()`
  ou `modifyLimitQuery()` d'`AbstractPlatform` qui reçoit des arguments acceptés. Une *class-string* ou un entier
  concaténé à une chaîne littérale n'a plus besoin d'un `@var literal-string`. Une table ou une colonne lue de la
  configuration passe toujours par un validateur qui rend une `literal-string`. Voir `doc/quality-gates.md`.
- `phil-dev fuzz` nomme chaque cible d'après son paquet, dans un paquet seul comme dans un monodépôt, pour qu'un dépôt
  scindé garde les noms de son monodépôt : la cible `merge-lock` de `phil/dev-tools` est `dev-tools:merge-lock`,
  travaillée sous `var/phil-dev/fuzz/dev-tools/merge-lock/`. Son propre nom la désigne encore quand un seul paquet la
  déclare.
- `phil-dev normalize` normalise tous les `composer.json` dans un seul processus PHP, avec la normalisation, le schéma
  et la mise en forme de composer-normalize, quand `vendor-bin/composer-normalize` exige aussi `composer/semver` : le
  plugin démarrait Composer pour chaque fichier, environ 0,65 s chacun, quelque trois minutes pour un monodépôt de 250
  membres. Sans `composer/semver`, Composer exécute le plugin une fois par fichier, comme avant. `phil-dev init` ajoute
  `composer/semver` à `vendor-bin/composer-normalize`.
- Le `composer.lock` de ce dépôt est validé, pour des builds reproductibles de l'outil ; les paquets n'en valident
  toujours aucun.
- `phil-dev staged phpstan` lit la configuration PHPStan de la racine par `var/phil-dev/phpstan-staged.neon`, avec
  `reportUnmatchedIgnoredErrors: false` : sur les seuls fichiers indexés, une exception que seule l'analyse du projet
  entier relève, comme une exception de la couverture de types, ne fait plus échouer le commit comme inutile.
  L'analyse complète la signale toujours.
- `phil-dev bc` compare chaque membre d'un monodépôt à la plus haute étiquette de son dépôt scindé, son
  `split.repository` ou le nouveau `bc.repository` de la racine, où `{package}` tient lieu du dossier du membre : un
  dépôt de travail sous `var/phil-dev/bc/` récupère l'étiquette et valide le membre à `HEAD` par-dessus.
  `--package` restreint les membres. Un monodépôt passait sans contrôle.
- `phil-dev services` donne à MySQL et à PostgreSQL une base propre à l'extraction, `phil_test_` suivi du nom et d'une
  empreinte de sa racine, au lieu de la base `phil_test` partagée : deux worktrees lancent leurs tests d'intégration
  côte à côte sans partager une table. `services up`, `services test` et `services record` la créent, sauf si l'URL du
  serveur est déjà définie.

### Corrigé

- `phil-dev bc` tourne dans un worktree : il lisait la racine du dépôt dans un dossier `.git`, qu'un worktree a sous
  forme de fichier, et demande maintenant `git rev-parse --show-toplevel`.
- `phil-dev check-packages` installe chaque copie avec `COMPOSER_ROOT_VERSION` à l'alias de branche du paquet : sans
  git, Composer prenait la copie pour la 1.0.0, et un paquet frère qu'exigent ses tests et qui l'exige en retour
  (`phil/commerce-catalog-bundle` et `phil/commerce-quick-order-bundle`) ne pouvait pas s'installer.

- `phil-dev fuzz` fait échouer une cible qui a planté. php-fuzzer rend 0 après ses plantages, après un germe qui plante,
  et une exécution arrêtée à la fin de son budget réussissait : la commande lance le fuzzer par
  `resources/fuzz/php-fuzzer.php`, qui rend 1 après un plantage qu'il affiche, et fait échouer une cible dont un fichier
  de plantage a été écrit pendant l'exécution.
- php-fuzzer 0.0.11 tourne sous PHP 8.5 : son mutateur passait à `pack()` un nombre à virgule flottante comme entier dès
  que sa somme dépassait `PHP_INT_MAX`, PHP 8.5 avertissait de la conversion, et le fuzzer mourait hors de la cible en
  classant sa dernière entrée comme un plantage de la cible (`almanac:rule-parser`). `phil-dev fuzz` charge une copie
  du mutateur qui sature l'entier, écrite sous `var/phil-dev/fuzz/php-fuzzer/`.

### Mise à niveau

- Ajouter `"composer/semver": "^3.4"` à `vendor-bin/composer-normalize/composer.json` pour le processus unique de
  `phil-dev normalize`.
- Les entrées trouvées par le fuzzer d'un paquet seul passent de `var/phil-dev/fuzz/<name>/corpus/` à
  `var/phil-dev/fuzz/<package>/<name>/corpus/` ; les germes validés ne bougent pas.
- Un `reportUnmatched => false` qu'un `phil-dev.php` fixait pour le seul hook de pré-commit peut partir :
  `phil-dev staged phpstan` ne signale plus les exceptions qui ne relèvent rien, et l'analyse complète doit les
  signaler.
- Un monodépôt dont les membres sont scindés par un autre outil définit `bc.repository` à sa racine pour
  `phil-dev bc`. Lancer `phil-dev services up` une fois dans chaque worktree, ou laisser `services test` créer sa base ;
  `services env` affiche les URL du worktree.

## 0.5.0-alpha - 2026-12-08

### Ajouté

- `phil.systemTime` dans `config/phpstan-disallowed.neon` : le code de production lit l'heure d'une horloge PSR-20,
  jamais du système — `time()`, `microtime()`, `new DateTimeImmutable()` et `new DateTime()` sans moment ou avec
  `now`, `date()` et `gmdate()` sans horodatage, `strtotime()` sans horodatage de base, `date_create()` et
  `date_create_immutable()` sans moment sont signalés hors des suites de tests, des bancs d'essai et des cibles de fuzz.
  Une durée se mesure avec `hrtime()`. Six témoins sous `tests/Witnesses/PhpStan` prouvent que les règles se
  déclenchent toujours. Un projet qui gardait sa propre copie de ces règles peut la retirer. Voir
  `doc/quality-gates.md`.
- Un bundle qui exige un autre bundle voit sa couche d'intégration quand il exige ou suggère l'un des paquets qu'intègre
  ce bundle — suggérés et non exigés : depuis son infrastructure, son intégration et sa classe de bundle quand il exige
  ce paquet, depuis son intégration et sa classe de bundle seulement quand il le suggère et a sa propre intégration.
  L'intégration `Infrastructure/Doctrine` d'un bundle qui suggère `doctrine/dbal` peut contenir un type de base
  qu'étendent les bundles qui emploient DBAL. Voir `doc/dependencies.md`.
- `SqlLiteralRule` (`phil.sqlLiteral`) : le SQL ou le DQL donné à Doctrine est une chaîne littérale, un entier, une
  *class-string*, null ou un objet d'expression — la requête de `Connection::prepare()`, `executeQuery()`,
  `executeCacheQuery()`, `executeStatement()`, `fetch*()` et `iterate*()`, la table et les clés des données et des
  critères de `insert()`, `update()` et `delete()`, le DQL et le SQL natif d'un gestionnaire d'entités, et les
  fragments des constructeurs de requêtes de DBAL et de l'ORM que les stubs `literalString` de phpstan-doctrine
  laissent de côté. La règle et `doctrine.literalString` attendent derrière un seul interrupteur, `phil.sqlLiteral`,
  éteint dans `config/phpstan.neon` : un projet l'allume une fois que chaque validateur de noms qu'il garde déclare
  `@return literal-string`, sans base de référence. Ce paquet l'allume. Son témoin est
  `tests/Witnesses/PhpStan/SqlLiteral.php`. Voir `doc/quality-gates.md`.
- `phil-dev taint` charge `resources/psalm/sql.phpstub`, les puits SQL que le plugin Doctrine de Psalm laisse de côté :
  chaque fragment donné aux constructeurs de requêtes de DBAL et de l'ORM, et le DQL et le SQL natif d'un gestionnaire
  d'entités ; un identifiant que la connexion ou sa plateforme met entre guillemets échappe à la propagation. Il charge
  aussi `resources/psalm/request-input.phpstub`, qui fait de la chaîne de requête, du corps de formulaire, des témoins
  et du corps brut d'une requête Symfony une source : le plugin Symfony de Psalm n'est jamais activé, puisque Psalm
  lit le `composer.json` voisin de la configuration générée. Un test d'intégration prouve qu'une valeur de la requête
  donnée à `orderBy()`, `where()`, `createQuery()`, `createNativeQuery()` ou `fetchOne()` est signalée comme
  `TaintedSql`, et qu'un tri choisi parmi des littéraux, un paramètre lié et un identifiant mis entre guillemets ne le
  sont pas. Voir `doc/security.md`.
- `phil-dev test --timezone=<name>`, répétable, et `--timezones`, qui ajoute les `timezones` de `config/matrix.json`,
  America/Toronto et Asia/Kathmandu : les tests s'exécutent une fois dans chacun, avec `date.timezone` réglé par
  ParaTest pour ses processus ou par PHPUnit pour lui-même ; toutes les passes s'exécutent, et la commande échoue en
  nommant les fuseaux en cause. `Matrix::timezones()` les lit, chacun vérifié contre les fuseaux que PHP connaît. Le
  script Composer `test:timezones`, qu'écrit `phil-dev init`, exécute ainsi toutes les suites, une fois par nuit. Voir
  `doc/commands.md` et `doc/version-matrix.md`.

### Modifié

- `phil.processState` interdit aussi `header_remove()` et `setrawcookie()`, à côté de `header()` et `setcookie()` :
  elles écrivent elles aussi autour de la `Response`. Chacune a son témoin sous `tests/Witnesses/PhpStan`. Voir
  `doc/fr/quality-gates.md`.
- `composer gates` exécute `catalogs`, `phil-dev check-catalogs`, après `js` : `Initializer::GATES` le contient, et
  `phil-dev init --force` l'écrit dans les `gates` d'un projet ; un projet qui garde ses propres `gates` y ajoute
  `@catalogs`.
- `phil-dev infection` exécute Infection avec `XDEBUG_MODE=coverage` : sans elle, Xdebug 3 ne collectait aucune
  couverture et Infection s'arrêtait avant le premier mutant. PCOV ignore la variable. Voir `doc/commands.md`.
- Toute couche de Deptrac qui voit `Forbidden` — une application, une infrastructure, une intégration, une classe de
  bundle — voit aussi chaque couche `Allowed…` : le `allow` d'un paquet retirait son espace de noms de `Forbidden` pour
  tous les paquets, et l'infrastructure des autres, qui l'y voyait, était signalée à chaque usage (2 832 violations de
  Doctrine DBAL dans le monodépôt public). Les cinq `allow` de DBAL et celui de `Psr\Log` peuvent alors partir.
- `phil-dev taint` affiche ce que Psalm a écrit quand il ne rend pas de rapport JSON — une erreur, ou le rapport d'un
  autre `--output-format` donné après `--` — avant d'échouer : le message renvoyait le lecteur à une nouvelle
  exécution.

- `phil-dev staged phpstan` lance PHPStan avec `--memory-limit=1G`, ses processus parallèles aussi : sous les 128 Mo
  que fixe souvent un `php.ini`, un processus plantait et le hook de pré-commit échouait. Le script Composer `phpstan`
  qu'écrit `phil-dev init` passe la même limite à l'analyse complète.
- `phil-dev check-docs` laisse un CHANGELOG qui date une version, comme `## [8.2.0] - 2026-11-29` ou
  `## 0.4.0-alpha - 2026-12-02`, employer chaque section sans `docs.public` : un gabarit publié, WebSymfony ou
  WebSkeleton en 8.2.0, range ses changements sous « Changed » et « Security ».
- L'alias de branche de `dev-main` est `0.5.x-dev` : il disait `0.2.x-dev`, qu'une contrainte `^0.4` refuse.
- `vendor-bin/psalm`, et celui qu'écrit `phil-dev init`, exigent `vimeo/psalm` `^7.29` : le modèle `request_host`
  retire les en-têtes d'une réponse par `@psalm-taint-source none`, que les versions précédentes ne lisent pas.
- `phpunit/phpunit` est tenu en 13.4 dans `require-dev` : PHPUnit 13.5 casse ParaTest 7.30.0
  (`ReorderPipeline::fromConfiguration()` prend quatre arguments), et `composer test` échouait. La borne part quand
  ParaTest suit.
- Dans un monodépôt, `phil-dev fuzz` nomme chaque cible d'après son paquet, sans l'éditeur :
  `text-diff:three-way-merge`, travaillée sous `var/phil-dev/fuzz/text-diff/three-way-merge/` ; son corpus reste dans
  son paquet sous le nom propre de la cible. Deux membres peuvent déclarer chacun une cible `merge`, là où la dernière
  remplaçait l'autre. Un argument nomme une cible en entier, ou par son propre nom quand un seul paquet la déclare. Voir
  `doc/fr/security.md`.
- `phil-dev infection` ne laisse plus Infection afficher les mutants : `--show-mutations=0`, et après un échec le
  journal texte `var/infection/infection.log` est affiché tel quel. Voir `doc/fr/commands.md`.
- `PHIL_DEV_ROOT` doit nommer un dossier, `COMPOSER_BINARY` un fichier, et la référence de base d'`infection --changed`
  ne doit pas commencer par un tiret ; chaque vérification porte le `@psalm-taint-escape` de ce qu'elle rend sûr, et
  `composer taint` ne trouve plus aucun chemin contaminé dans ce paquet, contre 89. Voir `doc/fr/security.md`.

### Corrigé

- Une couche `Suggested…` de Deptrac laisse de côté ce que couvrent la valeur par défaut et chaque `allow`, et une
  couche `Allowed…` ce que couvre la valeur par défaut, pour qu'une classe ne soit que dans une seule couche générée :
  un bundle qui suggère `doctrine/orm` créait une couche `SuggestedDoctrineORM` qui contenait aussi les attributs
  `Doctrine\ORM\Mapping` qu'une racine permet par défaut, et le domaine de chaque autre bundle, qui ne voit pas cette
  couche, était signalé pour les attributs de ses entités. Un `allow` que la valeur par défaut couvre déjà, comme
  `^Psr\\Log\\.*`, ne crée plus de couche. Deux tests de régression construisent ces espaces de travail, dont un avec
  le manifeste qu'avait trust-levels-bundle — intégrations nommées, règles propres, et un sous-espace de
  `Doctrine\ORM` qu'un autre bundle permet : le bundle peut garder sa couche `Integration`. Voir
  `doc/dependencies.md`.
- `phil-dev fuzz` n'écrit jamais le corpus validé d'une cible : php-fuzzer effaçait une entrée dès qu'il en trouvait
  une plus courte aux mêmes caractéristiques, un germe nommé parmi elles. Le fuzzer travaille sur une copie,
  `var/phil-dev/fuzz/<name>/corpus/`, rafraîchie depuis les germes avant chaque exécution, où les entrées qu'il trouve
  servent aux exécutions suivantes. Un test d'intégration lance le vrai php-fuzzer sur une cible qui réduit chaque
  germe, et vérifie que les germes nommés du corpus sont tous encore là, inchangés, alors que la copie en a perdu un.
  Les projets qui ont vu des germes effacés tournaient en 0.4.0-alpha, qui n'avait pas de copie. Voir
  `doc/security.md`.
- La souillure `request_host` de `phil-dev taint` ne vient plus des en-têtes d'une réponse :
  `resources/psalm/request-host.phpstub` mettait sa source sur `HeaderBag::get()`, dont hérite `ResponseHeaderBag`, et
  un en-tête `Host` qu'une application relisait dans sa propre réponse — ou tout en-tête lu par un nom variable —
  devenait un hôte choisi par le client. `ResponseHeaderBag::get()` s'en retire par `@psalm-taint-source none` ; un
  appel par `HeaderBag`, le type de `Request::$headers`, reste une source. Le jeu d'essai de la souillure prouve les
  deux. Voir `doc/security.md`.
- `phil-dev staged phpstan` laisse de côté les fichiers de configuration à la racine de chaque paquet —
  `phil-dev.php`, `rector.php`, `arkitect.php`, `.php-cs-fixer.dist.php`, `composer-dependency-analyser.php` —, comme
  l'analyse complète : ils chargent les classes propres aux outils, et un `phil-dev.php` indexé qui écarte une règle
  de Rector par sa classe faisait échouer le hook de pré-commit sur `class.notFound`. S'il n'a que de tels fichiers, il
  passe sans lancer PHPStan. Voir `doc/commands.md`.
- `phil-dev bench` suit `PHIL_DEV_PACKAGES` dans un monodépôt : PHPBench lit les répertoires `tests/` des membres
  qu'elle nomme au lieu du `runner.path` de `phpbench.json`, et une exécution dont les membres n'en ont aucun ne
  mesure rien. Voir `doc/benchmarks.md`.
- Une commande dont `phil-dev` lit la sortie s'exécute à la verbosité normale : sous `-q`, Symfony Console exporte
  `SHELL_VERBOSITY=-1`, PHPStan n'écrivait alors aucun rapport JSON, et `phil-dev witnesses -q`, donc
  `composer -q phpstan`, échouait.
- `phil-dev infection` s'arrêtait sur `Incorrectly nested style tag found` en affichant un mutant échappé dont la ligne
  contenait un caractère de plus d'un octet et une balise comme `<error>` : la coloration d'Infection plaçait ses
  balises en octets là où elle comptait des caractères.
- `phil-dev infection` sur un paquet sans dossier source, comme un paquet de données, écrivait `"source": []`, que
  refuse le schéma d'Infection : il n'a plus rien à muter et passe, et la configuration générée contient toujours
  `source` comme un objet.
- Deux membres d'un monodépôt qui déclaraient une cible de fuzz du même nom : la dernière remplaçait l'autre sans un
  mot. Deux membres dont les noms se confondent sans leur éditeur, et qui déclarent la même cible, font maintenant
  échouer l'exécution.
- `composer -q test` sortait en code 2 sans rien à l'écran : ParaTest lisait le `SHELL_VERBOSITY=-1` qu'exporte
  `phil-dev -q`. Les tests s'exécutent à la verbosité normale, et `-q` passe `--no-progress`.
- `phil-dev normalize` exécute Composer avec `--no-interaction` : il n'attend jamais une entrée standard restée ouverte.
- Quatre lignes de plus de 120 caractères dans `doc/commands.md`, `doc/quality-gates.md` et leurs miroirs faisaient
  échouer `docs:lint`.

## 0.4.0-alpha - 2026-12-02

### Ajouté

- `phil-dev check-catalogs` vérifie les catalogues de traduction sous `translations/` de chaque paquet — PHP, YAML et
  JSON, lus par les chargeurs de Symfony — comme un traducteur les emploie : chaque message ICU se compile avec le
  `MessageFormatter` d'intl (`catalog-icu`) ; chaque argument pluriel a les catégories dont sa locale a besoin pour les
  nombres entiers, demandées à ICU, `=0` et `=1` n'en tenant jamais lieu (`catalog-plural`) ; un pluriel ou un `select`
  ICU se trouve dans un domaine `+intl-icu` (`catalog-icu-outside`) ; un message à barre se formate avec `%count%` à 0,
  1, 2, 1,5 et 1000000 (`catalog-choice`) ; les catalogues anglais et français d'un domaine ont les mêmes clés, une
  phrase anglaise employée comme clé mise à part (`catalog-keys`) ; un catalogue qui ne se charge pas est
  `catalog-unreadable`. Chaque constat fait échouer. Le script Composer `catalogs` l'exécute, et `phil-dev init`
  l'écrit. `Translation\CatalogReader`, `Translation\CatalogChecker`, `Translation\PluralCategories` et
  `Translation\IcuArguments`, le lecteur des arguments ICU, avec sa cible de fuzzing `icu-arguments`. Voir
  `doc/quality-gates.md`.
- `lint-apps` exécute `lint:translations` sur chaque application de test fonctionnel dotée d'un traducteur, dans les
  locales qu'elle active, sinon en `en` et en `fr` : un message que le traducteur ne peut pas traduire fait échouer la
  porte. Voir `doc/quality-gates.md`.
- `phil-dev quiet`, ou `composer deps:quiet`, signale les paquets de `composer.lock` dont la version verrouillée est
  sortie il y a plus de 24 mois (`--months`, `--today`), selon l'heure de sortie que consigne le verrou ; les
  interfaces PSR, les polyfills, les paquets de l'espace de travail et ceux sans heure de sortie sont laissés de côté.
  Un paquet gardé exprès est nommé sous le `quiet.ignore` d'un manifeste avec sa raison, exigée ; une exception qui ne
  nomme aucun paquet silencieux est signalée. Un rapport, pas une porte : il échoue tant qu'un paquet silencieux n'a pas
  d'exception, et `composer gates` ne l'exécute pas. `phil-dev init` écrit le script `deps:quiet`. Voir
  `doc/commands.md` et `doc/configuration.md`.
- `phil-dev test --random[=SEED]` exécute les tests dans un ordre aléatoire avec PHPUnit, dans un seul processus, et
  affiche d'abord la graine ; `--random=<seed>` rejoue cet ordre, et l'ordre par défaut ne change pas. `phil-dev init`
  écrit le script `test:random`, la suite Unit dans un ordre aléatoire, pour une exécution de nuit. Voir
  `doc/commands.md`.
- `Testing\FreePort` donne à un test qui démarre un serveur à lui — le serveur web d'une suite navigateur,
  chromedriver — un port sur lequel aucun processus n'écoute : `fromEnvironment()` lit `PHIL_DEV_BROWSER_PORT` ou
  `PHIL_DEV_DRIVER_PORT`, sinon demande au système, et `several()` rend des ports tous différents. `check-packages`
  fixe les deux variables pour les tests de chaque paquet à des ports qu'il a trouvés libres. Voir `doc/testing.md`.

### Modifié

- `phil.processState` interdit, outre `setlocale()`, `putenv()` et `date_default_timezone_set()` : `exit` et `die`,
  puisqu'un `exit` arrête le *worker*, pas la requête ; `header()`, `setcookie()`, `http_response_code()` et
  `session_start()`, qui écrivent autour de la `Response` ; `ini_set()` ; `register_shutdown_function()`, qui
  s'exécute quand le *worker* s'arrête ; et les superglobales `$_GET`, `$_POST`, `$_COOKIE`, `$_FILES`, `$_REQUEST`,
  `$_SESSION`, `$_SERVER` et `$_ENV`. Les suites de tests les permettent, tout comme `tests/Browser`, `tests/Worker` et
  `tests/Conformance`, dont les contrôleurs frontaux servent les tests. Un script sous `bin/` peut sortir et lire
  `$_SERVER` et `$_ENV`, et une commande de la console, sous-classe de `Command` ou classe dotée de `#[AsCommand]`, peut
  les lire aussi. Chaque règle a son témoin sous `tests/Witnesses/PhpStan`. Voir `doc/quality-gates.md`.
- `phil/dev-tools` exige `ext-intl`, `symfony/translation` et `symfony/yaml`, pour `check-catalogs`.
- `PHIL_DEV_PACKAGES` restreint aussi les tests : `phil-dev test` laisse de côté les suites et la source des membres
  qu'il ne nomme pas, Unit comprise, comme le fait Infection. Un membre se nomme aussi par son nom Composer avec un
  tiret à la place de la barre oblique (`tilttek-quests` pour `tilttek/quests`), et la racine par son nom Composer
  d'une manière ou de l'autre.
- `merge-lot` retire `vendor/`, le `vendor/` de chaque outil de `vendor-bin/` et chaque `.DS_Store` du *worktree*
  avant `git worktree remove`, qui refusait un *worktree* où le Finder avait laissé un `.DS_Store`.
  `Files::removeDirectory()` retire un lien symbolique sans le suivre.

### Corrigé

- `infection --changed`, et `test` restreint par `PHIL_DEV_PACKAGES`, n'exécutent plus les tests qu'un motif de la
  configuration PHPUnit de la racine trouve hors de tout membre, comme `data/*/tests/Unit`, à moins que la racine soit
  analysée : leur avertissement de couverture arrêtait l'exécution sous `failOnWarning`.
- `unused` laisse `php` de côté pour une racine dont l'`autoload` ne déclare aucun code, comme un monodépôt qui ne fait
  que développer ses membres, où composer-unused le signalait comme un paquet qu'aucun fichier n'utilise ; ailleurs
  `php` est utilisé, et une exclusion qui ne trouve rien ferait échouer.

## 0.3.1-alpha - 2026-12-01

### Modifié

- `check-docs` ne demande `src/` qu'à un paquet dont l'`autoload` déclare du code — un espace de noms PSR-4 ou PSR-0,
  une `classmap` ou un fichier : un paquet de données, dont l'`autoload` n'en déclare aucun, s'en passe ; `doc/` et
  `tests/` restent exigés de chaque paquet. `DocsChecker::REQUIRED_DIRECTORIES` contient `doc` et `tests`,
  `DocsChecker::CODE_DIRECTORY` contient `src`, et `Package::$autoloads` dit si l'`autoload` déclare du code. Voir
  `doc/skeleton.md`.

## 0.3.0-alpha - 2026-11-29

### Ajouté

- `deptrac.integrations` accepte, outre `true` et `false`, la liste des dossiers que regroupe la couche
  `<Name>Integration` d'un bundle, relatifs à son espace de noms
  (`['Infrastructure/Doctrine', 'Infrastructure/HttpKernel']`) : chacun est retiré de la couche où il se trouve par une
  assertion négative avant, et les règles de l'intégration s'y appliquent. Un dossier est fait de noms d'espaces de noms
  PHP séparés par des barres obliques ; tout le reste est une `InvalidManifest`. `Integrations::directories()`. Voir
  `doc/dependencies.md`.
- `phil-dev new` écrit les jumeaux français `CHANGELOG.fr.md`, `CODE_OF_CONDUCT.fr.md`, `CONTRIBUTING.fr.md` et
  `SECURITY.fr.md` à côté des documents anglais, chacun estampillé de sa source anglaise ; les documents anglais et
  français se lient l'un à l'autre. Voir `doc/skeleton.md`.
- La documentation française de ce paquet : `doc/fr/`, le miroir de chaque page de `doc/`, et les jumeaux
  `CHANGELOG.fr.md`, `CONTRIBUTING.fr.md`, `SECURITY.fr.md` et `CODE_OF_CONDUCT.fr.md`, chacun estampillé de sa source
  anglaise ; `README.fr.md` indexe `doc/fr/`. Son `phil-dev.php` rend bloquantes les vérifications des traductions,
  les jumeaux à la racine compris.

### Modifié

- `lint-docs` laisse de côté `CODE_OF_CONDUCT.fr.md` comme il laisse de côté `CODE_OF_CONDUCT.md` :
  `DocsLintConfig::UNLINTED`.
- `doc/fr-glossary.md` garde « hooks » en anglais, avec les mots qui ne se traduisent pas.

## 0.2.2-alpha - 2026-11-27

### Ajouté

- `check-packages` avertit d'un mapping Doctrine qu'un paquet livre dans un fichier (`*.orm.xml`, `*.orm.yml`,
  `*.orm.yaml`, `*.dcm.xml`) : les entités et les classes intégrables sont mappées par des attributs PHP.
  `--strict-mapping` fait de chaque fichier un échec. `Conventions\DoctrineMapping` les trouve. Voir `doc/commands.md`.
- Les jumeaux français à la racine : `check-translations` compare chaque autre document à la racine d'un paquet
  (`CHANGELOG.md`, `CONTRIBUTING.md`, `CODE_OF_CONDUCT.md`, `SECURITY.md`… ; `AGENTS.md` et `LICENSE.md` laissés de
  côté) au `<name>.fr.md` à côté de lui, comme il compare un miroir, ainsi que les documents à la racine d'un
  monodépôt, `README.md` compris, quand aucun membre n'est désigné. Un jumeau encore à écrire est
  `translation-twin-missing`, résumé sur une ligne par paquet, et n'échoue qu'avec `--require-twins` ou là où
  `docs.twins` vaut `blocking`. `stamp-translations` estampille les jumeaux des paquets qu'il nomme, et ceux à la
  racine d'un monodépôt désigné par `.` ou par son nom Composer. `Mirrors::isTwin()`, `hasTwin()`, `twinSources()` et
  `twins()`, `TranslationChecker::checkTwins()` et `twinsBlock()`. Voir `doc/quality-gates.md`.

### Modifié

- La dernière ligne de `check-translations` compte les jumeaux manquants : `0 blocking, 1 late, 2 missing, 0 advisory.`
- `Mirrors::french()` contient les jumeaux, si bien que `lint-docs` les lit avec le dictionnaire français, et
  `Mirrors::mirrorOf()` et `sourceOf()` nomment le jumeau de n'importe quel document à la racine.

## 0.2.1-alpha - 2026-11-26

### Ajouté

- `resources/castor/tasks.php`, les tâches Castor communes d'une application, importées par son `castor.php` depuis
  `vendor/phil/dev-tools/` : les tests par suite (`test:all`, `test:suite`, `test:unit`, `test:integration`,
  `test:functional`, `test:api`, `test:e2e`, `test:next`), `test:coverage` avec son seuil de lignes couvertes,
  `test:infection`, `security:taint`, les linters et l'analyse statique (`lint:*`, `lint:analyse`), les correcteurs
  (`fix:*`), `ci:all`, `helpers:hooks` et `helpers:versions`. La constante `PHIL_CASTOR` fixe les suites, le seuil, les
  chemins YAML, les gabarits, le conteneur de développement et les propres fonctions de l'application que chaque tâche
  d'ensemble appelle après ses étapes ; `Castor\Settings` la lit, `Castor\Commands` construit les commandes et lit le
  résumé de la couverture, et `Exception\InvalidCastorSettings` refuse une clé inconnue ou une mauvaise valeur. Voir
  `doc/castor.md`.
- `Testing\RouteSmokeTesting`, un trait pour le `WebTestCase` du noyau de test d'un bundle ou d'une application :
  chaque route GET sans paramètre, ou dont un jeu de `smokeRouteParameters()` fournit les paramètres, répond sous 500 ;
  les routes nommées `_…` sont laissées de côté par défaut (`smokeRouteExclusions()`), et un noyau sans rien à
  demander est une erreur. `Testing\SmokeRoutes` fait la liste des requêtes à partir d'une collection de routes.
  `symfony/framework-bundle`, `symfony/browser-kit` et `symfony/routing` sont suggérés.
- Les intégrations facultatives d'un bundle dans `phil-dev deptrac` : un bundle doté d'un dossier `Integration`, ou
  dont le manifeste fixe `deptrac.integrations`, reçoit une couche `<Name>Integration` (`LayerKind::Integration`). Les
  paquets de son `suggest` qu'il n'exige pas sont visibles par cette couche et par sa classe de bundle seulement — un
  paquet connu par ses propres couches, un paquet installé par une couche `Suggested…` par espace de noms PSR-4 lu dans
  `vendor/<name>/composer.json`, retiré de `Forbidden` et vu par chaque autre couche qui voit `Forbidden` ; son
  domaine, son application et son infrastructure ne voient ni l'un ni l'autre, `require-dev` compris, et aucun autre
  paquet ne voit l'intégration. Un espace de noms que la valeur par défaut ou un `allow` couvre y reste.
  `Config\Integrations` décide des deux ; `Package::$suggests` contient les noms de `suggest`,
  `Layer::seenByOthers()` dit si un autre paquet peut voir une couche. Voir `doc/dependencies.md`.
- `phil-dev hooks [--check]` : installe les hooks de `captainhook.json` avec `--git-directory` fixé au dossier git que
  partagent le clone et ses *worktrees*, après avoir vérifié que la copie de travail a CaptainHook (`config.run.path`)
  et l'outil sous `vendor-bin/` de chaque action `staged <tool>`, en nommant le `composer bin <tool> install` de chacun
  qui manque ; `--check` s'arrête après la vérification. `doc/workflow.md` décrit les hooks d'un *worktree* et le
  `captainhook.json` d'un monodépôt, qu'un test garde égal à celui qui est généré.

### Modifié

- Le script `hooks` qu'écrit `init` lance `phil-dev hooks`, et la tâche Castor `helpers:hooks` passe à CaptainHook le
  dossier git partagé : lancé depuis un *worktree*, CaptainHook n'écrit plus les hooks à côté d'un fichier `.git`.
- `Layer::seenByApplications()` est faux pour une intégration. `StagedCommand::TOOLS` est public, pour
  `phil-dev hooks`.

### Corrigé

- `Castor\Commands::coveredLines()` lit le résumé de la couverture que PHPUnit colore quand il écrit dans un terminal :
  les codes de couleur sont retirés avant que la ligne soit lue, si bien que `test:coverage` ne signale plus une
  exécution en couleur comme dépourvue de résumé.

## 0.2.0-alpha - 2026-11-25

Ses nouvelles règles font échouer les paquets qui les enfreignent.

### Ajouté

- `phil.parseUrl` dans `config/phpstan-disallowed.neon` : `parse_url()` et la constante `FILTER_VALIDATE_URL` sont
  refusés, avec un message qui renvoie à `phil/url` et à son analyse des adresses selon WHATWG ; permis dans les suites
  de tests. Ses témoins sont `tests/Witnesses/PhpStan/ParseUrl.php` et `FilterValidateUrl.php`.
- `phil.processState` dans `config/phpstan-disallowed.neon` : `setlocale()`, `putenv()` et
  `date_default_timezone_set()` sont refusés, puisque ce qu'ils fixent survit à la requête dans un *worker* ; permis
  dans les suites de tests. Ses témoins sont `SetLocale.php`, `PutEnv.php` et `DefaultTimezone.php`.
- `DoctrineMappingTypeRule`, chargée par `config/phpstan.neon` : un mapping Doctrine avec un type de date mutable
  (`Types::DATE_MUTABLE`, `DATETIME_MUTABLE`, `DATETIMETZ_MUTABLE`, `TIME_MUTABLE` ou leurs noms) ou une propriété
  `\DateTime` mappée est signalé comme `phil.doctrineMutableDate`, une colonne `decimal` comme `phil.doctrineDecimal`.
- `HmacSecretKeyRule`, chargée par `config/phpstan.neon` : le secret de l'application employé tel quel comme clé de
  `hash_hmac()`, `hash_hmac_file()`, `hash_init()`, `sodium_crypto_auth()`, `sodium_crypto_auth_verify()` ou
  `sodium_crypto_generichash()` — le littéral `%kernel.secret%`, `getParameter('kernel.secret')`, ou une variable, une
  propriété ou une clé de tableau nommée `secret`, `kernelSecret`, `appSecret` ou `applicationSecret` — est signalé
  comme `phil.hmacSecretKey` : chaque usage dérive sa propre clé avec `hash_hkdf()`.
- `ChainedAssignmentRule`, chargée par `config/phpstan.neon` : une affectation en chaîne d'un `new`, ou une qui écrit
  une propriété dotée d'un hook `set`, est signalée comme `phil.chainedAssignment`, une fois par chaîne.
- `InheritedPropertyRedeclarationRule`, chargée par `config/phpstan.neon` : une propriété, déclarée ou promue, qu'un
  parent déclare `private` ou `static` est signalée comme `phil.propertyRedeclaration`.
- `ArrayMergeInLoopRule`, chargée par `config/phpstan.neon` : `array_merge()` ou `array_merge_recursive()` d'un tableau
  dans lui-même dans un `for`, un `foreach`, un `while` ou un `do`, hors des fermetures et des fonctions qu'il contient,
  est signalé comme `phil.arrayMergeInLoop`.
- Chaque nouvelle règle a son témoin sous `tests/Witnesses/PhpStan` et ses jeux de données d'essai acceptés et refusés
  sous `tests/Fixtures/phpstan`. Un témoin dont le docblock annonce `none` doit passer : `phil-dev witnesses` échoue
  quand PHPStan y signale quoi que ce soit ; `Accepted.php` est celui de ce paquet.
- `phil-dev check-config [packages…] [--strict]`, et le script `conventions` de `init` : il avertit quand la clé racine
  d'un bundle n'est pas `<vendor>_<name>`, quand une option n'a ni valeur par défaut ni caractère obligatoire, quand une
  option n'est pas nommée dans `doc/*.md` ou `README.md`, et quand la dernière recette sous
  `recipe/<version>/config/packages/` fixe une option à sa valeur par défaut. L'arbre est lu dans la source sans la
  charger. Les avertissements ne font rien échouer ; `--strict` échoue. `check-packages` les affiche avec ses autres
  avertissements.
- `Phil\DevTools\Fuzz\RegexGenerator` : des chaînes qu'une expression régulière accepte, tirées avec un germe fixe
  (classes de caractères, classes POSIX, quelques propriétés Unicode, échappements, groupes, alternatives,
  quantificateurs, ancres), chacune vérifiée contre l'expression ; les assertions avant et arrière, les références
  arrière, les groupes atomiques, les quantificateurs possessifs, les limites de mot, les options en ligne et le
  modificateur `x` sont refusés avec `UnsupportedPattern`. Il prend des cas rejetés écrits à la main et lance
  `RejectedCaseAccepted` quand aucun n'est donné ou qu'un est accepté. C'est une cible de fuzzing de ce paquet,
  `regex-generator`.
- `phil-dev taint` charge le module d'extension Doctrine de Psalm quand l'espace de travail installe `doctrine/dbal`,
  `doctrine/orm`, `doctrine/persistence` ou `doctrine/collections`, et fixe `markAllNonInternalCodeAsApi` et
  `loadLibraryPlugins`. Un test d'intégration prouve qu'une requête concaténée dans une requête SQL est signalée comme
  `TaintedSql`, et qu'une valeur stockée affichée de nouveau sans échappement l'est comme `TaintedHtml`.
- `phil-dev merge-lot <branch> [--main=NAME] [--lot=NAME]` : toute la fusion de la branche d'un lot dans main, depuis la
  copie de travail de main, qui s'arrête à la première étape qui échoue avec un code de sortie qui lui est propre (2
  rien à fusionner, 3 verrouillé, 4 fichiers suivis modifiés, 5 rebase, 6 `composer install`, 7 porte, 8 fusion, 9
  commit de fusion, 10 nettoyage). Elle prend le verrou `.git/fusion-lot.lock`, qui contient le PID, l'heure de début,
  le lot et la branche, et le reprend avec un message quand `ps` trouve son processus disparu ou quand il n'a pas bougé
  depuis 30 minutes ; vérifie qu'aucun fichier suivi n'est modifié dans la copie de travail de main ni dans le
  *worktree* ; rebase la branche sur main dans son *worktree*, puis y lance `composer install` quand un `composer.lock`
  a changé ; exécute chaque script du script `gates` du *worktree* sauf Infection, le PHPStan complet parmi eux ;
  fusionne avec `git merge --no-ff` et le message « Fusion du lot `<lot>` », une puce par commit ; vérifie les parents
  et le sujet du commit de fusion ; lance `composer install` dans la copie de travail de main quand la fusion a changé
  un `composer.lock` ; et seulement alors retire le *worktree* et supprime la branche avec `git branch -d`. Un rebase ou
  une fusion qui échoue est annulé, rien n'est retiré, et le verrou est libéré. Une fusion du même lot dont le verrou
  est repris est relancée, son `git merge` inachevé annulé ; une branche déjà fusionnée par son commit de fusion n'a que
  son *worktree* et sa branche retirés. Les classes sont `Merge\MergeLock`, `LockHolder`, `LockTakeover`,
  `MergeMessage`, `Worktrees` et `MergeFailure`, et l'exception `MergeLockHeld`. Le verrou et les *worktrees* que liste
  git sont soumis au fuzzing par la cible `merge-lock`.

### Modifié

- Infection est exigé en `^0.35` par `vendor-bin/infection/composer.json` et par celui qu'écrit `phil-dev init`, au
  lieu de `^0.34`. Le `var/phil-dev/infection.json` généré est inchangé et valide selon le schéma 0.35, et
  `--threads=max` démarre un processus par cœur moins un. Un argument donné après `--` qui n'est pas un chemin lisible,
  comme `Differ::diff`, parvient à Infection comme sélecteur de symbole source.
- `vendor-bin/psalm` et celui qu'écrit `init` exigent `vimeo/psalm` `^7.15`, qui suit le SQL de ce qu'une requête
  stocke à ce qu'une autre relit.
- `vendor-bin/rector` et celui qu'écrit `init` exigent `rector/rector` `^2.9.2` ; `config/rector.php` appelle
  `reportUnusedSkips()`, qui liste, à la fin d'une exécution, les exclusions qui n'ont rien trouvé, sans la faire
  échouer.
- Le `phpunit.dist.xml` qu'écrit `init`, et celui de ce paquet, fixent `failOnRisky="true"` : un test risqué fait
  échouer l'exécution.
- `ext-ctype` est exigé : le générateur d'expressions régulières lit les classes de caractères avec `ctype_alnum()`,
  `ctype_alpha()` et `ctype_xdigit()`.

### Corrigé

- `infection --changed` passe les fichiers changés après `--`. Placé juste après `--ignore-msi-with-no-mutations`,
  dont la valeur est facultative, le premier fichier était pris pour la valeur de l'option : avec un seul fichier
  changé, Infection mutait chaque dossier source des paquets analysés, et avec plusieurs, le premier fichier était
  laissé de côté.
- Le `var/phil-dev/biome.json` généré active les règles recommandées avec `linter.rules.preset: "recommended"`, la
  forme de Biome 2.6 : `phil-dev js` n'affiche plus que `linter.rules.recommended` est obsolète.
- `config/rector.php` ne passe plus `instanceOf` ni `earlyReturn` à `withPreparedSets()` : leurs règles appartiennent
  aux ensembles `codeQuality` et `codingStyle` qu'il active déjà, et Rector n'avertit plus à la fin de chaque
  exécution.
- `config/rector.php` n'exclut plus `InitializeCollectionInConstructorRector` ni
  `AttributeKeyToClassConstFetchRector` dans les couches `Domain` : aucun ensemble de Rector 2.9 ne les enregistre, et
  `reportUnusedSkips()` ne les liste plus comme inutilisées.

## 0.1.8-alpha - 2026-11-24

### Ajouté

- `PsrLogContextRule`, chargée par le `config/phpstan.neon` commun : un appel à un journaliseur PSR-3 dont le message
  est construit par interpolation, par concaténation, par `sprintf()` ou par `vsprintf()` est signalé comme
  `phil.psrLogMessage`, à moins que PHPStan sache que le message est un littéral ; un objet autre qu'un `Throwable`
  dans son contexte, jusqu'à quatre niveaux de tableaux imbriqués, comme `phil.psrLogContext`. Ses témoins sont
  `tests/Witnesses/PhpStan/LogMessage.php` et `LogContext.php`.
- `check-packages` s'attend à ce que les polyfills de la version de PHP en cours et des précédentes, comme
  `symfony/polyfill-php86` sur PHP 8.6, qui n'y remplacent rien, soient inutilisés : une configuration écrite dans la
  copie charge celle du paquet et ignore leur erreur de dépendance inutilisée, si bien qu'un paquet qui en exige un
  pour PHP 8.5 passe l'analyse sur PHP 8.6.
- `phil-dev php` monte, depuis un *worktree* git, le dépôt du *worktree* : le dossier que nomme son `commondir`, en
  lecture seule par `--mount`, au chemin que nomme le fichier `.git` — ou là où un chemin relatif mène depuis `/app` —,
  avec `/app` déclaré sûr pour git par `GIT_CONFIG_COUNT`, `GIT_CONFIG_KEY_0=safe.directory` et
  `GIT_CONFIG_VALUE_0=/app` dans l'environnement du conteneur. `infection --changed` liste les fichiers changés dans le
  conteneur depuis un *worktree* comme depuis la copie de travail principale. Un fichier `.git` illisible, ou qui nomme
  autre chose qu'un dossier sous le `worktrees/` d'un dépôt, est signalé sur la sortie d'erreur et ne monte rien ; une
  copie de travail ordinaire ne monte rien de plus.

### Modifié

- L'image de `phil-dev php` construit liblouis 3.39.0 depuis son étiquette publiée, vérifiée contre le commit que le
  Dockerfile épingle, dans une étape qui lui est propre, au lieu d'installer l'ancien paquet Debian : `lou_translate`
  et les tables sont sous `/usr/local`, et la construction échoue quand `lou_translate --version` donne une version
  plus ancienne que 3.39.0 ou que les tables manquent.

### Retiré

- `CheckRequiredInterfaceInContractNamespaceRule` de `symplify/phpstan-rules` n'est plus chargée par
  `config/phpstan-symplify.php` : une interface reste à côté de ses adaptateurs ou dans un espace de noms `Contract`,
  là où son code se lit le mieux. Une exception qu'un `phil-dev.php` déclare encore pour
  `symplify.requiredInterfaceContractNamespace` reçoit `reportUnmatched: false`, si bien qu'elle ne fait échouer aucune
  analyse jusqu'à ce que le paquet la retire.

### Corrigé

- Le `.github/dependabot.yml` qu'écrit `phil-dev split --security-files` dans un dépôt scindé donne à chaque mise à
  jour un `cooldown` de sept jours, comme celui du monodépôt : zizmor 1.32 fait échouer la tâche d'une configuration
  Dependabot qui n'en a pas.
- `infection --changed` passe chaque fichier changé à Infection comme un chemin absolu distinct : Infection résout un
  chemin relatif par rapport au dossier de la configuration générée, sous `var/phil-dev/`, et s'arrêtait sur
  `multiple paths must be passed as separate arguments`.
- `infection --changed` ne passe que les fichiers changés situés dans les dossiers sources qu'Infection mute :
  Infection lit tout autre chemin existant comme un chemin de test pour PHPUnit, si bien qu'un fichier d'un paquet
  prévu qui est sauté, ou hors des `infection.directories` de son paquet, parvenait à PHPUnit. Quand il ne reste aucun
  fichier changé, rien n'est muté et la commande passe.
- `infection --changed` échoue quand git ne peut pas lister les fichiers changés — une référence qu'il ne connaît pas,
  ou un *worktree* dont le dépôt est hors d'atteinte, comme dans un conteneur qui monte le *worktree* seul — au lieu de
  passer sans rien à muter.
- La configuration commune de PHP-CS-Fixer s'exécute sur un PHP plus récent que la syntaxe que déclare PHP-CS-Fixer,
  pour que le style de code et les hooks de commit s'exécutent sur le prochain PHP de la matrice ; le code s'en tient à
  la syntaxe du plancher.

## 0.1.7-alpha - 2026-11-20

### Ajouté

- `infection.memoryLimit` dans le `phil-dev.php` de la racine, la limite de mémoire d'Infection et de son exécution
  initiale des tests, une limite de `php.ini` comme `4G`, `512M` ou `-1` ; `4G` par défaut.
- La porte `js` exécute, après Biome et sauf avec `--fix`, les tests de scripts de chaque paquet analysé qui a un
  dossier `tests/js` : `node --test 'tests/js/**/*.test.mjs'` depuis le dossier du paquet, après
  `--import ./tests/js/register.mjs` quand le paquet a ce fichier. Un espace de travail qui a des tests de scripts sans
  `node` dans le `PATH` échoue.
- `check-packages` fait échouer un paquet dont l'archive Composer laisse de côté ce qu'elle doit garder — les chemins
  de son `autoload` et de son `autoload-dev`, son `LICENSE` et son `README.md` — par un motif de son `.gitattributes`
  (`export-ignore`) ou de son `archive.exclude`, et nomme le motif. `Split\ArchiveRules` lit ces motifs comme le fait
  git ; il est soumis au fuzzing par la cible `archive-rules`.
- `phil-dev taint` suit la propagation personnalisée `request_host` : l'hôte que nomme une requête, par
  `Request::getHost()`, `getSchemeAndHttpHost()`, `getUri()`, les en-têtes `Host` et `X-Forwarded-Host`, leurs
  variables de serveur et les adresses absolues du routeur, jusqu'au corps, au contexte du gabarit ou à l'action d'un
  courriel, signalée comme `TaintedCustom`. Le modèle est `resources/psalm/request-host.phpstub`, nommé par le
  `psalm.xml` généré.
- `twigstan --strict`, qui renvoie le propre code de sortie de TwigStan.
- `pcntl` dans l'image de `phil-dev php`, pour les tests qui envoient un signal à un *worker*.
- La note d'installation pour Symfony 8.2 tant qu'il est en BETA : `minimum-stability: beta` avec
  `prefer-stable: true`.

### Modifié

- `infection --changed` n'exécute, dans un monodépôt, que les tests des paquets qui contiennent les fichiers changés,
  et ne couvre que leur code : les autres membres sont laissés hors de la configuration PHPUnit générée, comme le sont
  les paquets prévus sautés. Il nomme ces paquets sur une ligne à part.
- `twigstan` est indicatif : il passe quoi que trouve TwigStan, avec une ligne qui donne le code de sortie de
  TwigStan. Le chargeur Twig commun n'a pas les extensions Twig des bundles, si bien que l'analyse de leurs gabarits
  s'arrête avant un verdict.
- `phil-dev php` reconstruit l'image quand `resources/php/Dockerfile` a changé depuis la construction de l'image :
  l'image porte le SHA-256 de son Dockerfile dans son étiquette `phil-dev.recipe`.
- Le prochain PHP de la matrice, 8.6, est construit depuis son image de version, `php:8.6-cli`, au lieu de
  `php:8.6-rc-cli` ; il reste `next`, le plancher étant relevé à PHP 8.6.3.

### Sécurité

- L'image de `phil-dev php` construit son pilote de couverture depuis une étiquette publiée, vérifiée contre un commit
  épinglé, au lieu de la branche par défaut : pcov `v1.0.9` (`a2f930e98c9f5380af82f218916427b3a61f6e81`) et, là où pcov
  ne se construit pas, Xdebug `3.6.0alpha1` (`653e0443683790877b99e4e7a8adedf84b8e298b`). Une étiquette déplacée fait
  échouer la construction.

## 0.1.6-alpha - 2026-11-18

### Ajouté

- `check-docs` refuse, dans une ligne de tableau des fichiers Markdown qu'il vérifie — une ligne qui commence et se
  termine par `|` —, un extrait de code qui contient une barre verticale sans barre oblique inverse devant
  (`table-code-pipe`) : sur GitHub comme dans phil/markup, `` `a|b` `` coupe la cellule, et s'écrit `` `a\|b` ``. Les
  blocs de code délimités sont laissés de côté ; les extraits de code de plusieurs accents graves sont lus comme en
  CommonMark.

## 0.1.5-alpha - 2026-11-17

### Ajouté

- `phil-dev staged php-cs-fixer|phpstan|twig-cs-fixer [--in-dir=DIR…]`, les portes rapides du hook de pré-commit sur
  les fichiers indexés : les noms sont lus dans `git diff --cached -z` et remis à l'outil comme arguments distincts,
  après `--`, jamais par un shell. PHPStan à qui on ne donne que des fichiers que sa configuration exclut
  ((`No files found to analyse.`)) passe.
- `ProcessRunner::capture()` prend `$withErrors`, qui capture la sortie d'erreur avec la sortie standard, dans l'ordre
  où la commande les écrit.
- `phil-dev lsp`, la porte de `symfony lsp:check` (Symfony Language Tools) sur chaque application Symfony — un membre
  de type `project` doté d'un `bin/console`, ou une telle racine —, chaque code qu'il liste donné à `--fail-on`, sans
  référence, au format `github` sous GitHub Actions ; un bundle ou une bibliothèque est sauté avec une note. `init`
  ajoute le script `lsp` et le met dans `composer gates`, après `lint:apps` ; le `gates.lsp: false` de la racine le
  désactive.
- `.github/workflows/zizmor.yml` dans le commit de sécurité de chaque dépôt scindé : zizmor audite ses workflows à
  chaque push sur sa branche, à chaque demande de tirage et chaque semaine, ses constats faisant échouer la tâche.
- `split --security-files`, à la racine d'un monodépôt, ajoute `.github/dependabot.yml` — les dépendances `composer`
  de la racine et de `vendor-bin/*`, les dépendances `npm` de la racine et des membres, les `github-actions`, chaque
  version attendant un `cooldown` de sept jours, les mises à jour groupées — et `.github/workflows/zizmor.yml`, quand
  ils manquent.
- `README.fr.md`, le README français.

### Modifié

- Le `captainhook.json` qu'écrit `init` appelle `phil-dev staged` au lieu de nommer les fichiers indexés par le
  `{$STAGED_FILES}` de CaptainHook, qui les joignait sans guillemets dans une commande shell : un fichier indexé nommé
  `a; command;.php` exécutait cette commande au commit suivant. Lancez `phil-dev init --force`, ou remplacez les trois
  actions à la main, dans chaque projet.
- `infection` lancé depuis le dossier d'un membre d'un monodépôt, sans Infection à lui sous `vendor-bin/`, s'exécute
  depuis la racine du monodépôt sur ce membre seul.
- `phil-dev php` donne aussi au conteneur ses propres `var/tmp`, le `TMPDIR` des tests, et `var/infection/tmp`, sous
  `var/phil-dev/php/<version>/` : les noyaux de test que l'hôte a compilés contiennent les chemins de l'hôte.

### Corrigé

- La configuration PHPUnit générée sous `var/phil-dev/phpunit/` écrit `noNamespaceSchemaLocation` comme un chemin
  relatif à elle-même, ou garde l'URL qu'a écrite la racine : Infection résout un chemin de schéma qui n'est pas une
  URL par rapport au dossier de la configuration, même un chemin absolu, et s'arrêtait sur
  `Invalid schema path found` avant de muter.

## 0.1.4-alpha - 2026-11-15

### Ajouté

- Un serveur Valkey 9 dans `resources/compose.yaml` (`valkey/valkey:9-alpine`, port 16379 déplacé par
  `PHIL_DEV_VALKEY_PORT`, sans persistance), et `PHIL_TEST_VALKEY_URL` dans `phil-dev services env|test|record` :
  `redis://127.0.0.1:16379/15`, la base 15 pour les tests.
- `check-packages` donne aussi à chaque copie les autres dépôts de chemin de la racine — un monodépôt voisin dont les
  membres exigent les paquets —, leur URL rendue absolue et copiée.
- `bench:worker` monte en lecture seule les autres dépôts de chemin de la racine là où mènent les liens de `vendor/`
  dans le conteneur — `../public/packages/*` à `/public/packages` —, par un second fichier Compose sous
  `var/phil-dev/bench/` ; celui dont l'emplacement cacherait un dossier de l'image est laissé de côté avec une note.

### Modifié

- `test` et `infection` lisent `var/phil-dev/phpunit/phpunit.xml` chaque fois que la configuration PHPUnit de la
  racine contient un motif glob : chaque motif, comme `packages/*/src`, est remplacé par la liste triée des dossiers
  qu'il trouve, pour que PHPUnit et Infection lisent des dossiers explicites où que se trouve la copie de travail.
  `PhpUnitConfig::withoutSkipped()` est `PhpUnitConfig::generated()`.
- La configuration commune de PHPStan donne 30 minutes à chaque *worker* (`parallel.processTimeout: 1800.0`) au lieu
  de 10 : un grand monodépôt analysé en entier sur PHP 8.6 par `phil-dev php next`, dans Docker par un montage lié,
  s'arrêtait sur une erreur interne quand un *worker* dépassait la valeur par défaut.
- `infection --changed` compte les fichiers renommés (`--diff-filter=AMR`) et les fichiers non suivis que git
  n'ignore pas, triés, et prend comme base, sans référence ni `PHIL_DEV_BASE_REF`, celle de `origin/main` et de `main`
  que la branche a quittée en dernier : les fusions d'un `main` local pas encore poussé ne comptent plus comme des
  changements de la branche.

### Corrigé

- `phil-dev php` donne au conteneur ses propres dossiers temporaires de PHPStan, sous `var/phil-dev/php/<version>/`, à
  la place du `tmpDir` du `phpstan.neon` de la racine (ou de `phpstan.dist.neon`, sinon `var/phpstan`) et de
  `var/phpstan-witnesses` : PHPStan indexe son cache de réflexion par la version de PHP analysée et stocke le chemin
  des stubs dans son phar, si bien qu'un cache écrit par l'hôte arrêtait l'analyse dans Docker sur une erreur interne
  à propos d'un stub qui « is not a file ».

## 0.1.3-alpha - 2026-11-14

### Ajouté

- `phil-dev lint-apps` et le script `lint:apps`, dans les portes après Arkitect : chaque noyau sous
  `tests/Functional/` d'un paquet démarre dans un processus qui lui est propre et exécute `lint:container`,
  `lint:expressions` et, sur les fichiers YAML de son dossier `config/`, `lint:yaml --check-schema` par sa propre
  console. Une commande que l'application n'a pas est sautée avec une note, `lint:yaml` ne vérifie que la syntaxe sans
  `opis/json-schema`, et un paquet laisse un noyau de côté sous `apps.skip` de son `phil-dev.php` ;
  `'gates' => ['apps' => false]` désactive la porte.
- `phil-dev bench:worker --ext` et `--build` : le *worker* servi par le service `frankenphp-ext`, sur l'image
  `bench-ext` de `resources/bench-ext/Dockerfile` — FrankenPHP sur Debian avec le PHP 8.5 sûr pour les fils
  d'exécution, intl, GD, les réglages de production et les extensions PIE que nomme `PHIL_DEV_BENCH_EXT_PIE` —,
  construite à la demande seulement.
- `package.json` avec `@cspell/dict-fr-fr` comme dépendance de développement à une version exacte, que `lint-docs` lit
  dans le `node_modules/` de la racine ou installe sous `var/phil-dev/node/` avec npm, et importe par son chemin absolu
  dans les configurations de cspell.
- `lou_translate` et les tables de liblouis dans l'image de `phil-dev php`, pour les tests d'intégration d'un
  traducteur braille.
- `phil-dev split` ajoute, dans un commit par-dessus chaque commit scindé, `.github/dependabot.yml` (Composer, npm
  quand le membre a un `package.json` à sa racine ou sous `assets/`, GitHub Actions ; aucune demande de tirage pour les
  mises à jour de version) et le workflow d'OpenSSF Scorecard, ses actions épinglées par commit, depuis
  `resources/security/split/`. Le commit est construit avec la plomberie de git, reproductible à partir de la même
  scission, et fusionne la pointe de la branche publiée quand la scission n'en descend pas, pour que chaque push soit
  une avance rapide. Un membre sans `SECURITY.md` n'est pas scindé.
- `phil-dev split --security-files` : le `SECURITY.md` du squelette et le badge OpenSSF Scorecard du README et de son
  miroir français, ajoutés aux membres à qui ils manquent, et, avec le `split.snyk` de la racine, la politique Snyk
  `.snyk` et le workflow de `resources/security/monorepo/` à la racine d'un monodépôt public ; rien n'est scindé ni
  validé.
- `check-packages` avertit d'un paquet sans `SECURITY.md`, ou dont le README n'affiche aucun badge de sécurité.
- Le squelette écrit le badge OpenSSF Scorecard du dépôt scindé du paquet après le titre de son README et de son
  miroir français.

## 0.1.2-alpha - 2026-11-12

### Ajouté

- `infection.timeout` dans `phil-dev.php` : les secondes que peuvent prendre les tests d'un mutant pour un paquet dont
  les tests sont lents à dessein. `phil-dev infection` écrit le plus long délai des paquets analysés dans
  `var/phil-dev/infection.json`, pour l'exécution globale comme pour les membres que nomme `PHIL_DEV_PACKAGES` ; les 10
  secondes d'Infection restent la valeur par défaut, et une valeur autre qu'un entier positif arrête la commande.
- Le squelette et `phil-dev init` écrivent `config.policy.advisories.block: true` dans `composer.json` : Composer
  lui-même refuse d'installer une version visée par un avis de sécurité, quoi que dise la configuration globale.

### Modifié

- Sans `docs.translations` dans le manifeste du paquet ni dans celui de la racine, les échecs de
  `check-translations` sont bloquants une fois le paquet public (`docs.public`) et indicatifs jusque-là. Le squelette
  n'écrit aucune ligne `translations` : un nouveau paquet passe avant que sa documentation française soit écrite, et
  bloque dès sa publication.

### Retiré

- `roave/security-advisories` du `require-dev` du squelette, que remplace le blocage natif de Composer ;
  `composer audit` reste dans les portes.

## 0.1.1-alpha - 2026-11-11

### Modifié

- La matrice des versions relève le plancher de Symfony à la première version de correctifs de la mineure suivante
  (x.y.1) ; une version majeure de Symfony et PHP deviennent encore le plancher à leur x.y.3.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `phil-dev.php`, `Manifest`, `Package` et `Workspace` : les chemins et les exceptions de chaque paquet dans un
  fichier qui lui est propre ; la racine, les membres trouvés par les motifs de la racine, et les paquets installés qui
  livrent un manifeste ; `PHIL_DEV_PACKAGES` pour n'analyser que certains membres.
- `PackageStatus` et le `status` de `phil-dev.php` : `active` par défaut, ou `planned` pour un paquet en cours
  d'écriture ; `--skip-planned` sur chaque commande et `PHIL_DEV_SKIP_PLANNED=1` laissent les membres prévus hors de
  chaque porte, la commande disant combien elle en a sauté ; `PhpUnitConfig` écrit la configuration PHPUnit de la
  racine sans eux, pour `test` et `infection`.
- Les configurations communes de PHP-CS-Fixer, de Rector, d'Arkitect, de PHPStan et de PHPBench, lues par `Tooling`,
  avec les appels interdits de PHPStan, leurs identifiants et leurs témoins.
- PHPStan en *bleeding edge*, avec `phpstan-deprecation-rules`, la couverture des types à 100 %, la complexité
  cognitive à 25 par méthode et à 100 par classe, et une sélection des règles de `symplify/phpstan-rules`, dans
  `config/phpstan-symplify.php`.
- Les règles de `kocal/phpstan-symfony-ux` sur les Live Components et les Twig Components, dans
  `config/phpstan-symfony-ux.php`, sans effet sur un projet qui n'a pas Symfony UX, sauf
  `ClassNameMustNotEndWithComponentRule`.
- `PhpStan\Rules\ClassNameMustEndWithComponentRule`, identifiant `phil.componentClassName` : une classe qui porte
  `#[AsTwigComponent]` ou `#[AsLiveComponent]` a un nom qui finit par `Component`, l'attribut étant comparé par son nom
  pour qu'un projet sans Symfony UX l'exécute ; chargée par `config/phpstan-symfony-ux.php`, avec son témoin.
- `DeptracConfig` : les couches Deptrac de chaque paquet, générées à partir de son `composer.json` et de son
  `phil-dev.php`, avec une valeur par défaut commune de composants Symfony, de contrats, de polyfills et d'interfaces
  PSR, les dépendances permises à chaque paquet, des bibliothèques qui ne voient jamais un bundle, et `Forbidden` fermé
  par une assertion négative avant.
- `InfectionConfig` : la configuration d'Infection générée à partir de chaque paquet, à 100 % de mutants tués, avec
  les exceptions nommées de chaque manifeste.
- `phil-dev init` : les minces fichiers de configuration, `captainhook.json`, `vendor-bin/` pour chaque outil, les
  scripts Composer et leurs descriptions, ParaTest et le détecteur de tests lents, sans remplacer ce qui diffère à
  moins d'être forcé, et jamais `phil-dev.php` ; un `phpunit.dist.xml` qui exige les métadonnées de couverture de
  chaque test.
- `phil-dev test` : les tests par ParaTest, ou par PHPUnit sans lui ou avec `phpunit.parallel: false` ; `test`,
  `infection` et `services test|record` avec `TMPDIR` sous le `var/tmp/` de la racine, un cache par copie de travail
  pour les noyaux de test.
- Les portes `audit` (`composer audit`), `unused` (composer-unused), `normalize` (composer-normalize, avec `--fix`),
  `twig` (Twig-CS-Fixer) et `js` (Biome, téléchargé par `kocal/biome-js-bundle`), chacune désactivée par `gates` dans
  le manifeste de la racine, et `twigstan`, avec sa configuration générée et le chargeur Twig commun.
- `PsalmConfig` et `phil-dev taint` : l'analyse de propagation de Psalm sur le code de production, avec les exclusions
  et les suppressions revues de chaque manifeste.
- `phil-dev fuzz` : les cibles de fuzzing de chaque manifeste exécutées par `nikic/php-fuzzer` pendant un budget de
  temps, avec leur corpus ; `ProcessRunner` exécute une commande avec un délai.
- `phil-dev sbom` : la nomenclature logicielle CycloneDX de chaque paquet, un membre étant résolu dans une copie.
- `phil-dev bc` : l'API publique comparée à la dernière étiquette, avec roave/backward-compatibility-check.
- `phil-dev bench`, avec `--baseline` et `--compare` au seuil de `bench.threshold`, et `bench:worker`, `WorkerBench`
  et le service FrankenPHP de `resources/compose.yaml` pour un banc d'essai en mode *worker*.
- `phil-dev split` : les membres finis scindés vers leurs dépôts ou fusionnés dans un autre monodépôt, avec
  splitsh-lite ou git subtree, un essai à blanc sans `--push`.
- `CaptainHookConfig` : les portes rapides sur les fichiers indexés avant chaque commit, installées par
  `composer hooks`.
- `DocsLintConfig` et `phil-dev lint-docs` : cspell, en anglais ou en français, les miroirs français en français,
  markdownlint et Vale avec les mots et le style communs de `resources/docs/` ; `Executables`, les programmes du
  `PATH`.
- `ChurnConfig` et `phil-dev hotspots` : les points chauds du code, avec churn-php.
- `phil-dev new` : le squelette d'une bibliothèque ou d'un bundle, avec la formulation de son éditeur, les versions de
  la matrice, un `composer.json` normalisé et `roave/security-advisories`, et le miroir français de son README et de
  `doc/`, estampillé de sa source anglaise ; `--planned` pour un paquet en cours d'écriture, avec ce qu'il fera dans
  son README, son statut et un test de fumée ; `--requires`, `--title` et `--description-fr`.
- `phil-dev check-docs` : l'ensemble des fichiers, les liens, les tableaux, le gras — extraits de code de n'importe
  quelle suite d'accents graves et barres verticales échappées laissés de côté —, l'index et les sections du README,
  une seule section « Added » tant que les paquets ne sont pas publics, la formulation du titulaire de la licence et
  les termes interdits ; `README.fr.md`, quand il y en a un, indexe `doc/fr/`.
- `phil-dev check-translations` et `TranslationChecker` : `README.md` et `doc/` comparés à `README.fr.md` et à
  `doc/fr/`, un document ou un miroir seul, les titres de chaque niveau et les blocs de code faisant échouer, une
  traduction en retard sur son anglais signalée, par le SHA-256 de `SourceStamp` sur sa première ligne ;
  `docs.translations` pour un paquet bloquant ou indicatif ; `phil-dev stamp-translations` ; le script
  `composer docs:translations` et son hook de pré-commit.
- `doc/fr-glossary.md` : les mots et le ton de la documentation française.
- `phil-dev check-packages` : chaque paquet installé et testé seul, sur une autre version de Symfony avec
  `--symfony` ; les paquets frères à la branche que nomme leur alias de branche, depuis un *worktree* comme depuis la
  copie de travail principale ; `TMPDIR` dans chaque copie.
- `phil-dev infection`, sur tout le code ou sur les fichiers changés depuis une référence de base ;
  `phil-dev deptrac`, `phil-dev witnesses` et `phil-dev generate`.
- `phil-dev services` et `resources/compose.yaml` : MySQL 8, PostgreSQL 17 et Gotenberg 9 pour les tests
  d'intégration, leurs variables, et `ServiceUrl`.
- `HttpRecording` et `phil-dev services record` : les échanges HTTP des tests d'intégration enregistrés et rejoués
  hors ligne par l'enregistreur de Symfony 8.2, avec leurs secrets masqués.
- `config/matrix.json`, `Matrix`, `phil-dev matrix` et `phil-dev php` : le plancher et les prochaines versions de PHP
  et de Symfony, la plage de PHP de PHPStan, et les commandes exécutées dans l'image Docker d'une version de PHP, avec
  GD pour WebP et AVIF, la commande `sqlite3`, et les dossiers voisins des dépôts de chemin montés en lecture seule.
- `MemberAutoloader` : les classes des membres d'un monodépôt chargées depuis leur propre `composer.json`, leurs
  préfixes ajoutés au `ClassLoader` de Composer.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
