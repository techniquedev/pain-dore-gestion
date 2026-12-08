# Le Pain Doré : règles de travail

## À lire avant de coder

- [ARCHITECTURE.md](ARCHITECTURE.md) : socle technique, installation, rôles et façon d'écrire une fonctionnalité.
- [docs/decisions.md](docs/decisions.md) : décisions datées. La plus récente l'emporte, y compris sur le document de référence.
- [docs/maquette-reference.md](docs/maquette-reference.md) : design, menus et écrans attendus.

## Règles

- **Langue** : toute l'interface est en français.
- **Tests** : lancer Pest uniquement sur les fichiers touchés (`vendor/bin/pest chemin/du/Test.php`). La CI lance toute la suite.
- **Vérification visuelle** : pas de captures d'écran ni de vérification visuelle automatique.
- **Avant chaque commit** : toujours lancer `npm run format:check` (`npm run format` pour corriger).
- **Secrets** : jamais de secret dans le dépôt (mot de passe, clé, jeton). Ils restent dans `.env`, ignoré par git, comme `phpunit.xml`.
