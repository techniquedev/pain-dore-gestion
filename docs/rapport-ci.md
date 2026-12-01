# Rapport : remise au vert de la CI et décisions du lot 2

Date : 01/12/2026. Suite de `docs/rapport-lot2-produits-stocks.md`.

## Commits

| Commit | Objet |
|---|---|
| `e3658d4` | PHP 8.4 minimum (`ci.yml`, `composer.json` : `php ^8.4`, `ext-bcmath`, plateforme 8.4.1). `composer.lock` régénéré : seules ses métadonnées changent, aucun paquet. `ARCHITECTURE.md` : PHP 8.4+, bcmath, section « À vérifier sur le compte PlanetHoster » (nouvelle, avec PHP 8.4 dans N0C). |
| `789928a` | `format.ts` : espaces insécables écrits `' '` et `' '`, rendu identique, test `tests/js/format.test.mjs` (`npm run test:js`). `npm run lint` vérifie sans corriger (`lint:fix` pour corriger). `lint.yml` supprimé. Étape CI « Lint front » : ESLint, `prettier --check`, `test:js`. Prettier appliqué à 31 fichiers (tri des classes et des imports). `actions/checkout` et `actions/setup-node` en v7 ; `setup-php` reste en v2, sa dernière majeure. |
| `4c28521` | Coût de revient : infobulle sur le périmètre « matières seules », dans Produits & tarifs et la fiche technique. |
| `81ce39c` | Responsable Achats : Magasin & stocks et Mouvements en lecture seule. |
| `4ecf832` | DemoSeeder vérifié sur base vide, sans trace de COT01, avec un test. |

## Décisions du lot 2

| Point | Suite donnée |
|---|---|
| a. Coût de revient | Matières seules jusqu'au CMP (S6). Infobulle « Coût des matières selon la fiche technique et les coûts de référence (hors main-d'œuvre et énergie) ». |
| b. Responsable Achats | `inventory.level.view` **et** `inventory.level.view_all_sites`, deux permissions de lecture. Son compte est rattaché à DG, qui n'a aucun emplacement : sans la vue tous sites, ses écrans seraient vides. Aucune permission de mouvement ni de minimum, et le test vérifie que ses POST sont refusés. |
| c. Ajustement | Inchangé (direction seule). |
| d. Valeur du stock | Inchangée (central + magasins de site). |
| e. DemoSeeder | `migrate:fresh` puis `db:seed --class="Database\Seeders\DemoSeeder"` sur `pain_dore_test` : 4 sites, 24 emplacements, 12 comptes, 28 produits, 33 mouvements d'entrée. Aucune valeur « COT01 » dans aucune colonne texte. Connexion HTTP réelle de `directeur@paindore.demo` : `/login` → `/dashboard` → `/overview`. |

## Vérifications locales

La suite complète a été lancée dossier par dossier, mais le système l'a arrêtée faute de mémoire sur le poste (6 Go). Résultats obtenus :

| Commande | Résultat |
|---|---|
| `pest tests/Arch` | 10 réussis |
| `pest tests/Unit` | 5 réussis |
| `pest` : `RolesAndPermissionsTest`, `StockScreensTest`, `DemoSeederTest` | 22 réussis |
| `pest tests/Feature` (complet) et `app/Modules/*/Tests` | non terminés (arrêt mémoire) |
| `npm run lint`, `prettier --check resources/`, `npm run test:js`, `npm run types` | OK |
| `pint --test` | OK sur les fichiers modifiés (global non relancé) |
| `phpstan`, `npm run build` | non relancés après les modifications |

## CI

En attente du push. `gh` n'est pas installé sur le poste : il faut suivre l'onglet Actions.

- Statut du workflow CI : à compléter.
- **Test de concurrence « reste exact sous 25 sorties simultanées »** : à compléter. Il n'a jamais tourné : il est ignoré sous Windows (pas de `pcntl`), et la CI ne pouvait pas l'atteindre tant que `composer install` échouait.
