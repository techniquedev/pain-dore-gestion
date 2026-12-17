# Le Pain Doré : règles de travail

## À lire avant de coder

- [ARCHITECTURE.md](ARCHITECTURE.md) : socle technique, installation, rôles et façon d'écrire une fonctionnalité.
- [docs/decisions.md](docs/decisions.md) : décisions datées. La plus récente l'emporte, y compris sur le document de référence.
- [docs/maquette-reference.md](docs/maquette-reference.md) : design, menus et écrans attendus.

## Règles

- **Langue** : toute l'interface est en français.
- **Tests** : lancer Pest uniquement sur les fichiers touchés (`vendor/bin/pest chemin/du/Test.php`). La CI lance toute la suite.
- **Données de démo** : si elles changent, relancer aussi tous les tests qui les utilisent (`grep -rlE "DemoSeeder|stockDemo" tests app/Modules/*/Tests`) : plusieurs comptent mouvements, alertes ou ventes de la démo.
- **Menu ou droits** : s'ils changent, relancer `LoginTest`, `AdminRoutesTest` et `ConfidentialityTest`.
- **Fonctions de test** : pas de fonction globale dans un fichier de test sans un préfixe propre au fichier (`shelfFinished()` dans `ShelfTest.php`). Pest charge tous les fichiers ensemble : deux fonctions du même nom font planter la CI.
- **Vérification visuelle** : pas de captures d'écran ni de vérification visuelle automatique.
- **Avant chaque commit** : toujours lancer `npm run format:check` (`npm run format` pour corriger). et `vendor/bin/pest --list-tests` (charge tous les tests sans les exécuter, quelques secondes), puis `vendor/bin/pest tests/Arch` (règles d'architecture, rapide).
- **Secrets** : jamais de secret dans le dépôt (mot de passe, clé, jeton). Ils restent dans `.env`, ignoré par git, comme `phpunit.xml`.
