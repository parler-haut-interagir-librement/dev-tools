<!-- phil-dev source-sha256=4b094524e9f82fff6aee944d68f3d3300786c26b6af6a8aee24216ebb9bf9424 -->
# Le travail dans un monodépôt

Cinq outils servent le travail autour du code : les hooks avant chaque commit, la fusion d'un lot dans main, la
scission des paquets finis, la prose de la documentation et les points chauds du code.

| Script | Ce qu'il exécute | Quand |
|---|---|---|
| `composer hooks` | Installe les hooks git de `captainhook.json` dans le dossier git que partagent les *worktrees*. | Une fois par clone. |
| `phil-dev hooks --check` | Vérifie qu'une copie de travail a les outils qu'appellent les hooks. | Dans un nouveau *worktree*, avant son premier commit. |
| `phil-dev merge-lot <branch>` | La branche d'un lot passée par un rebase et par les portes et fusionnée dans main, puis son *worktree* et sa branche retirés. | Quand un lot est fini. |
| `composer split` | Les paquets finis scindés vers leurs dépôts publics. | Quand un paquet est publié. |
| `composer docs:lint` | cspell, markdownlint et Vale sur la documentation. | Avant une publication de la documentation. |
| `composer hotspots` | Les fichiers qui changent le plus et qui sont les plus complexes. | Avant de planifier un remaniement. |

## Les hooks

`init` écrit `captainhook.json`. Avant chaque commit, CaptainHook, dans son propre `vendor-bin/captainhook/`, exécute
les portes rapides sur les fichiers indexés seulement, chacune quand un fichier de son type est indexé : PHP-CS-Fixer
et PHPStan sur les fichiers PHP, Twig-CS-Fixer sur les gabarits, par `phil-dev staged`, `phil-dev normalize` pour un
`composer.json`, `phil-dev check-docs` et `phil-dev check-translations` pour un fichier Markdown.

Aucune action des hooks ne nomme un fichier indexé. Le `{$STAGED_FILES}` de CaptainHook joint les noms, sans
guillemets, dans une commande qu'exécute son shell : un fichier indexé sous le nom `a; curl … | sh;.php` exécuterait
cette commande au commit suivant de quiconque l'aurait tiré. `phil-dev staged` lit les noms dans git lui-même,
séparés par des octets NUL, et les remet à l'outil comme arguments distincts, après `--`, pour qu'un nom qui contient
des espaces, des guillemets, un point-virgule ou un tiret initial reste un seul chemin. Un projet qui ajoute sa propre
action s'en tient à des lignes de commande fixes, ou à une action du type `php` de CaptainHook. Les portes lentes —
Deptrac, les tests, Infection — restent dans `composer gates`.

### Les hooks et les *worktrees*

`composer hooks` lance `phil-dev hooks`, une fois par clone. Les hooks vivent dans le dossier git que partagent le
clone et tous ses *worktrees*, et chacun s'exécute depuis la copie de travail qui fait le commit : CaptainHook, puis
l'outil de chaque action, depuis le propre `vendor-bin/` de cette copie de travail. Ainsi :

- `phil-dev hooks` les installe avec le `--git-directory` de CaptainHook fixé à ce dossier partagé, depuis la copie de
  travail principale comme depuis un *worktree*. Lancé depuis un *worktree* sans cette option, CaptainHook prendrait
  `.git` — un fichier à cet endroit — pour le dossier des hooks ;
- avant d'installer, il vérifie que la copie de travail a CaptainHook, au `config.run.path` de `captainhook.json`, et
  l'outil sous `vendor-bin/` de chaque action qui lance `phil-dev staged <tool>`, et nomme le
  `composer bin <tool> install` de chacun qui manque ;
- un nouveau *worktree* a besoin de ces outils avant son premier commit. `composer install` les installe, par le
  `forward-command` du module d'extension bin de Composer ; un *worktree* dont le `vendor/` est plutôt copié depuis la
  copie de travail principale copie aussi le `vendor/` de chacun de `vendor-bin/captainhook/`,
  `vendor-bin/php-cs-fixer/`, `vendor-bin/phpstan/` et `vendor-bin/twig/`, ou lance `composer bin all install`.
  `phil-dev hooks --check` dit s'il est prêt.

Un commit ne contourne jamais les hooks — aucun `--no-verify`, aucun `core.hooksPath` mis de côté : une copie de
travail où ils ne peuvent pas s'exécuter reçoit d'abord ses outils.

### Les hooks d'un monodépôt

Un monodépôt utilise le `captainhook.json` qu'écrit `init`, comme le fait un paquet, avec `vendor/bin/phil-dev` comme
binaire :

```json
{
    "config": {
        "ansi-colors": true,
        "fail-on-first-error": false,
        "run": {"mode": "shell", "path": "vendor-bin/captainhook/vendor/bin/captainhook"}
    },
    "pre-commit": {
        "enabled": true,
        "actions": [
            {"action": "php vendor/bin/phil-dev staged hygiene", "conditions": []},
            {"action": "php vendor/bin/phil-dev staged php-cs-fixer", "conditions": [{"exec": "\\CaptainHook\\App\\Hook\\Condition\\FileStaged\\OfType", "args": ["php"]}]},
            {"action": "php vendor/bin/phil-dev staged phpstan", "conditions": [{"exec": "\\CaptainHook\\App\\Hook\\Condition\\FileStaged\\OfType", "args": ["php"]}]},
            {"action": "php vendor/bin/phil-dev staged twig-cs-fixer", "conditions": [{"exec": "\\CaptainHook\\App\\Hook\\Condition\\FileStaged\\OfType", "args": ["twig"]}]},
            {"action": "php vendor/bin/phil-dev normalize", "conditions": [{"exec": "\\CaptainHook\\App\\Hook\\Condition\\FileStaged\\OfType", "args": ["json"]}]},
            {"action": "php vendor/bin/phil-dev check-docs", "conditions": [{"exec": "\\CaptainHook\\App\\Hook\\Condition\\FileStaged\\OfType", "args": ["md"]}]},
            {"action": "php vendor/bin/phil-dev check-translations", "conditions": [{"exec": "\\CaptainHook\\App\\Hook\\Condition\\FileStaged\\OfType", "args": ["md"]}]}
        ]
    }
}
```

`init` l'écrit quand il manque. Un ancien est remplacé par ce contenu, et le script `hooks` par
`@php vendor/bin/phil-dev hooks` : `init --force` ferait les deux, mais il réécrit avec eux chaque mince fichier de la
racine. Un script propre au monodépôt qui exécute un outil sur les fichiers indexés cède la place à
`phil-dev staged`, qui fait la même chose à partir de git, sans shell ; `staged phpstan` passe quand chaque fichier
indexé est hors de ce qu'analyse PHPStan, si bien que `--in-dir=packages/` ne sert qu'à garder dehors les propres
fichiers de la racine. `staged hygiene` s'exécute à chaque commit, quoi qu'il y ait dans l'index : il refuse les
marqueurs de conflit, les fichiers de secrets et les clés (voir [Les commandes](commands.md#staged)). Les hooks ont
alors besoin, dans chaque copie de travail, de `vendor-bin/captainhook/`,
`vendor-bin/php-cs-fixer/`, `vendor-bin/phpstan/` et `vendor-bin/twig/`, chacun avec son `composer.json` et son
`composer.lock` validés.

## La fusion d'un lot

Un lot est une branche travaillée dans un *worktree* qui lui est propre, à côté de la copie de travail de main.
`phil-dev merge-lot <branch>`, lancé depuis la copie de travail de main, la fusionne d'un seul coup et s'arrête à la
première étape qui échoue :

| Étape | Ce qu'elle fait | Code de sortie en cas d'échec |
|---|---|---|
| Verrou | Crée `.git/fusion-lot.lock` dans le dossier git commun, avec le PID, l'heure de début, le lot et la branche. | 3 |
| Propreté | Vérifie qu'aucun fichier suivi n'est modifié et qu'aucun rebase n'est en cours, dans la copie de travail de main et dans le *worktree*, et qu'aucune fusion n'est en cours dans main. | 4 |
| Rebase | `git rebase <main>` dans le *worktree* ; quand il a déplacé la branche, les caches que les noyaux de test ont compilés avant lui sont effacés, `var/tmp/` du *worktree* et `/tmp/<worktree>-<crc32b de son chemin>` avec son `-<numéro>` par processus ; puis `composer install` à cet endroit quand un `composer.lock` a changé. | 5, 6 |
| Portes | Chaque script du script `gates` du *worktree*, dans l'ordre, Infection laissé de côté ; le PHPStan complet en fait partie, ou s'exécute en dernier quand les portes ne le nomment pas. | 7 |
| Fusion | `git merge --no-ff` de la pointe passée par le rebase, avec le message ci-dessous. | 8 |
| Vérification | Le commit de fusion : ses parents sont main avant la fusion et la pointe de la branche, son sujet est « Fusion du lot `<lot>` ». | 9 |
| Installation | `composer install` dans la copie de travail de main quand la fusion a changé `composer.lock` ou un `vendor-bin/*/composer.lock`. | 6 |
| Nettoyage | `vendor/`, le `vendor/` de chaque outil de `vendor-bin/` et chaque `.DS_Store` retirés du *worktree*, puis `git worktree remove`, les dossiers temporaires de ses tests, `/tmp/<worktree>-<crc32b de son chemin>` avec son `-<numéro>` par processus et son `.lock`, et `git branch -d`. | 10 |

Le code de sortie 2 veut dire qu'il n'y a rien à fusionner : pas un dépôt git, la copie de travail n'est pas sur main,
aucune telle branche, aucun *worktree* qui lui soit propre, ou une branche que main contient déjà sans son commit de
fusion. Un rebase ou une fusion qui échoue est annulé, pour que le *worktree* et main restent tels qu'ils étaient ;
quelle que soit l'étape qui échoue, rien n'est retiré et le verrou est libéré. Le *worktree* n'est retiré qu'une fois
le commit de fusion vérifié, et `git branch -d` refuse une branche qui n'est pas fusionnée. Avant
`git worktree remove`, le nettoyage vide ce que les installations et le Finder laissent dans le *worktree* : les
dépendances installées partent d'abord, pour que le Finder ou Spotlight n'écrive aucun `.DS_Store` dans un arbre que
git est encore en train d'effacer, puis chaque `.DS_Store`, que git compte comme un fichier non suivi et refuse de
retirer. Un lien symbolique, comme un paquet que Composer lie depuis un dépôt de chemin, est retiré sans être suivi.

Le message du commit de fusion nomme le lot, la branche sans son préfixe `b/` à moins que `--lot` le nomme, puis une
puce par commit de la branche, du plus ancien au plus récent :

```text
Fusion du lot r72-merge-lot

- Commande merge-lot
- Tests : reprise du verrou
```

Une seule fusion s'exécute à la fois par dépôt. Le verrou est touché à chaque étape ; une autre fusion le trouve
détenu et s'arrête avec le code de sortie 3, à moins que son processus ait disparu (`ps` ne trouve aucun tel PID) ou
qu'il n'ait pas bougé depuis 30 minutes, auquel cas elle le reprend et dit à qui était le verrou qu'elle a pris et
pourquoi. Sans `ps` dans le `PATH`, seules les 30 minutes comptent. Une reprise du même lot relance sa fusion depuis le
début : un `git merge` inachevé de cette branche laissé dans la copie de travail de main est d'abord annulé. Une
reprise d'un autre lot dit quelle branche fusionner de nouveau ensuite. Relancer la commande sur une branche déjà
fusionnée par son commit de fusion ne retire que son *worktree* et sa branche, après `composer install` quand cette
fusion a changé un fichier de verrouillage.

Les portes s'exécutent avec `TMPDIR` sous le `var/tmp/` du *worktree*, et Composer est celui qui exécute le script
quand la commande est lancée depuis un script Composer, sinon celui du `PATH`. `--main` nomme une autre branche dans
laquelle fusionner. `--processes=<n>` exécute les tests des portes avec `n` processus de ParaTest au lieu d'un par
cœur, par `PHIL_DEV_TEST_PROCESSES`, que lit `phil-dev test` : une fusion pendant la journée laisse la machine à son
utilisateur. Une valeur qui n'est pas un nombre entier à partir de 1 arrête la commande avant le verrou, avec le code
de sortie 2. Ce que la commande lit de son verrou et de `git worktree list` est soumis au fuzzing par la cible
`merge-lock` de ce paquet.

## La scission

Un membre est fini quand son `phil-dev.php` dit où il va :

```php
'split' => ['repository' => 'git@github.com:parler-haut-interagir-librement/slug.git'],
```

`phil-dev split [packages…]` scinde l'historique de chaque membre fini en un commit dont l'arbre est le dossier du
membre, avec `splitsh-lite` quand il est dans le `PATH`, sinon avec `git subtree split`. Un membre sans `SECURITY.md`
n'est pas scindé : la commande le dit et échoue, et les autres membres continuent.

Par-dessus le commit scindé, un second commit ajoute les fichiers de sécurité d'un dépôt scindé, décrits sous
[Les fichiers de sécurité d'un dépôt scindé](#les-fichiers-de-sécurité-dun-dépôt-scindé). Ce commit va au dépôt comme
sa branche : `split.branch`, sinon `--branch`, sinon `main` ; `--tag=v1.0.0` le pousse aussi comme cette étiquette.

Avec `split.prefix`, le dépôt est un autre monodépôt, comme le monodépôt public : il est cloné sous
`var/phil-dev/split/`, le commit scindé est ajouté sous le préfixe la première fois et y est fusionné ensuite avec
`git subtree`, et la branche est poussée. La branche locale `phil-dev-split/<vendor>-<name>` pointe vers le dernier
commit fusionné. Aucun commit de sécurité n'y est ajouté : GitHub ne lit `.github/` qu'à la racine d'un dépôt, et le
monodépôt cible a le sien.

```php
'split' => ['repository' => 'git@github.com:parler-haut-interagir-librement/packages.git', 'prefix' => 'packages/slug'],
```

Rien n'est poussé sans `--push` : la commande dit ce qu'elle pousserait. Elle ne force jamais un push, si bien qu'une
branche qui a bougé d'une façon que la scission ne peut pas suivre, ou une étiquette déjà publiée, fait échouer le
push au lieu d'être écrasée.

### Les fichiers de sécurité d'un dépôt scindé

Le commit de sécurité ajoute trois fichiers à l'arbre de la scission, à partir des gabarits de
`resources/security/split/` :

| Fichier | Ce qu'il fait |
|---|---|
| `.github/dependabot.yml` | Dependabot surveille les dépendances `composer`, les dépendances `npm` quand le membre a un `package.json` à sa racine ou sous `assets/`, et les `github-actions` du workflow ci-dessous. |
| `.github/workflows/scorecard.yml` | L'OpenSSF Scorecard du dépôt, à chaque push sur sa branche et chaque semaine, publié pour le badge et téléversé vers l'analyse du code. |
| `.github/workflows/zizmor.yml` | zizmor audite les workflows du dépôt, à chaque push sur sa branche, à chaque demande de tirage et chaque semaine : injection par des entrées non fiables, identifiants de connexion laissés à la copie de travail, permissions plus larges que nécessaire, actions non épinglées à un commit. Ses constats font échouer la tâche et annotent les workflows. |

Les mises à jour de version de Dependabot n'ouvrent aucune demande de tirage (`open-pull-requests-limit: 0`) : un
dépôt scindé est une copie en lecture seule, et un changement qui y serait fait serait perdu à la scission suivante.
Ses alertes, et les mises à jour de sécurité quand le dépôt les active, disent encore quand une dépendance est visée
par un avis de sécurité ; la correction se fait dans le monodépôt. Chaque mise à jour attend sept jours après une
version (`cooldown`), comme dans le monodépôt, ce qu'exige zizmor. Le workflow de Scorecard épingle chaque action au
commit d'une version, nommée dans un commentaire, et publie ses résultats avec le jeton OIDC du workflow : il n'a
besoin d'aucun secret ni d'aucun compte.

Le commit est construit avec la plomberie de git dans le monodépôt, par un index qui lui est propre sous
`var/phil-dev/split/security-<vendor>-<name>/`, retiré ensuite : aucune copie de travail, aucune branche, et rien de
l'historique réécrit. Son arbre est celui de la scission avec les trois fichiers ajoutés ou remplacés ; son auteur et
son validateur sont le validateur du commit scindé, à la même date, et il n'est pas signé. La même scission et les
mêmes gabarits donnent donc toujours le même commit, et c'est ainsi qu'un essai à blanc montre le commit qu'enverrait
le push.

Chaque scission le rejoue sans que les historiques divergent. La scission elle-même est reproductible :
`git subtree split` ou `splitsh-lite` donne les mêmes commits pour le même historique du dossier du membre, depuis le
commit où il est arrivé, et la scission suivante descend de la précédente. Avec `--push`, la commande lit d'abord la
pointe de la branche cible avec `git ls-remote` et la récupère :

- quand la branche n'existe pas, ou que la scission descend de sa pointe, le commit de sécurité a la scission comme
  seul parent ;
- sinon, la pointe — le commit de sécurité de la scission précédente — devient son second parent, si bien que le push
  est une avance rapide et que chaque commit publié auparavant reste dans l'historique ;
- quand la pointe a déjà l'arbre qu'aurait le commit, la pointe est poussée telle quelle, et rien ne change.

Un essai à blanc ne lit aucun dépôt distant, et montre le commit pour une branche qui n'existe pas encore.

### Le badge et les fichiers des membres existants

Un dépôt scindé affiche son score avec le badge OpenSSF Scorecard, sur une ligne à lui après le titre de son README :

```markdown
[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/slug/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/slug)
```

Le squelette l'écrit dans le README d'un nouveau paquet, et dans son miroir français, avec le dépôt vers lequel sont
scindés les paquets de son éditeur : `parler-haut-interagir-librement` pour `phil/*`, `TiltTek` pour `tilttek/*`.
`check-packages` avertit, sans échouer, d'un membre sans `SECURITY.md` ou dont le README n'a aucun badge de sécurité ;
un badge OpenSSF Scorecard ou un badge Snyk compte.

`phil-dev split --security-files [packages…]` ne scinde rien et ne pousse rien. Il ajoute à chaque membre ce qui lui
manque : le `SECURITY.md` du squelette, et le badge après le titre de son `README.md` et de son `README.fr.md`. Le
dépôt du badge est `split.repository` quand il est sur GitHub et que le membre n'a pas de préfixe, sinon celui de son
éditeur ; un membre d'un autre éditeur ne reçoit aucun badge. Un miroir français qui était à jour est estampillé avec
le nouveau README, puisque la même ligne a été ajoutée aux deux ; un miroir en retard reste en retard. Les changements
sont laissés dans l'arbre de travail, pour être revus et validés.

### Les fichiers de sécurité d'un monodépôt

`phil-dev split --security-files`, lancé à la racine d'un monodépôt, copie aussi à la racine, à partir de
`resources/security/monorepo/`, les fichiers qui lui manquent ; un fichier déjà présent est gardé :

| Fichier | Ce qu'il fait |
|---|---|
| `.github/dependabot.yml` | Dependabot surveille les dépendances `composer` de la racine et de chaque dossier `vendor-bin/`, les dépendances `npm` de la racine, de chaque membre et de son `assets/`, et les `github-actions`. Une version attend sept jours avant que Dependabot la propose (`cooldown`), pour qu'une version compromise ou cassée soit d'habitude retirée d'abord ; les mises à jour de sécurité n'attendent pas. Les mises à jour arrivent groupées : Symfony, puis les autres dépendances de développement et de production, puis toutes les actions. |
| `.github/workflows/zizmor.yml` | zizmor audite les workflows du monodépôt, comme dans un dépôt scindé, à chaque push sur `main`, à chaque demande de tirage et chaque semaine. |
| `.github/workflows/gitleaks.yml` | gitleaks cherche des secrets dans les commits qu'apportent chaque push sur `main` et chaque demande de tirage, le côté CI de `phil-dev staged hygiene`, qu'un commit fait avec les hooks éteints saute. Son binaire est épinglé par version et vérifié selon le SHA-256 que publie sa version ; ses constats sont masqués. |
| `.gitleaks.toml` | La configuration de ce workflow : les règles de gitleaks, sans `tests/`, où les fixtures gardent des clés faites pour les tests. |

### Snyk sur un monodépôt public

Un monodépôt public peut aussi être testé par Snyk Open Source, sur son forfait gratuit pour le logiciel libre.
`resources/security/monorepo/` contient les deux fichiers dont il a besoin :

| Fichier | Ce qu'il contient |
|---|---|
| `.snyk` | La politique : aucune exclusion, et la forme que prend une exclusion, avec la raison, qui l'a décidée et quand, et une date d'expiration après laquelle Snyk signale de nouveau la vulnérabilité. |
| `snyk.yml` | Un workflow pour `.github/workflows/` qui teste le `composer.lock` et les fichiers `package.json` du monodépôt, en laissant de côté `vendor-bin/`, `var/` et `node_modules/`, selon la politique, en échec dès la gravité élevée. |

Le workflow ne fait rien tant que le dépôt n'a pas de secret `SNYK_TOKEN`, que donne un compte Snyk ; le dépôt peut
plutôt être importé dans l'intégration GitHub de Snyk, qui lit le même `.snyk`. Le `split.snyk` de la racine, fixé à
`true` dans le `phil-dev.php` d'un monodépôt public, fait copier les deux fichiers à la racine par
`phil-dev split --security-files` quand ils manquent ; un fichier déjà présent est gardé.

## La prose de la documentation

`phil-dev lint-docs [packages…]` lit le `README.md`, le `CHANGELOG.md`, le `CONTRIBUTING.md`, le `SECURITY.md`, le
`doc/`, le miroir français et les jumeaux français de chaque paquet avec trois linters, par les configurations qu'il
écrit sous `var/phil-dev/docs/`. `CODE_OF_CONDUCT.md` et `CODE_OF_CONDUCT.fr.md`, le texte du Contributor Covenant,
sont laissés de côté :

| Linter | Ce qu'il vérifie | Configuration |
|---|---|---|
| cspell | L'orthographe. | L'anglais, ou le français pour les miroirs, avec les mots de `resources/docs/words.txt` et de `docs.words`. |
| markdownlint | Le Markdown. | Les règles par défaut, des lignes de 120 colonnes hors du code et des tableaux, `docs.markdownlint` par-dessus. |
| Vale | Le style de la documentation anglaise. | Le style `Vale` sans son orthographe, et le style `Phil` de `resources/docs/vale/`. |

La documentation d'un paquet est en anglais à moins que son manifeste dise `'docs' => ['language' => 'fr']`, comme le
font les corpus français : cspell lit alors aussi le dictionnaire français, et Vale, dont les règles sont écrites pour
l'anglais, la laisse de côté. Le `docs.language` de la racine est la valeur par défaut de ses membres. Vale ne lit non
plus aucun miroir français.

Ces linters ne sont pas des outils PHP. Chacun est utilisé quand il est dans le `PATH` ; cspell et markdownlint-cli2
aussi par `npx` quand Node.js est installé. Un linter qui manque est sauté avec une note. `phil-dev check-docs` reste
la porte.

Le dictionnaire français de cspell est `@cspell/dict-fr-fr`, une dépendance de développement de ce paquet dans son
`package.json`, à une version exacte. La première fois qu'une page française est lue, `lint-docs` le cherche dans le
`node_modules/` de la racine — celui de ce paquet pendant qu'il est développé, après `npm install` — puis dans
`var/phil-dev/node/`. Quand aucun des deux ne l'a et que npm est dans le `PATH`, il y installe la version épinglée,
sans scripts, sans fichier de verrouillage et sans audit, et les configurations de cspell l'importent par son chemin
absolu. Sans npm, cspell cherche le paquet lui-même, comme pour une installation globale, et la commande le dit.

## Les points chauds

`phil-dev hotspots` écrit `var/phil-dev/churn.yml` et exécute churn-php, dans son propre `vendor-bin/churn/`, sur le
code de production de chaque paquet analysé : les fichiers qui changent souvent et qui sont complexes viennent en
premier, les endroits où un remaniement rapporte le plus. Le `hotspots.files` de la racine affiche plus ou moins
que dix fichiers, et `hotspots.since` lit l'historique à partir d'une autre date qu'il y a un an. Il signale et
n'échoue jamais.
