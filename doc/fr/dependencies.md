<!-- phil-dev source-sha256=80a8ad480652f971e19ef5d0182fa346f7016d2d31832f81f7e092f076c7b9bb -->
# Les dépendances

Ce que chaque code peut utiliser se décide par paquet, dans son propre `phil-dev.php`, à partir d'une valeur par
défaut commune. `phil-dev deptrac` génère la configuration de Deptrac à partir de ces fichiers.

## La valeur par défaut

Chaque bibliothèque et chaque couche du domaine peut utiliser, sans le demander :

- les composants et les contrats de Symfony (`Symfony\Component\…`, `Symfony\Contracts\…`) et les polyfills ;
- les interfaces PSR (`Psr\…`).

Une bibliothèque utilise un composant Symfony existant plutôt que de réinventer ce qu'il fait : un *slug* par
`symfony/string`, une date par `symfony/clock`, un fichier YAML par `symfony/yaml`. Le paquet exige quand même le
composant dans son `composer.json`, ce que vérifie l'analyse des dépendances.

Une bibliothèque ne dépend jamais d'un bundle — ni d'une classe `Symfony\Bundle\…` ni des couches d'un bundle du
monodépôt.

Le `deptrac.default` de la racine remplace la valeur par défaut pour un projet qui a sa propre règle, plus étroite.

Une classe n'est que dans une seule couche générée : une couche `Allowed…` laisse de côté ce que couvre la valeur par
défaut (`^Symfony\\.*` laisse de côté `^Symfony\\Component\\.*`), et une couche `Suggested…` ce que couvrent la
valeur par défaut et chaque `allow` — une racine qui permet `^Doctrine\\ORM\\Mapping\\.*` par défaut y garde les
attributs du mapping, hors de la couche `SuggestedDoctrineORM` d'un bundle qui suggère `doctrine/orm`, pour que les
entités de chaque domaine puissent les porter. Seule une expression qui commence par un espace de noms,
`^Vendor\\Name\\…`, est ainsi resserrée.

## Ce qui est permis à un paquet

Toute autre dépendance est listée par le paquet :

```php
return [
    'deptrac' => ['allow' => ['^League\\\\Uri\\\\.*', '^Egulias\\\\EmailValidator\\\\.*']],
];
```

Chaque expression devient une couche, `AllowedLeagueUri`, que les bibliothèques et les domaines qui la listent peuvent
voir ; tout le reste tombe dans `Forbidden`. La couche est retirée de `Forbidden` pour tous les paquets, si bien que
toute couche qui voit `Forbidden` — une application, une infrastructure, une intégration, une classe de bundle — voit
aussi chaque couche `Allowed…` : le `allow` d'un paquet ne retire jamais rien aux autres. Une expression que la valeur
par défaut couvre déjà, comme `^Psr\\Log\\.*`, ne crée aucune couche.

`Forbidden` est un collecteur `bool` : toute classe dans un espace de noms (les classes internes de PHP,
`\DateTimeImmutable` ou `Random\Randomizer`, restent dehors), sauf celles des expressions de son `must_not`, les
expressions de toutes les autres couches réunies en alternatives d'au plus 8 000 caractères. Une expression unique
grandirait à chaque paquet jusqu'à ce que PCRE ne la compile plus, vers 38 000 caractères ; celles-ci restent courtes
quel que soit le nombre de paquets de l'espace de travail.

**Ajouter une dépendance hors de la liste d'une bibliothèque est une décision à demander**, pas une ligne à ajouter en
passant : la liste est le registre de ce qui a été permis à chaque bibliothèque, et de la raison pour laquelle elle est
courte.

## Les règles par défaut

| Couche | Voit |
|---|---|
| Une bibliothèque | la valeur par défaut, ses dépendances permises, et les bibliothèques qu'elle exige |
| Le `Domain` d'un bundle | la même chose, et les domaines des bundles qu'il exige |
| L'`Application` d'un bundle | son domaine, la valeur par défaut, ses dépendances permises, `Forbidden`, et tout ce qu'il exige sauf l'infrastructure |
| L'`Infrastructure` et la classe d'un bundle | tout ce qui précède et tout ce qu'il exige, `require-dev` compris |

L'application et l'infrastructure d'un bundle intègrent Symfony, Doctrine et le reste, si bien qu'elles voient
`Forbidden`.

Un paquet remplace les règles d'une de ses couches avec `deptrac.ruleset`, et ses couches avec `deptrac.layers` ; une
règle qui nomme une couche qui n'existe pas est abandonnée. Deux paquets ne peuvent pas déclarer la même couche.

## Les intégrations facultatives

Un bundle fonctionne souvent avec un paquet qu'il n'exige pas : il le liste sous `suggest` dans son `composer.json` et
n'enregistre ce qui l'utilise que lorsque l'application l'a installé. Le code qui touche un tel paquet vit dans
`src/Integration/<Package>/`, et nulle part ailleurs :

```text
src/
├── Domain/
├── Application/
├── Infrastructure/
├── Integration/
│   └── Outbox/
│       └── OutboxIndexingListener.php
└── ExampleBundle.php
```

Un bundle qui a un dossier `Integration` dans l'un de ses espaces de noms reçoit une cinquième couche,
`<Name>Integration`, et ses paquets suggérés sont mis hors de portée du reste de son code :

| Couche | Voit |
|---|---|
| L'`Integration` d'un bundle | tout ce que voit son infrastructure, son infrastructure, et les paquets qu'il suggère |
| La classe du bundle | tout ce qui précède, son intégration et les paquets qu'il suggère |
| Son `Domain`, son `Application` et son `Infrastructure` | ni l'intégration ni les paquets qu'il suggère, pas même ceux de `require-dev` |
| Un paquet qui exige le bundle et exige un paquet qu'il intègre | cette intégration, depuis son infrastructure, son intégration et sa classe de bundle |
| Un paquet qui exige le bundle et ne fait que suggérer un paquet qu'il intègre | cette intégration, depuis son intégration et sa classe de bundle ; depuis son infrastructure aussi quand il n'a pas d'intégration |
| Tout autre paquet | jamais cette intégration |

Un paquet qu'intègre le bundle est un paquet qu'il suggère sans l'exiger. La visibilité suit les dépendances que les
deux déclarent, sans liste à tenir : l'intégration `Infrastructure/Doctrine` d'un bundle qui suggère `doctrine/dbal`
contient un type de base que les bundles qui l'exigent, avec DBAL, étendent, et un paquet qui ne déclare ni l'un ni
l'autre n'y touche jamais. `require-dev` ne compte pas.

La classe du bundle fait le branchement : elle vérifie que le paquet est installé avec `class_exists(Outbox::class)`
et enregistre alors les classes de l'intégration. Chaque classe est nommée par `::class`, jamais par une chaîne :
PHPStan vérifie le nom, l'IDE le renomme, et le `StringClassNameToClassConstantRector` de Rector n'a besoin d'aucune
exception.

Ce qui compte comme un paquet suggéré :

- un paquet de l'espace de travail — un membre du monodépôt, ou un paquet installé qui livre un `phil-dev.php` — est vu
  par ses propres couches ;
- tout autre paquet est lu dans le `vendor/<name>/composer.json` de la racine : chacun de ses espaces de noms PSR-4
  devient une couche, `Suggested` suivi de l'espace de noms sans barres obliques inverses (`Loupe\Loupe` →
  `SuggestedLoupeLoupe`), retirée de `Forbidden` ; chaque autre couche qui voit `Forbidden` la voit aussi. Un paquet
  qui n'est pas installé n'a aucune couche : installez-le dans `require-dev` pour que les tests et la vérification
  l'atteignent ;
- un paquet que le bundle exige aussi, et un espace de noms que la valeur par défaut ou un `allow` couvre déjà — un
  composant Symfony, une interface PSR — restent là où ils sont.

Le manifeste décide à la place du dossier :

```php
return [
    // true: the layer exists before the first integration is written; false: not yet, while the code moves there.
    'deptrac' => ['integrations' => true],
];
```

Un bundle dont les intégrations se trouvent déjà dans ses couches de code liste plutôt leurs dossiers, relatifs à son
espace de noms :

```php
return [
    'deptrac' => ['integrations' => ['Infrastructure/Doctrine', 'Infrastructure/HttpKernel', 'Infrastructure/Serializer']],
];
```

La couche `<Name>Integration` regroupe alors ces dossiers, et chacun est retiré de la couche où il se trouve :
`Infrastructure/Doctrine/` appartient à l'intégration, `Infrastructure/Messenger/` reste dans l'infrastructure, et les
règles du tableau ci-dessus s'appliquent sans changement. `true` vaut `['Integration']`, `false` et une liste vide
aucune intégration. Chaque dossier est fait de noms d'espaces de noms PHP séparés par des barres obliques ; tout le
reste — une barre oblique au début ou à la fin, `..`, une barre oblique inverse — est refusé.

Un paquet dont `deptrac.layers` déclare les couches, et une bibliothèque, n'ont aucune couche d'intégration. Une règle
de la classe du bundle ou de l'intégration que `deptrac.ruleset` remplace, et qui nomme `Forbidden`, voit encore les
paquets que le bundle suggère.

L'analyse des dépendances voit le même code : le paquet d'une intégration est suggéré et installé en développement
seulement, ce qu'accepte son `composer-dependency-analyser.php` pour chaque dossier d'intégration et pour la classe du
bundle :

```php
->ignoreErrorsOnPath(__DIR__.'/src/Integration', [ErrorType::DEV_DEPENDENCY_IN_PROD])
->ignoreErrorsOnPackages(['phil/outbox'], [ErrorType::DEV_DEPENDENCY_IN_PROD])
```
