<!-- phil-dev source-sha256=b6852b5260906789e6ec4c379f016bb5f62a300fe71ab16e1ead0baf80dc9b9f -->
# La convention des modules complémentaires

Un paquet en étend un autre par les points d'extension que l'autre documente, jamais en fouillant dans ses
mécanismes internes.

- **Un bundle Symfony enregistre des services étiquetés.** Le bundle qui offre un point d'extension déclare une
  étiquette — ou une interface qu'il configure automatiquement — et recueille chaque service ainsi étiqueté ; le module
  complémentaire enregistre ses services avec cette étiquette. Aucun des deux ne connaît les classes de l'autre au-delà
  de l'interface du point d'extension.
- **Une bibliothèque prend ses points d'extension en arguments** : une interface qu'elle reçoit, une liste
  d'implémentations, un appelable. Elle ne les cherche jamais elle-même.
- **Chaque paquet documente ses propres points d'extension** dans `doc/extension-points.md` : ce qui peut être
  remplacé, ce qui peut être ajouté, sous quelle étiquette ou quelle interface. Le squelette écrit le fichier, et
  `check-docs` l'exige.
- **Les points d'extension ne sont stables qu'après la 1.0.** Avant sa version 1.0, un paquet peut les changer dans
  une version mineure ; son CHANGELOG dit comment. Dès la 1.0, ils suivent le versionnage sémantique.
- **Une intégration facultative est une suggestion.** Le bundle exige le paquet intégré en développement seulement, le
  suggère, et n'enregistre ce qui l'utilise que lorsque le paquet est installé, comme le dit l'analyse des dépendances
  du paquet.
