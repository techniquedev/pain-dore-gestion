# Lot 2 (semaine 2) : produits, fiches techniques, stocks de matières premières

Date : 01/12/2026. Références : `docs/maquette-reference.md`, cahier des charges US-13 à US-16, RG-01, RG-04.

## Ce qui a été fait

### 0. Compléments du lot 1 (commit `02f08b3`)

- **Dernier directeur** : il reste toujours un Directeur Général actif, c'est-à-dire un compte actif, de rôle `director`, sur un site actif. La garde `DirectorGuard` est vérifiée dans la transaction, après l'écriture.
  - Elle couvre la désactivation de compte, qui était la seule demandée. Or ce chemin ne peut jamais aboutir seul : l'auteur doit lui-même gérer les comptes et ne peut pas se désactiver, donc il reste toujours un autre directeur.
  - Elle couvre aussi les deux chemins qui menaient réellement à « zéro directeur » : un directeur qui change son propre rôle (`AssignRole`), et la désactivation du site du dernier directeur (`ChangeSiteStatus`).
- **Emplacements des boutiques** : SITE2 et SITE3 selon la maquette §6, sans les caisses. Sur SITE1, j'ai corrigé une inversion du lot 1 : MAG-MP est le magasin central, MAG-S1 le magasin matières du site.
- **Gestion des emplacements** : Actions `SaveWarehouse` et `ChangeWarehouseStatus` dans Inventory.
  - Elles sont réservées au central, avec la permission `identity.site.manage`, l'audit et l'outbox.
  - Un emplacement n'est jamais supprimé, et un emplacement qui a des mouvements ne change pas de site.
  - Sur l'écran Sites & emplacements, on peut ajouter, modifier, désactiver et réactiver un emplacement.

### 1. Unités et conditionnements, catalogue (commit `3ca622e`)

- **Unité d'achat** : c'est une ligne de `units` (« Sac de 50 kg » = 50 000 g, « Plateau de 30 » = 30 pièces…). `products.purchase_unit_id` la désigne.
  - Le facteur de conversion se déduit des facteurs vers l'unité de base. Une unité d'achat non convertible dans l'unité de stock est refusée.
  - Libellés courts (« sac » / « sacs ») pour afficher « 19,52 sacs ».
- **Produit fini** : format (150 g, pot 125 ml…), grammage, fiche technique.
- **Prix détail et gros** : `product_prices.price_type`. `ChangeProductPrice` clôt le prix en cours et crée un nouveau prix daté (rien n'est modifié). Réservé à `catalog.price.update`, donc à la direction.
- **Coût de référence** d'une matière : FCFA par unité d'achat, historisé (`product_costs`, Action `ChangeReferenceCost`).
- **`UpdateProduct`** : verrouillage optimiste sur `version`, avec le message « Ce produit a été modifié entre-temps, rechargez la page. ».
- **`CreateCategory`** : permission `catalog.category.manage`, réservée à la direction.
- **Fiches techniques** (`CreateRecipeVersion`) : code + révision. Une modification crée une nouvelle version et les anciennes restent consultables.
  - Fiche standard : matières par unité de production et pièces attendues.
  - Fiche EPS (RG-01) : poids de pâte par unité de production ; pièces = poids ÷ grammage ; au moins 400 EPS de 146 g par sac (seuil dans `pain_dore.production.min_eps_per_batch`).
- **Coût de revient** : il est calculé à chaque lecture, donc toujours à jour quand un coût de référence change (US-13 crit. 3). Tous les calculs passent par `Shared\Domain\Decimal` (bcmath), sans float.
- **Écrans** : Produits & tarifs (onglets Produits finis / Matières premières), fiche produit (modification, prix, historique), fiche technique (choix de la version, matières et coûts, produits fabriqués) et formulaire de nouvelle version.

### 2. Stocks (commit `0b684fc`)

- **Magasin & stocks** :
  - deux cartes : valeur du stock matières, et références sous le minimum (« Réappro : Levure boulangère — MAG-MP (3 cartons / min 4 cartons) ») ;
  - tableau du magasin central MAG-MP : stock en unités d'achat (et en unité de stock dessous), minimum, coût de référence, valeur, état (Disponible / Sous le minimum / Rupture) ;
  - tableau « Magasins de site — stock disponible », une colonne par site.
- **Filtre de sites** : Vue consolidée / SITE 1 / SITE 2 / SITE 3 pour la vue Direction. Les autres rôles ne voient que leurs sites.
- **Minimum par site** : il surcharge le minimum global de la matière (`stock_minimums`, Action `SetStockMinimum`, tracée en audit, permission `inventory.minimum.manage`). Retirer la surcharge remet le minimum global.
- **Nouveau mouvement** :
  - entrée, sortie ou ajustement, sur plusieurs lignes, saisie en unité d'achat ou en unité de stock ;
  - motif obligatoire pour un ajustement ;
  - erreurs métier en français sous le formulaire (« Stock insuffisant pour Levure boulangère : disponible 15 kg, demandé 16 kg. ») ;
  - `RecordStockMovement` vérifie désormais la permission sur le site de l'emplacement : un magasinier de site n'agit que sur ses sites.
- **Mouvements** : historique filtrable (site, emplacement, matière, type, période), avec le solde après chaque mouvement, par pages de 50.
- **Cloisonnement des modules** : noms et unités des matières via `ProductLookup` (`stockInfos()`, `rawMaterials()`), auteurs via `Identity\Application\Accounts::names()`. Aucune jointure sur une table d'un autre module.
- **Menu et accueil des magasiniers** : leur menu affiche Magasin & stocks et Mouvements. Leur accueil affiche leurs cartes de stock et le bouton « Nouveau mouvement ».

### 3. Tableau de bord DG (`/overview`, commit du lot D)

- **En-tête et filtres** : titre, « Période : … — vue consolidée des N sites ou par site », filtre de sites, Jour / Mois / Année, date.
- **Cartes non disponibles** (`KpiCard available=false`), avec leur échéance :

  | Carte | Échéance |
  |---|---|
  | Ventes boutiques | S4 |
  | Encaissements tournées | S5 |
  | Rendement boulangerie | S3 |
  | Alertes ouvertes | à venir |
  | Dépenses | S6 |

- **Cartes réelles** : Valeur du stock matières et Matières sous le minimum.
- **« Magasins de site et boutiques »** : matières sous le minimum et valeur du stock par site ; les autres colonnes affichent « — ».
- **« Derniers mouvements de stock »** : les 10 derniers de la période.
- **Blocs grisés** : Production (S3), Tournées (S5), Alertes (à venir).

### 4. Données de démonstration (`Database\Seeders\DemoSeeder`, idempotent)

- 16 produits finis PF-01 à PF-16, avec prix détail et gros.
- 12 matières MP-01 à MP-12, avec unité d'achat, minimum et coût de référence égal au CMP de la maquette.
- 3 fiches techniques :
  - R-BOUL-01 (EPS, 80 kg de pâte par sac, soit 547,9 EPS) pour PF-01 à PF-04 ;
  - R-VIEN-01 pour le croissant ;
  - R-YAO-01 pour le yaourt vanille.
- Stocks initiaux saisis par **33 mouvements d'entrée** (`StockDemoSeeder`, via `RecordStockMovement`), jamais par écriture directe dans `stock_levels`.

## URL des écrans

| Écran | URL | Accès |
|---|---|---|
| Tableau de bord DG | `/overview` | `identity.scope.all_sites` (directeur, contrôleur) |
| Magasin & stocks | `/stocks` | `inventory.level.view` (directeur, contrôleur, gérant, magasiniers) |
| Mouvements | `/stocks/movements` | `inventory.level.view` |
| Produits & tarifs | `/admin/products` (`?tab=raw` pour les matières) | `catalog.price.update` ou `catalog.recipe.view` (directeur, contrôleur, gérant ; modification réservée à la direction) |
| Fiche produit | `/admin/products/{id}` | idem |
| Fiche technique | `/admin/recipes/R-BOUL-01` (`?revision=1` pour une version précédente) | `catalog.recipe.view` |
| Nouvelle fiche, nouvelle version | `/admin/recipes/create`, `/admin/recipes/{code}/new-version` | `catalog.recipe.manage` |
| Sites & emplacements | `/admin/sites` | inchangé, plus la gestion des emplacements |

Pour tester en local, comme au lot 1, il faut lancer avec `APP_ROLE=central PAIN_DORE_SITE_ID=` (Git Bash), puis `php artisan migrate` et `php artisan db:seed --class="Database\Seeders\DemoSeeder"`, avec la même surcharge de variables. Comptes `…@paindore.demo`, mot de passe `DEMO_PASSWORD` de votre `.env`.

**Vérifié dans le navigateur** (compte du directeur de démo) : le tableau de bord DG et Magasin & stocks. Les autres écrans sont couverts par les tests de routes.

## Écarts et pourquoi

1. **Coûts de revient différents de la maquette** : par exemple 57 FCFA pour le pain de 150 g contre 92. Ils sont calculés uniquement à partir des matières des fiches de démonstration, que j'ai inventées : la maquette n'en donne pas le détail, et ses coûts incluent visiblement d'autres charges. Les produits sans fiche technique (éclair, gâteaux, glaces…) affichent « — » plutôt qu'un coût inventé.
2. **Valeur du stock matières** : la maquette (1 759 900 FCFA) ne compte que MAG-MP. Ici la carte compte le magasin central **et** les magasins de site du périmètre, comme l'annonce son sous-titre (« Magasin central (MAG-MP) et magasins des 3 sites »). La somme du seul tableau MAG-MP donne bien 1 759 900 FCFA (vérifié par un test).
3. **Références sous le minimum** : la maquette n'en compte qu'une (la levure au central). Avec les stocks de site de la maquette, d'autres matières sont sous leur minimum (sucre, lait, œufs, margarine sur SITE 1) : la carte les compte toutes et en liste quatre.
4. **Stocks de SITE 2 et SITE 3 inventés** : la maquette ne donne qu'une colonne d'exemple, que j'ai attribuée à SITE 1.
5. **Affichage des magasins de site** en unité de stock, avec l'unité d'achat en équivalent, pour toutes les matières. La maquette affiche la farine en sacs par exception ; j'ai préféré une règle uniforme.
6. **Écran Produits & tarifs** : il s'ouvre au contrôleur et au gérant en lecture (`catalog.recipe.view`). Les caissiers et les autres rôles « consultation des produits » ne le voient pas, car il expose les coûts de revient. Le Responsable Achats n'a pas Magasin & stocks : la matrice du lot 1 ne lui donne que la consultation des produits, alors que la maquette le lui ouvre.
7. **Test existant adapté** (`RecordStockMovementTest`, quantité mal formée) : le refus renvoie maintenant une erreur métier en français, affichable sous le formulaire, au lieu d'une `InvalidArgumentException`. L'invariant est inchangé : refus, et rien n'est écrit.
8. **Contrôle « emplacement du site courant »** dans `RecordStockMovement` : il ne s'applique que si `PAIN_DORE_SITE_ID` est configuré, comme le filtre `SiteScope`.
9. **Navigation** : un écran déclaré dont la route n'existe pas encore n'est pas affiché. C'est une protection pour les lots suivants.
10. **Tests** : `memory_limit` porté à 512 Mo dans `phpunit.xml(.dist)`, car les tests d'architecture analysent tout le code et dépassaient 128 Mo.

## État des tests

| Commande | Résultat |
|---|---|
| `vendor/bin/pest` | dernière suite complète : 159 réussis, 1 échec, 1 ignoré (concurrence, pcntl absent sous Windows). L'échec (`RecordStockMovementTest`, voir écart 7) est corrigé, et son fichier repasse au vert. Ensuite, les fichiers modifiés ont été relancés et sont verts (`OverviewTest`, `LoginTest`, `StockScreensTest`). La suite complète finale a été interrompue par le système, faute de mémoire sur le poste : elle reste à relancer, ou à lire dans la CI après le push. |
| `vendor/bin/phpstan analyse` (niveau 8) | aucune erreur |
| `vendor/bin/pint --test` | OK |
| `npm run types` | aucune erreur |
| `npm run build` | OK |

Nouveaux tests :

| Fichier | Couvre |
|---|---|
| `DirectorGuardTest` | les trois chemins vers « zéro directeur » |
| `WarehouseTest` | Actions et routes des emplacements |
| `RecipeCostTest` | calculs EPS, coût, arrondis |
| `CatalogActionsTest` | coûts de la maquette, recalcul, historique des prix, verrouillage optimiste, versions, RG-01 |
| `CatalogRoutesTest` | routes du catalogue |
| `StockScreensTest` | stocks initiaux, magasin central de la maquette, conversion d'unités, RG-04, ajustement, cloisonnement par site, minimums, historique, routes |
| `OverviewTest` | tableau de bord DG |

## Points à décider

1. **Coûts de référence et coûts de revient** : faut-il ajouter aux fiches une part de charges (main-d'œuvre, énergie) pour retrouver les ordres de grandeur de la maquette, ou attendre le CMP des achats (S6) ?
2. **Fiches techniques des autres produits** (pain au chocolat, éclair, beignet, yaourts, glaces) : à fournir par Le Pain Doré.
3. **Valeur du stock matières** : faut-il la limiter au magasin central (comme la maquette) ou garder central + magasins de site ?
4. **Responsable Service Achats** : faut-il lui ouvrir Magasin & stocks, comme la maquette ?
5. **Ajustement de stock** : il est réservé à la direction (`inventory.movement.adjust`). Faut-il l'ouvrir au contrôleur ou aux magasiniers, avec une validation au-delà d'un seuil (RG-03) ?
6. **Base de développement** : l'ancien site COT01 et ses entrepôts MAG et VIT (lot 0) apparaissent dans les filtres et un magasin central vide. Faut-il les désactiver ? Le `.env` local contient toujours `PAIN_DORE_SITE_ID=COT01`, qui n'est pas un UUID.
7. **`composer.json`** : l'extension `bcmath` est désormais nécessaire. Elle est présente en local et en CI, mais pas déclarée (`ext-bcmath`), car je ne voulais pas régénérer `composer.lock` sans accès réseau vérifié.
