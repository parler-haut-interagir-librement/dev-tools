<!-- phil-dev source-sha256=9264be31d50b152fd2073271757e4e6b80dc6798e9d3c8ceb93b2f476fcb41bc -->
# Contribuer

[English](CONTRIBUTING.md)

Ce paquet est l'outillage de développement commun des paquets ouverts de
[Parler Haut Interagir Librement](https://github.com/parler-haut-interagir-librement) (PHIL) et de Tilttek. Ouvrez
les tickets et les demandes de tirage sur son dépôt.

## Signaler un bogue

- Vérifiez d'abord que le bogue n'est pas déjà signalé.
- Donnez la version du paquet, de PHP et de l'outil en cause, le `phil-dev.php` et la commande qui le montrent.
- Une vulnérabilité de sécurité n'est pas un rapport de bogue : suivez plutôt la
  [politique de sécurité](SECURITY.fr.md).

## Proposer un changement

Ouvrez un ticket avant un changement important, pour en convenir d'abord de la conception. Ensuite :

1. **Écrivez votre propre code.** Aucun code n'est copié d'un autre projet, même sous une licence compatible :
   un autre projet peut servir de référence à lire, jamais de source à copier, à traduire ou à porter.
2. **Gardez-le indépendant de toute application.** Son code, ses commentaires et sa documentation ne nomment jamais
   une application qui l'utilise ; ce qui est propre à un projet relève de la configuration.
3. **Gardez les versions dans la matrice.** Aucun script ne nomme une version de PHP ou de Symfony : elles sont lues
   dans `config/matrix.json`.
4. **Testez-le.** Chaque changement vient avec ses tests, et le code est tenu à 100 % de couverture des mutations.
5. **Documentez-le, en anglais.** Mettez à jour `doc/` et, quand un sujet s'ajoute, le tableau de la documentation du
   README.
6. **Passez les vérifications.** `composer gates` exécute chaque porte sur ce paquet par ses propres configurations,
   et `composer test:next` exécute les tests sur le prochain PHP de la matrice.

## Licence

En contribuant, vous acceptez de placer votre contribution sous la licence MIT du paquet, dont son
[LICENSE](LICENSE) nomme le titulaire.

## Code de conduite

Toute personne qui participe suit le [code de conduite](CODE_OF_CONDUCT.fr.md).
