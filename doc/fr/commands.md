<!-- phil-dev source-sha256=b98c3beebea5a544f697cd7e6fe50664b8fb27c74c1d9b2b7f79da835622169d -->
# Les commandes

`phil-dev` s'exécute depuis la racine d'un paquet ou d'un monodépôt ; `PHIL_DEV_ROOT` nomme une autre racine. Chaque
commande prend `--skip-planned`, qui laisse de côté les paquets prévus, comme le fait `PHIL_DEV_SKIP_PLANNED=1` ; voir
[Configuration](configuration.md#les-paquets-prévus).

| Commande | Ce qu'elle fait |
|---|---|
| `init [--force] [--monorepo\|--package]` | Écrit les minces fichiers de configuration et les scripts Composer. |
| `new <vendor/name> [--bundle] [--planned] [--requires=…] [--title=…] [--description=…] [--description-fr=…] [--dir=…] [--year=…]` | Écrit le squelette d'un nouveau paquet. |
| `check-docs [packages…] [--forbid=REGEX…]` | Vérifie la documentation de chaque paquet. |
| `check-translations [packages…]` | Compare la documentation anglaise de chaque paquet à son miroir français. |
| `stamp-translations <packages>… [--file=PATH…]` | Consigne, dans chaque miroir français, le document anglais qu'il suit désormais. |
| `check-catalogs [packages…]` | Vérifie les catalogues de traduction de chaque paquet comme un traducteur les emploie. |
| `check-packages [packages…] [--symfony=VERSION] [--keep]` | Installe chaque paquet seul, puis exécute son analyse des dépendances et ses tests. |
| `check-config [packages…] [--strict]` | Avertit d'une configuration de bundle qui s'écarte des conventions. |
| `infection [--changed[=REF]] [-- arguments]` | Les tests de mutation, de tout le code ou des fichiers changés depuis une référence, avec les tests de leurs paquets. |
| `deptrac` | Génère la configuration de Deptrac et vérifie les couches. |
| `witnesses` | Vérifie que PHPStan signale encore chaque appel interdit dans son témoin. |
| `generate` | Écrit sous `var/phil-dev/` les configurations générées de Deptrac, d'Infection, de Psalm, de Biome et de churn-php. |
| `test [--suite=NAME] [--random[=SEED]] [--timezone=NAME]… [--timezones] [-- arguments]` | Exécute les tests avec ParaTest, ou PHPUnit quand ParaTest manque ou que l'ordre est aléatoire ; une fois par fuseau demandé. |
| `staged <php-cs-fixer\|phpstan\|twig-cs-fixer\|hygiene> [--in-dir=DIR…]` | Exécute une porte rapide sur les fichiers indexés, pour le hook de pré-commit ; `hygiene` refuse les marqueurs de conflit, les fichiers de secrets et les clés. |
| `hooks [--check]` | Installe les hooks git de `captainhook.json` dans le dossier git que partagent les *worktrees*, ou vérifie que la copie de travail a les outils qu'ils appellent. |
| `audit` | Compare les paquets installés aux avis de sécurité. |
| `unused` | Trouve les paquets exigés que le code n'utilise jamais. |
| `quiet [--months=N] [--today=YYYY-MM-DD]` | Signale les paquets verrouillés sans version depuis plus de 24 mois ; `deps:quiet` en est l'alias. |
| `normalize [--fix]` | Vérifie, ou corrige, que chaque `composer.json` est normalisé. |
| `twig [--fix]` | Vérifie, ou corrige, le style de code des gabarits Twig. |
| `twigstan [--strict]` | Analyse les gabarits Twig avec TwigStan, à titre indicatif sauf avec `--strict`. |
| `js [--fix]` | Vérifie, ou corrige, les contrôleurs Stimulus et les autres scripts avec Biome, puis exécute leurs tests avec Node.js. |
| `taint [-- arguments]` | Exécute l'analyse de propagation de Psalm sur le code de production. |
| `fuzz [targets…] [--budget=SECONDS] [--max-runs=N]` | Soumet au fuzzing les analyseurs que déclarent les paquets. |
| `sbom [packages…]` | Écrit la nomenclature logicielle CycloneDX de chaque paquet. |
| `bc [--package=…] [-- arguments]` | Compare l'API publique à la dernière étiquette, celle du dépôt scindé pour un membre. |
| `bench [--baseline\|--compare] [--threshold=PERCENT] [-- arguments]` | Exécute les bancs d'essai, conserve la référence, ou compare à celle-ci. |
| `bench:worker [package] [--ext] [--build]` | Mesure une page servie par FrankenPHP en mode *worker*, ou sur l'image dotée d'extensions PHP. |
| `split [packages…] [--push] [--branch=NAME] [--tag=TAG] [--security-files]` | Scinde les paquets finis vers leurs dépôts publics, avec leurs fichiers de sécurité ; `--security-files` ajoute plutôt aux membres le `SECURITY.md` et le badge qui manquent. |
| `merge-lot <branch> [--main=NAME] [--lot=NAME] [--processes=N]` | Fusionne la branche d'un lot dans main : verrou, rebase, portes, fusion, puis retrait de son *worktree* et de sa branche, avec arrêt au premier échec. |
| `lint-docs [packages…]` | Vérifie la prose de la documentation avec cspell, markdownlint et Vale. |
| `lint-apps [packages…]` | Vérifie le conteneur, les expressions, les traductions et le YAML de chaque application de test fonctionnel. |
| `doctrine:audit [packages…] [--generate-baseline]` | Exécute Doctrine Doctor dans chaque application de test fonctionnel des paquets qui emploient Doctrine, selon une base de référence par paquet. |
| `lsp [-- arguments]` | Vérifie chaque application Symfony, et chaque bundle par son noyau de test, avec les diagnostics de Symfony Language Tools, chaque code bloquant. |
| `hotspots` | Liste les fichiers qui changent le plus et qui sont les plus complexes. |
| `utc:convert <table.colonne…> --from=FUSEAU [--url=URL] [--force]` | Passe à UTC les instants qu'une colonne a écrits comme l'heure murale d'un fuseau. |
| `services up\|down\|env [--permanent]\|test\|record [-- arguments]` | Démarre et arrête MySQL, PostgreSQL et Gotenberg, et y fait pointer les tests. |
| `php <version> [--build] [-- command]` | Exécute une commande sur une version de PHP de la matrice, dans son image Docker. |
| `matrix` | Liste les versions de PHP et de Symfony sur lesquelles les paquets sont testés. |

## Le rapport JSON

`check-packages`, `check-docs`, `check-config`, `check-catalogs`, `check-translations`, `lint-docs`, `audit`, `bc` et
`merge-lot` acceptent `--format=json` : la sortie standard ne contient alors qu'un document JSON, et le code de sortie
est celui qu'aurait donné le texte. Le texte reste le défaut.

```json
{
    "command": "check-docs",
    "exit_code": 1,
    "findings": [
        {"package": "phil/dice", "file": "README.md", "line": 37, "rule": "broken-link", "severity": "error", "message": "SECURITY.md"}
    ],
    "summary": {"findings": 1, "errors": 1, "warnings": 0, "notices": 0, "duration_seconds": 0.412}
}
```

Chaque constat nomme son paquet, son fichier et sa ligne quand il en a (`null` sinon), sa règle, sa gravité et son
message. Une `error` fait échouer la commande ; un `warning` est signalé sans la faire échouer, comme une traduction en
retard ou une convention que `check-config` signale sans `--strict` ; une `notice` dit ce qui a été sauté, comme un
outil absent ou un paquet sans étiquette. Les règles sont les codes qu'imprime le texte (`broken-link`, `catalog-keys`,
`translation-late`) et, là où le texte n'en a pas :

| Commande | Règles |
|---|---|
| `check-config` | `config-convention`, une erreur sous `--strict` |
| `check-packages` | `security-files`, `config-convention`, `doctrine-mapping-file`, `archive`, `root-constraint`, `test-database`, `step-failed` |
| `lint-docs` | `cspell`, `markdownlint` et `vale`, un constat par ligne que signale l'outil (Vale avec `--output=line`) ; `tool-missing` |
| `audit` | le CVE de chaque avis, sinon son identifiant ; `abandoned` ; lus dans `composer audit --format=json` |
| `bc` | `bc-removed`, `bc-changed`, `bc-added`… d'après la sorte de chaque rupture `[BC]` ; `bc-failed`, `bc-no-tag`, `bc-no-repository`, `bc-tags-unreadable`, `bc-scratch` |
| `merge-lot` | `merge-<étape>` pour l'étape qui l'a arrêtée (`merge-gates`, `merge-locked`), `lock-taken-over` |

Le résumé ajoute ce que la commande compte : `catalogs` pour `check-catalogs`, `counts` pour `check-translations`,
`gate: off` pour un audit désactivé. Celui de `merge-lot` donne le `lot`, la `branch`, les `gates` exécutées, chacune
avec `passed` et sa `duration_seconds`, le `lock` (son `file`, son `holder` et le détenteur qu'il a repris,
`taken_over`, s'il y a lieu) et le `merge_commit`.

Les commandes qu'elles exécutent — Composer, les tests, les correcteurs, git — écrivent leur sortie sur la sortie
d'erreur en JSON, jamais dans le document.

## Symfony AI Mate

`phil/dev-tools` est une extension de [Symfony AI Mate](https://symfony.com/doc/current/ai/components/mate.html), la
ligne de commande qui donne à un agent de code les outils d'un projet : l'`extra.ai-mate` de son `composer.json`
dirige Mate vers `src/Mate/` et `resources/mate/services.php`. Un projet qui a installé Mate en développement
(`composer require --dev symfony/ai-mate`, 1.0 bêta ou plus récente) l'active dans `mate/extensions.php` ou par
`vendor/bin/mate discover`.

| Outil | Ce qu'il rend |
|---|---|
| `phil-dev-check-packages` | Le rapport JSON de `phil-dev check-packages`, des paquets donnés ou de tous. Lent : il installe chaque paquet. |
| `phil-dev-check-docs` | Le rapport JSON de `phil-dev check-docs`. |
| `phil-dev-merge-lock` | Si un `merge-lot` tient le verrou de fusion : son lot, sa branche, son processus et son début, les secondes depuis son dernier mouvement, et pourquoi une autre fusion pourrait le reprendre. |

```shell
vendor/bin/mate tools:call phil-dev-merge-lock
```

Les rapports nomment des paquets, des fichiers, des lignes et des règles ; ils ne contiennent ni le contenu d'un
fichier, ni secret, ni donnée personnelle.

## init

Écrit, s'ils manquent : `phil-dev.php`, `.php-cs-fixer.dist.php`, `rector.php`, `arkitect.php`, `phpstan.neon`,
`phpunit.dist.xml`, `captainhook.json`, `composer-dependency-analyser.php` (pour un paquet) et
`vendor-bin/<tool>/composer.json` pour chaque outil : PHP-CS-Fixer, PHPStan, Rector, Deptrac, Arkitect, Infection,
Psalm, php-fuzzer, le module d'extension CycloneDX, le vérificateur de compatibilité ascendante, TwigStan et
Twig-CS-Fixer, Biome, composer-unused, composer-normalize, CaptainHook et churn-php. Chaque mince fichier appelle celui
de ce paquet avec son propre dossier ; voir [Configuration](configuration.md).

Il ajoute à `composer.json` les scripts, leurs descriptions, `bamarni/composer-bin-plugin`, `brianium/paratest`,
`ergebnis/phpunit-slow-test-detector`, `phpunit/phpunit` et `shipmonk/composer-dependency-analyser` dans `require-dev`,
les réglages du module d'extension, `config.policy.advisories.block: true` et `config.process-timeout: 0`. Les scripts
qu'il ajoute vont à la fin de `scripts` : lancez ensuite `composer deps:normalize:fix`, puisque la porte
`deps:normalize` les trie. Un fichier ou une valeur déjà identique est laissé tel quel ; celui qui diffère est gardé et
signalé, et `--force` le remplace. Le `phpunit.dist.xml` liste les dossiers de tests qui existent au moment où il est
écrit, et les motifs `packages/*` dans un monodépôt ; il exige les métadonnées de couverture de chaque test, enregistre
le détecteur de tests lents, et la `SymfonyExtension` de `symfony/phpunit-bridge` quand le pont est installé.

## new

`new phil/example` écrit `packages/example` dans un monodépôt, ou `example` ailleurs ; `new tilttek/example` écrit
`packages/tilttek-example`. `--bundle` écrit un bundle et ajoute `-bundle` au nom quand il manque ; un nom qui finit
par `-bundle` est un bundle sans l'option. Seuls les éditeurs `phil` et `tilttek` sont acceptés : la formulation de
chacun est dans les gabarits. Un dossier qui existe et n'est pas vide est refusé.

`--dir` nomme le dossier, relatif à la racine. Il reste dans la racine, comme celui par défaut : un dossier donné en
chemin absolu, un dossier avec un segment `..`, ou un dossier dont la partie existante sort de la racine par un lien
symbolique est refusé avant toute écriture, avec le code de sortie 2. C'est la leçon de la traversée de chemin que
Copier 9.15.2 a corrigée : un générateur n'écrit jamais hors de sa cible.

| Option | Effet |
|---|---|
| `--description` | Ce que fait le paquet : la description de `composer.json` et du README. |
| `--description-fr` | La description française, pour `README.fr.md` ; l'anglaise par défaut. |
| `--title` | Le titre du README et de son miroir ; le nom du paquet par défaut. |
| `--planned` | Un paquet en cours d'écriture : `'status' => 'planned'`, un README qui décrit ce qu'il fera, et un test de fumée. La première phrase de la description en est le résumé. |
| `--requires` | Les paquets qu'il exige, séparés par des virgules : `--requires=phil/geo,tilttek/dice`, chacun en `^0.1@dev` à moins qu'une contrainte suive un deux-points, comme dans `symfony/uid:^8.2`. |

```sh
vendor/bin/phil-dev new tilttek/cards --planned --requires=tilttek/dice --title="Cards" \
    --description="Decks of cards. Shuffled, dealt and drawn, with the history of each draw." \
    --description-fr="Des paquets de cartes. Mêlés, distribués et piochés, avec l'historique de chaque pioche."
```

## check-docs

Exécute les vérifications du [squelette d'un paquet](skeleton.md#les-vérifications-de-la-documentation) sur chaque
membre d'un monodépôt, ou sur le paquet à la racine ; `PHIL_DEV_PACKAGES` ou les arguments restreignent les membres.
Les termes qu'aucun paquet ne nomme sont les expressions régulières du `docs.forbidden` de la racine et de chaque
`--forbid`. Un nom fixé par un tiers n'est pas un emploi d'un terme : `X-Hub-Signature-256`, l'en-tête dans lequel
GitHub signe ses webhooks, s'écrit comme GitHub l'écrit, même là où `Hub` est interdit.

## check-translations, stamp-translations

`check-translations` compare `README.md` et `doc/**/*.md` à `README.fr.md` et à `doc/fr/**` : un document sans son
miroir, un miroir sans son document, le nombre de titres de chaque niveau et les blocs de code font échouer ; une
traduction en retard sur son anglais est signalée. Chaque autre document à la racine d'un paquet (`CHANGELOG.md`,
`CONTRIBUTING.md`, `SECURITY.md`…, `AGENTS.md` et `LICENSE.md` laissés de côté) est comparé de la même façon à son
jumeau français, `CHANGELOG.fr.md`, tout comme les documents à la racine d'un monodépôt, `README.md` compris, quand
aucun membre n'est désigné. Un jumeau encore à écrire est signalé comme manquant, sur une ligne par paquet, et
n'échoue que là où `docs.twins` vaut `blocking` ou avec `--require-twins`. Un paquet dont le `docs.translations`, sinon
celui de la racine, vaut `advisory` n'échoue jamais, et est résumé sur une ligne ; `-v` liste ses constats.
`stamp-translations` écrit le SHA-256 de l'anglais sur la première ligne de chaque miroir et de chaque jumeau des
paquets qu'il nomme, `.` nommant la racine d'un monodépôt ; `--file` le restreint aux documents donnés par leur chemin
anglais ou français. Voir [Les portes de qualité](quality-gates.md#le-miroir-français-de-la-documentation).

## check-catalogs

Voir [Les portes de qualité](quality-gates.md#les-catalogues-de-traduction).

## check-packages

Les portes d'un monodépôt couvrent le code de ses paquets, pas leur `composer.json` : les dépendances de la racine
cachent un `require` qu'un paquet a oublié. Cette commande copie chaque paquet dans un dossier temporaire, en laissant
de côté `vendor/`, `var/` et `composer.lock`, donne à la copie un dépôt de chemin sur chaque motif du `packages` de la
racine et sur chaque autre dépôt de chemin du `composer.json` de la racine — un monodépôt voisin dont les membres
exigent les paquets —, son URL rendue absolue, tous copiés, pas liés ; l'installe, exécute
`composer-dependency-analyser` avec la propre configuration du paquet, puis PHPUnit avec la propre configuration du
paquet quand il en a une, sinon `phpunit --no-configuration tests`. Un échec est signalé et le paquet suivant est
vérifié. La copie est ensuite retirée, et celles qu'a laissées une exécution tuée le sont par la suivante ; `--keep`
garde les copies. Les tests de chaque copie s'exécutent avec `TMPDIR` dans la copie, et avec `PHIL_DEV_BROWSER_PORT` et
`PHIL_DEV_DRIVER_PORT` fixés à deux ports trouvés libres, qu'une suite navigateur lit par `FreePort` (voir [Les
tests](testing.md#les-ports-libres)) pour son serveur web et son pilote : deux paquets vérifiés en même temps ne se
disputent jamais un port fixe. `COMPOSER_ROOT_VERSION` est l'alias de branche du paquet (`0.1.x-dev`) : la copie n'a pas
de git pour dire sa version, et un paquet frère qu'exigent ses tests peut l'exiger en retour. Une `PHIL_TEST_MYSQL_URL`
ou une `PHIL_TEST_POSTGRESQL_URL` permanente donne à chaque copie une base à elle : voir [Vrais
serveurs](services.md#une-base-par-paquet).

Dans un monodépôt, chaque contrainte que le `require` ou le `require-dev` de la racine pose sur un membre doit accepter
l'alias de branche du membre : la racine qui demande `^0.8@dev` de `phil/ux-kit` quand son alias est `0.9.x-dev` fait
échouer le membre, sans quoi un paquet frère installé pour les tests de la racine passerait inaperçu à une sortie. Elle
lit `^`, `~`, les jokers (`.*`) et les comparaisons, joints par `||`, une virgule ou une espace ; une contrainte qu'elle
ne sait pas lire, comme `dev-main` ou un intervalle à trait d'union, est laissée à Composer :

```text
phil/ux-kit: the root's require-dev asks for ^0.8@dev, which its branch alias 0.9.x-dev does not satisfy
```

Les polyfills de la version de PHP en cours et des précédentes — `symfony/polyfill-php86` sur PHP 8.6 — n'y
remplacent rien, si bien que l'analyse les trouverait inutilisés, alors que le paquet les exige pour les versions
antérieures. Quand le `require` du paquet en nomme un, la copie reçoit `var/phil-dev/composer-dependency-analyser.php`,
qui charge la propre configuration du paquet, ou celle par défaut, et ignore cette erreur pour ces polyfills ;
l'analyse s'exécute avec elle.

Avant d'installer un paquet, elle vérifie ce que garde l'archive Composer du paquet — l'archive de son dépôt scindé :
les chemins que nomment son `autoload` et son `autoload-dev`, pour que les tests vers lesquels pointe `autoload-dev`
soient livrés avec le code, ainsi que son `LICENSE` et son `README.md`. Un chemin que son `.gitattributes` marque
`export-ignore`, ou que nomme son `archive.exclude`, fait échouer le paquet, avec la règle qui le laisse de côté :

```text
phil/example: the archive leaves out tests/ (autoload-dev psr-4), through "/tests" in .gitattributes
```

Les motifs sont lus comme git les lit : un motif qui contient une barre oblique autre que finale est ancré au paquet,
tout autre motif trouve à toutes les profondeurs ; une barre oblique finale ne trouve qu'un dossier ; `*` et `?`
s'arrêtent à une barre oblique, `**` la franchit, `[a-z]` et `[!a-z]` sont des classes ; un `!` dans `archive.exclude`
reprend un chemin, et le dernier motif qui trouve décide. Un dossier laissé de côté emporte tout son contenu.

Elle avertit aussi, sans échouer, quand le paquet n'a pas de `SECURITY.md` ou que son README n'affiche aucun badge de
sécurité — ce qui manquerait à son dépôt scindé ; `phil-dev split --security-files` ajoute les deux. Voir
[Le travail dans un monodépôt](workflow.md#le-badge-et-les-fichiers-des-membres-existants).

Un mapping Doctrine que le paquet livre dans un fichier — `*.orm.xml`, `*.orm.yml`, `*.orm.yaml` ou `*.dcm.xml`,
n'importe où sauf dans `vendor/`, `var/` et les dossiers qui commencent par un point — est aussi un avertissement : les
entités et les classes intégrables sont mappées par des attributs PHP (`#[ORM\Entity]`, `#[ORM\Embeddable]`), à côté du
code qu'elles décrivent. `--strict-mapping` fait de chaque fichier un échec :

```text
phil/example: config/doctrine/Slug.orm.xml maps entities in a file: map them by PHP attributes (#[ORM\Entity], #[ORM\Embeddable]).
```

Les dépôts de chemin installent chaque membre à la branche que nomme son alias de branche (`dev-main`, avec l'alias
`0.1.x-dev`), quelle que soit la branche de la copie de travail : depuis un *worktree* sur `b/topic`, Composer lirait
sinon `dev-b/topic`, qu'aucun alias ne couvre et qu'aucun `^0.1@dev` d'un paquet frère n'accepte. Chaque étape
s'exécute avec `TMPDIR` dans la copie, pour que ses noyaux de test ne partagent jamais de cache avec ceux d'une autre
copie de travail.

`--symfony=VERSION` (une version de la matrice, `floor` ou `next`) épingle, dans la copie, chaque exigence
`symfony/*` écrite au plancher (`^8.2`) à `VERSION.*` et laisse entrer les versions candidates : le paquet est testé
sur ce Symfony sans toucher à son `composer.json`. Voir [La matrice des versions](version-matrix.md).

## check-config

Lit l'arbre de configuration de chaque bundle dans sa source, sans le charger, et avertit quand :

- sa clé racine n'est pas `<vendor>_<name>` : `phil_rate_limit` pour `phil/rate-limit-bundle`, `tilttek_dice` pour
  `tilttek/dice-bundle`. La clé est lue dans le `$extensionAlias` du bundle, dans le `getAlias()` de son extension, ou
  dérivée du nom de classe du bundle comme le fait Symfony ;
- une option — un nœud scalaire, booléen, entier, flottant, enum ou chaîne hors d'un prototype — n'a pas de valeur par
  défaut et n'est pas déclarée `isRequired()` ;
- une option n'est pas nommée dans la documentation anglaise, `doc/*.md` ou `README.md`, entre accents graves ou comme
  clé YAML ;
- la dernière recette, `recipe/<version>/config/packages/<root key>.yaml`, fixe une option à la valeur de sa valeur par
  défaut : une recette n'écrit que ce qui diffère des valeurs par défaut, pour qu'une application voie ce qu'elle a
  choisi, et qu'une valeur par défaut qui change l'atteigne.

L'arbre est lu dans les chaînes de `->xxxNode('name')`, de `->children()`, des prototypes, de `->validate()` et de
`->beforeNormalization()` jusqu'à leur `->end()`, dans chaque fichier sous les dossiers sources qui nomme
`DefinitionConfigurator` ou `TreeBuilder`. Un nœud construit dans un assistant qui reçoit un constructeur est lu au
niveau de ce constructeur. Les avertissements ne font rien échouer ; `--strict` leur fait faire échouer la commande.
`check-packages` les affiche aussi.

```text
== phil/example-bundle
   warning: option "timeout" has no default: give it one, or declare it isRequired().
   warning: the recipe recipe/0.1/config/packages/phil_example.yaml sets "connection" to its default, default: leave it out.
2 warnings on the configuration conventions.
```

## infection

Génère `var/phil-dev/infection.json` — voir [Les portes de qualité](quality-gates.md#infection) — et exécute Infection
sur la suite Unit avec `--threads=max`, un processus par cœur moins un, sous la limite de mémoire du
`infection.memoryLimit` de la racine, `4G` par défaut, et avec `XDEBUG_MODE=coverage`, sans quoi Xdebug 3 ne collecte
aucune couverture et Infection s'arrête avant le premier mutant ; PCOV l'ignore. `--changed` ne mute que les fichiers
PHP ajoutés, modifiés ou renommés depuis le point où la branche a quitté la référence de base, validés ou non, et les
fichiers non suivis que git n'ignore pas : la référence donnée, sinon `PHIL_DEV_BASE_REF`, sinon celle de `origin/main`
et de `main` que la branche a quittée en dernier, sinon `main`. Rien de changé passe ; une commande git qui échoue
l'arrête plutôt avec une erreur. Dans un monodépôt, `--changed` n'exécute aussi que les tests des paquets qui
contiennent les fichiers changés, et ne couvre que leur code ; il les nomme sur une ligne à part. Infection reçoit
chaque fichier changé comme un chemin absolu distinct, et seulement ceux qui sont dans les dossiers sources qu'il mute.
Les arguments après `--` vont à Infection, avant les chemins, qui suivent un `--` qui leur est propre : une option dont
la valeur est facultative, comme `--ignore-msi-with-no-mutations`, prendrait sinon le premier chemin pour sa valeur. Un
argument qui n'est pas un chemin lisible, comme `Differ::diff`, est un sélecteur de symbole source d'Infection : il
restreint les mutants à cette classe ou à cette méthode.

Avec `--changed`, un fichier ou un dossier de code source parmi les arguments ne garde que les fichiers changés qu'il
contient : `phil-dev infection --changed -- packages/slug`. Un chemin de tests reste un argument d'Infection. Quand PHP
ne charge ni PCOV ni Xdebug mais que Xdebug est installé, l'exécution initiale des tests le charge,
`-d zend_extension=xdebug.so` ; les mutants s'exécutent sans lui.

Infection n'affiche lui-même aucun mutant, `--show-mutations=0` : sa coloration d'un diff plaçait ses balises en octets
là où il comptait des caractères, et une ligne avec un caractère de plus d'un octet et une balise comme `<error>`
arrêtait l'exécution sur `Incorrectly nested style tag found`. Quand l'exécution échoue, `phil-dev` affiche plutôt le
journal texte, `var/infection/infection.log`, tel quel, après le bilan : les mutants échappés, expirés ou sautés, et
ceux qu'aucun test ne couvre, chacun avec son diff. Un journal laissé par une exécution précédente est d'abord effacé.
Un paquet sans dossier source, comme un paquet de données, n'a rien à muter et passe sans lancer Infection.

Lancée depuis le dossier d'un membre d'un monodépôt, `php ../../vendor/bin/phil-dev infection`, elle se déplace vers
le plus proche parent dont l'espace de travail compte ce dossier parmi ses membres et ne mute que ce membre, comme le
restreindrait `PHIL_DEV_PACKAGES` : un membre n'a ni Infection sous `vendor-bin/` ni la configuration PHPUnit de la
racine. Un membre qui a son propre `vendor-bin/infection` est exécuté là où il est.

La configuration PHPUnit générée sous `var/phil-dev/phpunit/` garde son schéma comme un chemin relatif à elle-même, ou
comme l'URL qu'a écrite la racine : Infection résout un chemin de schéma qui n'est pas une URL par rapport au dossier
de la configuration, même un chemin absolu, et s'arrêtait sur `Invalid schema path found` avant de muter quoi que ce
soit.

## deptrac, witnesses, generate

`deptrac` écrit `var/phil-dev/deptrac.yaml` (voir [Les dépendances](dependencies.md)), y exécute Deptrac avec
`--fail-on-uncovered --report-uncovered`, puis sur chaque fichier du `deptrac.configs` de la racine. `witnesses`
exécute PHPStan sur chaque dossier `tests/Witnesses/PhpStan` avec les appels interdits et les règles de ce paquet
seulement ; voir [Les portes de qualité](quality-gates.md#les-appels-interdits-et-leurs-témoins). `generate` ne fait
qu'écrire les configurations générées, pour les lire.

## test

Exécute les suites de `phpunit.dist.xml` avec ParaTest, un processus par cœur, quand `vendor/bin/paratest` existe ;
sinon avec PHPUnit. Le `'phpunit' => ['parallel' => false]` de la racine garde PHPUnit, pour des tests qui partagent
une ressource qu'ils ne peuvent pas partager en même temps. `--suite` exécute une suite ; les arguments après `--` vont
à l'exécuteur. Infection rejoue toujours la suite Unit avec PHPUnit. Quand la configuration de la racine contient un
motif, comme le `packages/*/src` d'un monodépôt, ou pendant que les paquets prévus sont sautés, `test` et `infection`
lisent `var/phil-dev/phpunit/phpunit.xml` : la configuration de la racine avec chaque motif remplacé par les dossiers
qu'il trouve, triés, et sans les paquets sautés.

Pendant que `PHIL_DEV_PACKAGES` nomme des membres, `test` lit aussi cette configuration, restreinte comme celle
d'Infection : les membres que la variable laisse de côté sont exclus de chaque suite, Unit comprise, et de la source, et
ce qu'un motif trouve hors de tout membre — les tests de paquets de données gardés à côté des membres, comme
`data/*/tests/Unit` — est laissé de côté à moins que la variable nomme aussi la racine. Les chemins de la racine écrits
sans motif restent.

`--random` exécute les tests dans un ordre aléatoire, pour trouver un test qui dépend d'un autre : il passe
`--order-by=random` et `--random-order-seed` à PHPUnit et affiche d'abord la graine, tirée de 1 à 2147483647 à moins
qu'on la donne. `--random=<seed>` rejoue le même ordre. Il exécute toujours PHPUnit, dans un seul processus : ParaTest
mélange les fichiers entre ses processus mais garde l'ordre des tests dans chaque classe. L'ordre par défaut ne change
pas ; `composer test:random` exécute ainsi la suite Unit, une fois par nuit.

`--timezone=<name>`, répétable, exécute les tests une fois dans chaque fuseau nommé, avec `date.timezone` réglé sur
lui : ParaTest le passe au PHP de chacun de ses processus (`--passthru-php`), PHPUnit le règle pour lui-même (`-d`).
`--timezones` ajoute les fuseaux de `config/matrix.json`, America/Toronto et Asia/Kathmandu. Chaque passe est annoncée
par `Timezone <name>`, toutes les passes s'exécutent, et la commande échoue quand l'une échoue, en nommant les fuseaux
en cause ; un nom que PHP ne connaît pas est refusé avant toute exécution. Une configuration qui règle elle-même
`date.timezone` garde le sien. `composer test:timezones` exécute toutes les suites dans les fuseaux de la matrice, une
fois par nuit.

`-q` cache la progression des tests, pas leurs échecs : ParaTest et PHPUnit s'exécutent avec `--no-progress` et à la
verbosité normale, `SHELL_VERBOSITY=0`. ParaTest, une application console de Symfony, lisait le `-1` qu'exporte
`phil-dev -q` et sortait en code 2 sans un mot : `composer -q test` échouait sans rien à lire.

Le processus de ParaTest, ou de PHPUnit sans lui, s'exécute avec un `memory_limit` de 3 Go, quoi que dise `php.ini` : il
garde les résultats de tous les tests, plus de 1 Go dans un monodépôt de 80 000 tests. Les processus de travail de
ParaTest gardent la limite de `php.ini`.

`PHIL_DEV_TEST_PROCESSES=<n>` exécute ParaTest avec `--processes=<n>` au lieu d'un processus par cœur, pour laisser la
machine à son utilisateur ; `merge-lot --processes` la fixe pour ses portes. Un `--processes` parmi les arguments après
`--` l'emporte ; PHPUnit, en un seul processus, ignore la variable. Une valeur qui n'est pas un nombre entier à partir
de 1 est refusée.

`test`, `infection` et `services test|record` s'exécutent avec `TMPDIR` sous le `var/tmp/` de la racine, à moins
qu'il pointe déjà dans la racine : les noyaux de test qui gardent leur cache sous le dossier temporaire du système en
reçoivent un par copie de travail, et un clone et ses *worktrees* peuvent exécuter leurs tests en même temps.

## staged

Les portes du hook de pré-commit sur les fichiers de l'index : `staged php-cs-fixer` et `staged phpstan` sur les
fichiers PHP ajoutés, copiés, modifiés ou renommés, `staged twig-cs-fixer` sur les gabarits Twig ;
`--in-dir=packages/`, répétable, garde ceux qui sont sous un dossier. Aucun fichier indexé du type passe. Les noms
sont lus dans `git diff --cached -z` et remis à l'outil comme arguments distincts, après `--`, jamais par un shell :
voir [Le travail dans un monodépôt](workflow.md#les-hooks). PHPStan tourne avec `--memory-limit=1G`, ses processus
parallèles aussi : sous les 128 Mo que fixe souvent un `php.ini`, un processus plante. `staged phpstan` laisse de côté
les fichiers de configuration à la racine de chaque paquet — `phil-dev.php`, `rector.php`, `arkitect.php`,
`.php-cs-fixer.dist.php`, `composer-dependency-analyser.php` —, qui chargent les classes propres aux outils, comme
l'analyse complète. PHPStan à qui on ne donne que des fichiers que sa configuration exclut dit
`No files found to analyse.` et échoue ; `staged phpstan` passe alors, et aussi quand il ne lui reste aucun fichier.

`staged phpstan` lit `var/phil-dev/phpstan-staged.neon`, qu'il écrit : la configuration de la racine —
`phpstan.neon`, `phpstan.neon.dist` ou `phpstan.dist.neon`, la première trouvée — incluse, avec
`reportUnmatchedIgnoredErrors: false` par-dessus. Sur une partie des fichiers, une exception peut ne rien relever sans
être inutile : la couverture de types se calcule sur les fichiers analysés, et son exception pour un fichier dont un
paramètre de ressource ou de fermeture n'a pas de type natif ne relève rien hors de l'analyse complète. Une exception
qui fixe elle-même `reportUnmatched` garde son réglage. L'analyse complète, `phil-dev phpstan`, signale toujours les
exceptions qui ne relèvent rien : un paquet n'a besoin d'aucun `reportUnmatched => false` à lui pour le hook.

`staged hygiene` refuse ce qui ne doit jamais être commité, dans chaque fichier indexé quel que soit son type ;
`--in-dir` ne le restreint pas. Il lit les lignes que l'index ajoute, dans `git diff --cached --unified=0`, sans
couleur, sans diff externe ni conversion de texte, si bien que ce qui a été commité avant n'est pas relu :

| Refusé | Où |
|---|---|
| Un marqueur de conflit : `<<<<<<<` ou `>>>>>>>` en début de ligne, seul ou devant une espace. Le `=======` entre les deux est laissé tranquille, puisqu'un titre Markdown se souligne ainsi. | Partout. |
| Un fichier de secrets d'après son nom : `.env.local`, `.env.<env>.local`, `.env.local.php`, `*.pem`, `*.key`, `*.p12`, `*.pfx`, `id_rsa`, `id_dsa`, `id_ecdsa`, `id_ed25519`. | Hors de `tests/`. |
| Un nouveau `.env`. Une application Symfony commite ses valeurs par défaut dans `.env`, si bien qu'un `.env` modifié est gardé ; ses secrets vont dans `.env.local`, que git ignore. | Hors de `tests/`. |
| Une ligne avec une clé privée (`-----BEGIN … PRIVATE KEY-----`) ou un jeton d'un format publié : clés d'accès AWS, jetons GitHub et GitLab, jetons et webhooks Slack, clés Stripe de production, clés d'API Google, jetons npm, clés OpenAI et Anthropic. | Hors de `tests/`, où les fixtures gardent des clés faites pour les tests. |
| Un fichier dont la taille dans l'index dépasse le `'hygiene' => ['maxFileSize' => '2M']` de la racine ; sans ce réglage, aucune taille n'est refusée. Exige git 2.38 ou plus récent. | Partout. |

Chaque constat nomme le fichier, la ligne et la sorte de secret, jamais le secret lui-même, qui aboutirait dans les
journaux du hook ; la commande échoue alors. Une clé qui a atteint un commit est à révoquer, pas seulement à retirer.
Ce qu'il lit du correctif est soumis au fuzzing par la cible `staged-hygiene` de ce paquet.
Le côté CI est le workflow gitleaks du monodépôt : voir
[Le travail dans un monodépôt](workflow.md#les-fichiers-de-sécurité-dun-monodépôt).

## hooks

`hooks` installe les hooks git de `captainhook.json` avec l'`install --force` de CaptainHook, son `--git-directory`
fixé au dossier que nomme `git rev-parse --git-common-dir` : les hooks arrivent dans le dépôt que partagent le clone
et ses *worktrees*, depuis n'importe lequel d'entre eux. Il vérifie d'abord que la copie de travail a CaptainHook — au
`config.run.path`, par défaut `vendor-bin/captainhook/vendor/bin/captainhook` — et l'outil sous `vendor-bin/` de
chaque action qui lance `staged <tool>`, et échoue en nommant le `composer bin <tool> install` de chacun qui manque.
`--check` s'arrête après cette vérification. Un `captainhook.json` manquant ou mal formé fait échouer. Voir
[Le travail dans un monodépôt](workflow.md#les-hooks-et-les-worktrees).

## audit, unused, normalize, twig, js

Les portes ajoutées à `composer gates`, chacune désactivée par `'gates' => ['<name>' => false]` dans le `phil-dev.php`
de la racine : voir [Les portes de qualité](quality-gates.md). `unused` laisse `php` de côté pour une racine dont
l'`autoload` ne déclare aucun code, comme un monodépôt qui ne fait que développer ses membres : aucun de ses fichiers
n'utilise les symboles propres de PHP. `normalize --fix`, `twig --fix` et `js --fix` appliquent les corrections. `js`
exécute aussi les tests de scripts de chaque paquet qui a un dossier `tests/js`, avec Node.js ; `js --fix` les laisse
tels quels. `normalize` exécute Composer avec `--no-interaction` : il n'attend jamais une entrée standard qu'un script
ou un agent garde ouverte.

## quiet

`quiet`, ou `composer deps:quiet`, lit le `composer.lock` de la racine, `require` et `require-dev`, et signale chaque
paquet dont la version verrouillée est sortie plus de 24 mois avant aujourd'hui, selon le `time` que consigne le
verrou : `--months` change l'âge, `--today` le jour à partir duquel il se compte. Lancez `composer update` d'abord : le
verrou consigne la sortie de la version qu'il contient, pas celle de la dernière. Les interfaces PSR (`psr/*`), les
polyfills, les paquets de l'espace de travail et les paquets sans heure de sortie, comme ceux d'un dépôt de chemin,
sont laissés de côté.

Un paquet gardé exprès est nommé sous le `quiet.ignore` d'un manifeste avec la raison pour laquelle il est gardé ; une
raison est exigée : voir [Configuration](configuration.md#les-paquets-silencieux). Une exception qui ne nomme aucun
paquet silencieux est signalée, pour qu'elle parte une fois que le paquet sort de nouveau. La commande échoue tant qu'un
paquet silencieux n'a pas d'exception. C'est un rapport, pas une porte : `composer gates` ne l'exécute pas.

## taint, fuzz, sbom

Voir [Les vérifications de sécurité](security.md).

## twigstan, bc

`twigstan` écrit `var/phil-dev/twigstan.php` et sa configuration PHPStan, puis exécute TwigStan, à titre indicatif :
il passe quoi que trouve TwigStan, sauf avec `--strict`. Voir
[Les portes de qualité](quality-gates.md#les-gabarits-twig). `bc` compare l'API publique à `HEAD` à la dernière
étiquette du motif `bc.tags` de la racine, chaque étiquette par défaut ; un paquet sans étiquette passe. La racine doit
être le haut de son dépôt, que `git rev-parse --show-toplevel` donne dans un worktree comme dans un clone. Dans un
monodépôt, chaque membre est comparé à la plus haute étiquette de son dépôt scindé : son `split.repository`, sinon le
`bc.repository` de la racine, où `{package}` tient lieu du dossier du membre. Un dépôt de travail sous
`var/phil-dev/bc/` récupère l'étiquette, valide par-dessus le dossier du membre à `HEAD`, en lisant les objets du
monodépôt, et l'outil s'y exécute, puis le dépôt de travail est retiré. `--package` restreint les membres ; un membre
sans dépôt scindé est laissé de côté. L'outil installe chaque révision depuis Packagist : une classe qu'un paquet frère
n'a que dans le monodépôt est signalée comme sautée.

## bench, bench:worker

Voir [Les bancs d'essai](benchmarks.md).

## split, merge-lot, lint-docs, hotspots

Voir [Le travail dans un monodépôt](workflow.md).

## lint-apps, lsp, doctrine:audit

Voir [Les portes de qualité](quality-gates.md#les-applications-de-test-fonctionnel),
[Les portes de qualité](quality-gates.md#les-diagnostics-de-symfony-language-tools) et
[Les portes de qualité](quality-gates.md#doctrine-doctor).

## utc:convert

Un paquet qui passe ses instants de `datetime_immutable` à `datetime_utc_immutable` (voir
[Les portes de qualité](quality-gates.md#un-instant-est-stocké-en-utc)) laisse derrière lui les rangées qu'il a écrites
comme l'heure murale du fuseau dans lequel PHP tournait. `utc:convert` les réécrit comme les mêmes instants en UTC ; son
CHANGELOG nomme la commande et les colonnes :

```shell
vendor/bin/phil-dev utc:convert phil_feature_flags_state.updated_at --from=America/Toronto --url="$DATABASE_URL"
vendor/bin/phil-dev utc:convert phil_feature_flags_state.updated_at --from=America/Toronto --url="$DATABASE_URL" --force
```

Chaque argument nomme une colonne sous la forme `<table>.<colonne>`, des identifiants simples seulement. La base vient
de `--url`, sinon de `DATABASE_URL` : une URL Doctrine de MySQL, MariaDB, PostgreSQL ou SQLite. `--from` est le fuseau
dans lequel les rangées ont été écrites, le `date.timezone` des serveurs qui les ont écrites.

Sans `--force`, rien n'est écrit : la commande compte, pour chaque colonne, les valeurs distinctes et les rangées qui
changeraient. Avec `--force`, chaque colonne change en une seule transaction. Chaque valeur distincte est lue comme une
heure murale du fuseau et écrite comme le même instant en UTC, par un `UPDATE … WHERE colonne = ancienne` par valeur,
sans besoin d'une clé primaire. Les valeurs bougent dans le sens de leur décalage, la plus tardive d'abord quand elles
vont plus tard, si bien qu'aucune valeur n'est convertie deux fois ; une colonne dont les valeurs bougeraient
dans les deux sens, d'un fuseau qui a déjà été de chaque côté d'UTC, est refusée avant toute écriture. Une heure murale
que le fuseau répète quand l'horloge recule est lue comme sa première occurrence, et une heure qu'il saute est avancée de
l'écart ; le rapport compte les deux. Les fractions de seconde sont gardées.

Lancez-la une seule fois, pendant que rien n'écrit dans les colonnes, avant que la nouvelle version serve : une valeur
déjà en UTC bougerait encore. Une erreur de la base, un nom qui n'est pas un identifiant ou une valeur qui n'est pas une
heure murale arrête la commande avec le code 1, et la colonne en cours de conversion reste telle quelle.

## services, php, matrix

Voir [Vrais serveurs](services.md), [Les enregistrements HTTP](http-recordings.md) et
[La matrice des versions](version-matrix.md). `php` exécute une commande dans l'image Docker d'une version de PHP de
la matrice, avec le projet à `/app`, les voisins que nomment ses dépôts de chemin montés en lecture seule, et, depuis
un *worktree* git, le dépôt du *worktree* monté en lecture seule au chemin que nomme son fichier `.git` et `/app`
déclaré sûr pour git : `phil-dev php floor -- php vendor/bin/phil-dev infection --changed` s'exécute depuis un
*worktree* comme depuis la copie de travail principale.
