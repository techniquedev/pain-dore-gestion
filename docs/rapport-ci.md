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

## Correctif : le test de concurrence polluait la base (CI : 20 échecs, 145 réussis)

### Cause

Le test `ConcurrentStockMovementTest` tourne enfin sous Linux et **passe**. Mais il utilise `DatabaseTruncation`, qui vide la base *avant* le test, pas après : ses données validées (site COT01, emplacement MAG, produit, comptes) restaient en base. Les tests suivants en `RefreshDatabase` ne refont pas les migrations (déjà faites dans le processus) et ne travaillent que dans des transactions annulées : ils retrouvaient ces données. D'où `Duplicate entry 'COT01' for key 'sites_code_unique'` (RecordStockMovementTest, WarehouseTest), 4 sites au lieu de 3 et l'emplacement « MAG » au lieu de « MAG-MP » (StockScreensTest). Sous Windows, le test est ignoré avant d'écrire quoi que ce soit : le problème ne pouvait pas y apparaître.

### Modifications

| Fichier | Modification |
|---|---|
| `ConcurrentStockMovementTest.php` | `afterEach` : vide toutes les tables du schéma sauf `migrations` (`Schema::withoutForeignKeyConstraints`, soit `SET FOREIGN_KEY_CHECKS=0` puis `TRUNCATE` table par table, et les contrôles sont réactivés même en cas d'erreur). Ce que le test vérifie ne change pas. Il est placé dans le groupe Pest `concurrency`. Les processus enfants se terminent par `SIGKILL` et n'exécutent donc pas ce nettoyage : seul le parent le fait. |
| `ci.yml` | « Tests (Pest, MariaDB réelle) » : `pest --compact --exclude-group=concurrency`. Nouvelle étape « Test de concurrence » ensuite : `pest --compact --group=concurrency`, avec un résultat visible séparément dans GitHub. |
| `package-lock.json` | `npm audit fix` (sans `--force`), en deux passes : 25 → 8 → **0 vulnérabilité**. `package.json` est inchangé, sans aucun changement de version majeure. |

### Vérification locale (ordre de la CI simulé)

Sous Windows, le test de concurrence est ignoré avant d'écrire en base. Un test temporaire (non commité) a donc reproduit son comportement : `DatabaseTruncation`, `Fixtures::bakery()` et une entrée de 20 validée, puis les mêmes fichiers dans l'ordre de la CI.

| Exécution | Résultat |
|---|---|
| Test temporaire **sans** `afterEach`, puis `RecordStockMovementTest`, puis `StockScreensTest` | **12 échecs**, 9 réussis : « actual size 4 matches expected size 3 », `'MAG'` au lieu de `'MAG-MP'`. L'échec de la CI est reproduit. |
| Test temporaire **avec** `afterEach`, puis les mêmes fichiers | **21 réussis** (223 assertions) |
| `pest --list-tests --group=concurrency` / `--exclude-group=concurrency` | 1 test (le test de concurrence) / il n'apparaît pas |
| `pint --test` sur le test modifié | OK |
| `npm run lint`, `format:check`, `test:js`, `types`, `build` après `npm audit fix` | OK |

La suite complète n'a pas été lancée (mémoire du poste).

### npm audit

Avant : 25 vulnérabilités (3 faibles, 6 modérées, 13 hautes, 3 critiques). La première passe de `npm audit fix` en a laissé 8 (7 modérées, 1 haute : `brace-expansion` et `minimatch` sous `@typescript-eslint/*`), toutes marquées « corrigeables sans `--force` ». La seconde passe les a corrigées. **Il n'en reste aucune.**

### CI

- Étape « Tests (Pest, MariaDB réelle) » : à compléter.
- Étape « Test de concurrence » : à compléter.
