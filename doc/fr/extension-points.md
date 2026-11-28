<!-- phil-dev source-sha256=18d6bfd767ac9b12f7bc60499a4e084655e061eb0b1be4e60eb79068964b8517 -->
# Points d'extension

`phil/dev-tools` en est à `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Changer les exceptions d'un paquet | Écrivez-les dans son `phil-dev.php` ; voir [Configuration](configuration.md) |
| Ajouter une règle propre au projet | Passez des règles à la fermeture du mince fichier, ou ajoutez-les sous `cs.rules`, `arkitect.rules` ou `deptrac.configs` |
| Restreindre les dépendances par défaut | Fixez le `deptrac.default` de la racine ; voir [Dépendances](dependencies.md) |
| Exécuter sur d'autres versions | Modifiez `config/matrix.json` ; voir [La matrice des versions](version-matrix.md) |
| Exécuter un processus autrement | Implémentez `ProcessRunner` et passez-le à `Phil\DevTools\Console\Application` |
| Lire l'espace de travail | Utilisez `Workspace::load()` et `Tooling`, qu'utilisent les configurations communes |
| Désactiver une porte | Fixez `gates.<name>` à `false` dans le `phil-dev.php` de la racine ; voir [Les portes de qualité](quality-gates.md) |
| Soumettre un analyseur au fuzzing, mesurer un *worker* | Déclarez `fuzz.targets` ou `bench.worker` dans le `phil-dev.php` du paquet ; voir [Les vérifications de sécurité](security.md) et [Les bancs d'essai](benchmarks.md) |
| Changer ce qu'exécutent les tâches Castor communes | Définissez `PHIL_CASTOR` avant de les importer ; voir [Les tâches Castor](castor.md#les-réglages) |
| Demander des routes à paramètres dans le test de fumée | Renvoyez des jeux de paramètres de `smokeRouteParameters()`, des préfixes de `smokeRouteExclusions()` ; voir [Les tests](testing.md#le-test-de-fumée-des-routes) |
| Compiler les gabarits avec les extensions du paquet | Nommez un chargeur sous `twig.loader` ; voir [Les portes de qualité](quality-gates.md#les-gabarits-twig) |
