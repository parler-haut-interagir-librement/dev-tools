<!-- phil-dev source-sha256=af11d8cf66f8610fdde8c0c8528eccc813fca58d563d9a9b814677fba8880e51 -->
# Le squelette d'un paquet

`phil-dev new <vendor/name> [--bundle] [--planned]` écrit l'ensemble de fichiers qu'a chaque paquet, à partir des
gabarits de `resources/skeleton/`, sur le modèle des paquets PHIL et Tilttek.

| Fichier | Bibliothèque | Bundle |
|---|---|---|
| `README.md` | le badge OpenSSF Scorecard de son dépôt scindé, l'index de `doc/`, Status, Quick start, Requirements, Contributing, License | la même chose, avec la configuration du bundle |
| `CHANGELOG.md` | une seule section « Added » | une seule section « Added » |
| `CODE_OF_CONDUCT.md`, `CONTRIBUTING.md`, `SECURITY.md`, `LICENSE` | la formulation de l'éditeur | la formulation de l'éditeur |
| `composer.json` | `library`, `"php": ">=` le plancher | `symfony-bundle`, avec `symfony/config` et `symfony/dependency-injection` au plancher |
| `composer-dependency-analyser.php`, `phil-dev.php` | oui | oui |
| `doc/` | installation, points d'extension, tests, référence | la même chose, et la configuration |
| `README.fr.md`, `doc/fr/` | le miroir français du README et de `doc/`, estampillé de son anglais | la même chose |
| `CHANGELOG.fr.md`, `CODE_OF_CONDUCT.fr.md`, `CONTRIBUTING.fr.md`, `SECURITY.fr.md` | le jumeau français de chacun, à côté de lui, estampillé de son anglais et lié dans les deux sens | la même chose |
| `src/`, `tests/Unit/` | vides | la classe du bundle sur `AbstractBundle` et son test |

Les versions viennent du plancher de la [matrice des versions](version-matrix.md), et les contraintes permettent la
suivante. Le `composer.json` fixe `config.policy.advisories.block`, avec lequel Composer garde hors d'une installation
chaque version visée par un avis de sécurité (voir
[Les vérifications de sécurité](security.md#les-avis-de-sécurité)), et est écrit normalisé, comme le veut la porte
`deps:normalize`. Le `phil-dev.php` n'écrit aucun `docs.translations` : le miroir français est indicatif jusqu'à ce que
le paquet soit public, puis bloquant (voir
[Les portes de qualité](quality-gates.md#pendant-que-les-paquets-existants-rattrapent-leur-retard)).

`--title` fixe le titre du README et de son miroir, le nom du paquet par défaut ; `--description-fr` la description
française, l'anglaise par défaut. `--requires=phil/geo,tilttek/dice` ajoute ces paquets à `require`, en `^0.1@dev` à
moins qu'une contrainte suive un deux-points, et les nomme dans `composer-dependency-analyser.php` comme inutilisés
jusqu'à ce que le code les utilise. `--dir` nomme le dossier, relatif à la racine ; il ne sort jamais de la racine,
ni par `..`, ni par un chemin absolu, ni par un lien symbolique (voir [Les commandes](commands.md#new)).

## Un paquet prévu

`phil-dev new <vendor/name> --planned --description="…"` écrit un paquet en cours d'écriture, qui incube avec les
autres membres jusqu'à ce que son code soit là :

| Fichier | Ce que change `--planned` |
|---|---|
| `phil-dev.php` | `'status' => 'planned'`, que lisent `--skip-planned` et `PHIL_DEV_SKIP_PLANNED=1` ; voir [Configuration](configuration.md#les-paquets-prévus). |
| `README.md`, `README.fr.md` | La première phrase de la description en gras, puis « Being written », toute la description de ce que fera le paquet, et une ligne de Status pour ce code. |
| `doc/reference.md`, `doc/fr/reference.md` | Pour une bibliothèque : le paquet est en cours d'écriture et n'a encore aucun type public. |
| `composer.json` | La première phrase de la description comme sa `description`. |
| `CHANGELOG.md` | Une première entrée « Added » : la description de ce que fera le paquet, pendant que son code s'écrit. |
| `tests/Unit/` | Pour une bibliothèque, `PackageTest`, le test de fumée qui vérifie que son espace de noms est chargé automatiquement depuis `src/` ; pour un bundle, le test de sa classe de bundle est son test de fumée. |

Le paquet passe les vérifications de la documentation, celles des traductions et ses propres tests tel qu'il est
écrit, et les vérifications des traductions restent indicatives pendant que sa documentation française rattrape son
retard. Une fois son code là, sa ligne `status` s'en va, et son README et son CHANGELOG décrivent le code au lieu du
plan.

## La formulation

La documentation est en anglais, avec son miroir français dans `README.fr.md` et `doc/fr/`, qui suit
[le glossaire](../fr-glossary.md) ; un changement de l'anglais met le français à jour dans le même commit. Un paquet ne
nomme jamais un site qui l'utilise, ni l'application pour laquelle il a d'abord été écrit : ce qui est propre à une
application relève de la configuration. Le titulaire de la licence est « Philippe Gamache, doing business as
Le Gnome Archiviste; a Parler Haut Interagir Librement project » pour `phil/*`, et « …; a Tilttek project » pour
`tilttek/*`, dont le guide de contribution dit qu'il suit les règles des paquets PHIL dans leur monodépôt.

## Le CHANGELOG

Jusqu'au lancement public du produit — jusqu'à ce que les paquets soient scindés vers leurs dépôts publics —, un
CHANGELOG garde une seule section « Added », ordonnée du cœur vers les intégrations, qui décrit l'état actuel : un
changement est intégré à l'entrée qu'il change, jamais écrit comme « Changed » ou « Fixed ». Une fois un paquet public,
son `phil-dev.php` fixe `'docs' => ['public' => true]` et les sections habituelles suivent. Un CHANGELOG qui date déjà
une version, comme `## [8.2.0] - 2026-11-29` dans un gabarit publié ou `## [0.1.0-alpha] - 2026-11-29`, a été publié :
les sections habituelles y suivent aussi, sans ce réglage.

## Les vérifications de la documentation

`phil-dev check-docs` vérifie, dans chaque paquet :

- l'ensemble des fichiers : `README.md`, `CHANGELOG.md`, `CODE_OF_CONDUCT.md`, `CONTRIBUTING.md`, `LICENSE`,
  `SECURITY.md`, `composer-dependency-analyser.php`, `doc/extension-points.md`, les dossiers `doc/` et `tests/`, et
  `src/` quand l'`autoload` de `composer.json` déclare du code — un espace de noms PSR-4 ou PSR-0, une `classmap` ou un
  fichier : un paquet de données, dont l'`autoload` n'en déclare aucun, s'en passe ;
- chaque lien relatif des fichiers Markdown, hors des blocs de code et des extraits de code ;
- que chaque ligne de tableau a autant de cellules que son en-tête, une barre verticale échappée `\|` n'étant pas un
  séparateur, et que les paires de `**` s'équilibrent dans chaque paragraphe, extraits de code laissés de côté — une
  suite d'accents graves ne se ferme que sur une suite d'autant d'accents graves, comme en CommonMark ;
- qu'aucun extrait de code d'une ligne de tableau — une ligne qui commence et se termine par `|` — ne contient une
  barre verticale sans barre oblique inverse devant : sur GitHub comme dans phil/markup, `` `a|b` `` coupe la cellule,
  et s'écrit `` `a\|b` `` ;
- que le README liste chaque document anglais de `doc/` et a les sections Documentation, Requirements, Contributing et
  License, et que `README.fr.md`, quand il y en a un, liste chaque document de `doc/fr/` ;
- la règle du CHANGELOG ci-dessus ;
- la formulation du titulaire de la licence de l'éditeur, dans `LICENSE` et le README ;
- les termes qu'aucun paquet ne nomme : les expressions régulières du `docs.forbidden` de la racine, et `--forbid`.

Le squelette les passe tel qu'il est écrit, ainsi que celles de `phil-dev check-translations` : voir
[Les portes de qualité](quality-gates.md#le-miroir-français-de-la-documentation).
