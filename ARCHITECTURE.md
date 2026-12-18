# Le Pain Doré : socle technique v1

> Document de référence complet : docs/architecture-technique-v1.pdf ; ce fichier en est le résumé technique tenu à jour.
>
> **Un seul moteur : PostgreSQL**, en local, en CI et en ligne. Cette décision (03/12/2026, voir docs/decisions.md) remplace le principe 5 du PDF, qui citait MariaDB.

Ce dossier contient le code du socle, conforme au document « Architecture technique v1 ».
Il ne contient pas Laravel lui-même : `setup.sh` crée le projet Laravel 12 (kit officiel React :
Inertia + React + TypeScript + Tailwind), installe les paquets, puis applique ce code par-dessus.

## Installation (10 minutes)

Prérequis : PHP 8.4+ (extensions `bcmath`, `pdo_pgsql`, `intl`), Composer 2, Node 22, Git, PostgreSQL 16+. Sous Windows, utiliser Git Bash.

```bash
bash setup.sh ../pain-dore-app
cd ../pain-dore-app
# créer les bases pain_dore et pain_dore_test (PostgreSQL), renseigner DB_* dans .env (DB_CONNECTION=pgsql)
php artisan migrate
php artisan db:seed --class="App\Modules\Identity\Database\Seeders\IdentitySeeder"
vendor/bin/pest
vendor/bin/phpstan analyse && vendor/bin/pint --test
```

## Ce qui est en place

| Partie | Contenu |
|---|---|
| **Shared** | `Id` (UUIDv7, type natif `uuid` de PostgreSQL, manipulé en texte sans conversion), `Money` (F CFA entiers), `Quantity` (millièmes, jamais de float), `Decimal` (calculs exacts avec l'extension PHP `bcmath`, déclarée `ext-bcmath` dans `composer.json`), `Transaction` (3 tentatives en cas d'interblocage ou d'échec de sérialisation, SQLSTATE 40P01 / 40001), trait `UsesUuid` (clé UUIDv7 générée par l'application), `SiteScope` (filtre `site_id` implicite), macros de migration `uuidPrimary()`, `uuidRef()` et `commonColumns()`, contrats `Outbox` et `ProductLookup`, `CodeGenerator` (codes automatiques, table `code_sequences`), `PhotoStore` (photos privées) |
| **Identity** | Tables `sites`, `users`, `roles`, `permissions`, `role_permission`, `user_site_roles`, `audit_logs` ; catalogue des permissions et matrice des rôles (`Permissions.php`, voir « Rôles et confidentialité ») ; `MoneyGuard` (retire les montants des réponses) ; `Gate::before` (chaque permission est une *ability* : `$this->authorize('inventory.movement.in')`) ; `Authorizer` pour revérifier dans les Actions ; Action `AssignRole` (central uniquement) ; seeder idempotent |
| **Catalog** | Tables `units`, `product_categories`, `products`, `product_prices`, `recipes`, `recipe_lines` avec contraintes CHECK ; Action `CreateProduct` (produit + prix + audit + outbox dans une transaction) ; `DeleteProduct` (article jamais utilisé) et `ArchiveProduct`, d'après le contrat `ProductUsage` implémenté par Inventory, Production et Sales ; `ProductNames` (doublons) ; `DatabaseProductLookup` |
| **Inventory** | Tables `warehouses` (créés par le système : magasin général unique, trois emplacements par site, un atelier par production cochée), `stock_movements` (journal en ajout seul), `stock_levels` (CHECK : jamais négatif sauf autorisation), `stock_counts`, `stock_count_lines`, `stock_transfers` (bons de livraison), `stock_transfer_lines`, `stock_transfer_events` (historique des bons, en ajout seul), `material_requests` et ses lignes (demandes de matières, de 1 à 31 jours), `workshop_issues` et ses lignes (sorties du magasin général vers les ateliers, sur demande ; sans demande, direction seulement, motif dans `direct_reason`), `stock_lots` (reste de chaque lot daté, par emplacement), `alerts` (sujet : bon, lot de production, journée d'atelier, lot en stock, session de caisse ou versement des recettes) ; Action `RecordStockMovement` (verrou `FOR UPDATE` ordonné, invariants, emplacement autorisé par la fiche produit, lots par date limite, alerte de seuil) ; `ArrangeSite` (lieux de stock d'un site) ; `CreateDelivery`, `UpdateDelivery`, `RequestDeliveryChange`, `DecideDeliveryChange`, `SendDelivery`, `CancelDelivery`, `ReceiveDelivery` (transitions : voir docs/decisions.md), `HandleAlert` ; `RequestMaterials`, `IssueMaterials`, `DecideIssue` (double validation des sorties vers les ateliers) ; `StockShelf` (mise en rayon depuis le magasin général, lots conservés), `MoveBetweenLocations` (déplacement correctif, direction, avec motif) ; `StockEvolution` (par mois) ; commande `inventory:verify` planifiée chaque nuit à 02:30 sur les sites |
| **Production** | Tables `production_runs` (pétrissée ou fabrication, rendement), `production_run_inputs` (matières consommées), `production_batches` (lots et leurs états ; un écart pâtons / cuits + rebuts est accepté et ouvre une alerte), `production_batch_lines`, `production_dispatches` et ses lignes (répartition par site ; le stock entre à la réception), `production_targets` (objectifs), `production_orders` et ses lignes (commandes), `dairy_requests` et ses lignes (demandes de produits laitiers des sites), `production_scraps` (motif, photo), `production_thresholds` ; Actions `RecordKneading`, `HandDough` (remise et réception des pâtons), `RecordBaking`, `RecordWorkshopProduction`, `DispatchBatch`, `ReceiveDispatch`, `SaveTargets`, `SaveOrder`, `RequestDairy` (demande, décision, fin), `SaveThresholds` ; commande `production:check-consumption` planifiée chaque jour à 23:30 (Porto-Novo) sur le central : consommation et péremptions à J-2 et J-1. Dépend d'Identity et de Shared : stock et alertes passent par les contrats `WorkshopStock`, `AlertBook` et `ExpiryAlerts`, implémentés par Inventory. |
| **Sales** | Tables `cash_sessions` (fond, comptage, totaux et écart figés à la clôture ; une seule session ouverte par site et par personne ; `blocked` si le comptage diffère de l'attendu), `cash_blocks` (montant saisi, explication, rapport et montant final du contrôleur), `sales` (paiement, annulation ; `fiscal_data` : emplacement réservé à l'e-MECeF), `sale_lines` (nom et prix figés), `cash_handovers` (remise des recettes, une par session ; confirmations du gérant et de la direction, indépendantes), `cash_remittances` (versement du gérant à la direction) ; Actions `OpenCashSession`, `RecordSale`, `CancelSale`, `CloseCashSession` (la sienne ou une caisse oubliée ; bloque au moindre écart), `ExplainCashBlock`, `ReleaseCashBlock` (contrôleur du site), `DeclareHandover`, qui verrouillent d'abord la session, `ConfirmHandover` (gérant du site et direction, en voyant le montant annoncé, dans n'importe quel ordre), `RemitToDirection` et `ConfirmRemittance` ; `SalesFigures` (chiffre d'affaires) ; `SoldProducts` (« Mes ventes » : une ligne par produit vendu, visibilité des tickets). Dépend d'Identity et de Shared : prix par le contrat `ProductPrices` (Catalog), stock par `SalesStock` (les trois emplacements du site, l'emplacement principal de chaque produit d'abord), alertes par `AlertBook` (Inventory) |
| **Sync** | Tables `sync_outbox`, `sync_inbox`, `sync_changes` (journal `server_seq` du central), `sync_cursors`, `sync_conflicts` ; `DatabaseOutbox` (refuse d'écrire hors transaction) |
| **Tests** | Tests d'architecture (dépendances entre modules, `DB::` cantonné, domaine sans Laravel) ; `RecordStockMovement` : cas nominal, refus de droit, invariant, atomicité, seuil ; **concurrence** : 25 sorties simultanées dans 25 processus pour un stock de 20 (20 réussissent, 5 sont refusées, niveau final 0) |
| **Qualité** | PHPStan niveau 8 (Larastan), Pint (strict_types), GitHub Actions avec un service PostgreSQL 16 (style, analyse, migrations aller-retour, tests, build front) |

## Rôles et confidentialité

Rôles (`Permissions::defaultRoles()`) : direction, gérant, achats, magasinier général, **agent commercial** (`sales_agent`, un ou plusieurs par site ; il réceptionne et ne vend pas en caisse), **responsable de production** (`production_manager`, un par site de production, limité au sien), boulanger (pâtons), **enfourneur** (`oven_operator` : cuisson et répartition des pains), pâtissier, **producteur laitier** (`dairy_producer` : un seul actif pour tous les sites, rattaché à un site dont la production laitière est cochée, voir `DairyProducerGuard`), boutiquier, caissier, **contrôleur** (`cash_controller`, un seul actif par site, voir `ControllerGuard` ; caisse seulement), livreur. L'ancien contrôleur central, sans rapport, est supprimé depuis le 07/12/2026, le magasinier de site depuis le 17/12/2026 : le gérant reprend la réception, et la mise en rayon s'il gère le site principal. Les ateliers sont servis par le magasinier général, sur demande.

| Donnée | Qui la reçoit | Permission |
|---|---|---|
| Montants en FCFA (prix, coûts, valeurs, chiffre d'affaires) | direction | `catalog.value.view` |
| Prix et totaux des tickets (exception) | vendeur (les siens), gérant (son site), direction | `sales.sale.create`, `sales.sale.view` |
| Attendu et écart d'une caisse ou d'une remise | direction ; chaque vendeur voit l'attendu de sa propre session ouverte | `sales.session.view_gaps`, `sales.sale.create` |
| Attendu, comptage, écart et rapport d'une caisse bloquée | direction, contrôleur (son site) ; la direction ne débloque pas | `sales.block.view`, `sales.block.release` |
| Comptage et rapport de clôture (ventes, espèces, Mobile Money) | personne qui a compté, direction | `sales.session.view_gaps` |
| Montants d'une remise des recettes et d'un versement à la direction | direction ; le gérant voit le montant annoncé par le vendeur et son total en versant ; le vendeur voit son compté en remettant | `sales.session.view_gaps`, `sales.handover.confirm` |
| Recevoir une remise des vendeurs / un versement du gérant | gérant du site et direction, chacun de son côté (direction : `sales.remittance.confirm` en plus) / direction | `sales.handover.confirm`, `sales.remittance.confirm` |
| Quantités demandées et envoyées d'un bon | magasinier général, direction | `inventory.delivery.view_sent` |
| Quantités reçues, abîmés | après réception : gérant et agents commerciaux du site, direction | `inventory.delivery.receive` (son site), `inventory.delivery.view_received` |
| Bon en cours de livraison | direction, magasinier général, gérant et agents du site destinataire (sans quantités) | `inventory.delivery.*` |
| Produits finis et mouvements des bons dans les écrans de stock | tous les rôles du stock, sauf les achats | `inventory.level.view_finished` |
| Écarts, alertes, dépassements de seuil de production | direction | `inventory.alert.manage` |
| Alertes de production | direction ; responsable de production (son site ; pour un écart de réception, le site qui reçoit) | `inventory.alert.manage`, `inventory.alert.view_production`, `inventory.alert.manage_production` |
| Quantités envoyées par la production | direction, responsable de production, atelier qui répartit ; jamais le site qui réceptionne | `production.batch.view`, `production.*.operate` |
| Commandes | direction, responsable de production (son site) ; ateliers du site (leurs produits) ; caissière (les siennes) | `production.order.manage`, `production.*.operate`, `production.order.create` |
| Demandes de produits laitiers | gérant (son site, sans la quantité livrée), direction (toutes), producteur laitier (validées, tous les sites) | `production.dairy_request.create`, `production.dairy_request.decide`, `production.dairy.operate` |
| Alertes de péremption | direction, gérant (son site, lecture) | `inventory.alert.manage`, `inventory.expiry.view` |
| Alertes d'écart de fond à l'ouverture d'une caisse | direction, gérant (son site, lecture) | `inventory.alert.manage`, `sales.session.close_other` |
| Alertes de caisse (clôture, fond, remise) | direction, contrôleur (son site, lecture) | `inventory.alert.manage`, `inventory.alert.view_cash` |
| Articles archivés | direction | `catalog.product.restore` |
| Seuils de production | direction | `production.threshold.manage` |
| Lots et rendements | direction, responsable de production et gérant (leur site), opérateurs de la ligne sur leur site | `production.batch.view`, `production.*.operate` |

La règle s'applique **côté serveur** : le champ est absent de la réponse Inertia ou JSON (ou `null` dans le journal des mouvements), pas seulement masqué. Tout nouveau champ monétaire s'ajoute à `MoneyGuard::FIELDS`, et tout nouvel écran à `tests/Feature/ConfidentialityTest.php`.

## Codes automatiques

Jamais saisis, immuables, jamais réutilisés : `PF-0001`, `MP-0001`, `CAT-0001`, `REC-0001`, `SITE-01`, `SITE-01-E01` (emplacement), `BL-2026-0001` (bon), `AL-2026-0001` (alerte), `BS-2026-0001` (sortie vers un atelier), `DM-2026-0001` (demande de matières), `LOT-2026-0001` (lot de production), `RP-2026-0001` (répartition), `CM-2026-0001` (commande), `DL-2026-0001` (demande de produits laitiers), `CS-2026-0001` (session de caisse), `TK-2026-000001` (ticket), `RR-2026-0001` (remise des recettes), `VR-2026-0001` (versement à la direction). `CodeGenerator` verrouille la ligne de la séquence dans la transaction de l'Action. L'attribution se fait sur le central.

## Comment écrire une nouvelle fonctionnalité

1. **Migration** dans `app/Modules/<Module>/Database/migrations`, avec `$table->uuidPrimary()` et `$table->commonColumns(...)`.
2. **Modèle** dans `Infrastructure/Models` : il étend `BaseModel`, déclare ses `$uuidColumns` et utilise `BelongsToSite` si la table est multisite. Il ne contient que des relations, des casts et des scopes.
3. **Action** dans `Application/Actions`, sur le modèle de `RecordStockMovement` :
   valider l'entrée → `Authorizer::ensure()` → `Transaction::run()` { écritures + `Outbox::record()` }.
   Les mails, PDF et appels réseau passent par `Transaction::afterCommit()`.
4. **Contrôleur** mince dans `Http/`, et routes dans `Http/routes.php` (chargées automatiquement) :
   `FormRequest` → `$this->authorize('perm')` → Action → réponse Inertia ou JSON.
5. **Permission** ajoutée dans `Identity/Domain/Permissions.php`, puis relancer le seeder.
6. **Test Pest** dans `app/Modules/<Module>/Tests` : cas nominal, refus de droit, invariant violé.
7. **Module transverse** (Caisse…) : si un module a besoin des données d'un autre, ajouter un contrat dans `Shared/Application/Contracts`, implémenté par le module propriétaire. Pas d'accès direct à ses tables.

## Choix pris en écrivant le socle (écarts avec le document ou précisions)

- **`ProductLookup` dans Shared** : Inventory a besoin des infos produit (seuil, négatif autorisé). Le document interdit de lire les tables d'un autre module et ne fait dépendre Inventory que d'Identity et de Shared. Le contrat vit donc dans Shared et Catalog l'implémente. Même principe pour `Outbox`, implémenté par Sync.
- **Identifiants en `uuid` natif partout**, tables du framework comprises (`sessions.user_id`, `personal_access_tokens.tokenable_id`) : Laravel et Sanctum y écrivent l'identifiant en texte, que PostgreSQL convertit. Les colonnes à liste fermée (type, statut) sont des `varchar` avec une contrainte CHECK nommée `chk_…`, et non des `enum`.
- **Verrous `FOR UPDATE`** : PostgreSQL les refuse avec un agrégat (`max`, `count`) : on verrouille les lignes puis on calcule en PHP.
- **Lignes `stock_levels` créées à zéro avant la transaction** : dans la transaction, on ne verrouille ainsi que des lignes existantes. Cela évite les interblocages sur verrou d'intervalle quand plusieurs caisses vendent un produit neuf au même moment.
- **Table `sync_changes` ajoutée** : c'est le journal `server_seq` du central, décrit dans la section synchro du document mais absent de la liste des tables.
- **Table `stock_transfer_lines`** (07/12/2026, remplace « pas de table de lignes de transfert ») : un bon garde le demandé, l'envoyé, le reçu, les abîmés, le lot et la DLC. Une ligne par article, puis une par lot une fois le bon envoyé (18/12/2026). Le stock, lui, ne bouge que par les mouvements `transfer_out` et `transfer_in` (`reference_id` = bon).

## Reste à faire, dans l'ordre du découpage

1. **Sync** : commande `sync:push` (lots de 500 signés HMAC-SHA256, délai d'attente doublé jusqu'à 5 minutes), endpoint central d'inbox idempotente, `sync:pull` par curseur, règle de version sur les référentiels, écran « Conflits », indicateur de dernière synchro.
2. **Inventory** : Actions d'inventaire physique (validation → mouvements `count`).
3. **Identity** : écrans de connexion (verrouillage après 5 échecs, session de 8 h), gestion des comptes, `site:register`.
4. **Écrans React** des modules Catalog et Inventory, et stockage hors ligne de la PWA (lecture seule).
5. **Installeur** du serveur de site (PowerShell) et **déploiement de recette** sur PlanetHoster (cron `schedule:run` chaque minute). Avant S3, faire les vérifications ci-dessous.

## PWA mobile

Texte du document de référence (docs/architecture-technique-v1.pdf, section « PWA mobile ») :

> La PWA parle au serveur de site quand le téléphone est sur le Wi-Fi de la boutique, et au central à l'extérieur. Hors connexion, elle affiche la dernière lecture mise en cache (service worker) et n'autorise en v1 aucune écriture : la double file d'attente téléphone + site viendra après, si le besoin est confirmé.

Ce qui est en place :

- **Installation** : `vite-plugin-pwa` (Workbox, stratégie `generateSW`, mise à jour en mode « prompt »). Manifeste dans `resources/pwa/manifest.js` ; le service worker (`public/sw.js`) et le manifeste (`public/manifest.webmanifest`) sont générés par `npm run build` à la racine de `public/` (portée `/`) et ne sont pas commités. Icônes générées depuis `resources/pwa/logo.svg` par `npm run pwa:icons`.
- **Cache (lecture seule)** : Workbox précache le shell (JS, CSS, polices, icônes, `public/offline.html`). Les pages et réponses Inertia sont gérées par `public/sw-data.js` (importé par le service worker) : réseau d'abord avec un délai de 3 s, puis repli sur la dernière version mise en cache, 24 h au plus. Jamais de cache pour les écritures, la connexion, les mots de passe, ni les réponses autres que 200. Une page jamais vue affiche `/offline.html`.
- **Caches par utilisateur et purge** : le middleware `TagOfflineUser` ajoute l'en-tête `X-PD-User` aux réponses authentifiées ; les caches s'appellent `pd-pages-<id>` et `pd-inertia-<id>`. À « Se déconnecter » (menu de profil), les caches de données sont vidés **avant** le retour à la connexion (`resources/js/pwa/session.ts`) ; la page de connexion et l'arrivée d'un autre utilisateur les vident aussi (US-01 crit. 3).
- **Écritures hors connexion** : boutons et formulaires d'écriture désactivés (`OnlineOnly`, `OnlineFieldset` dans `resources/js/shared/online-only.tsx`), état réel de la connexion par `useOnline` (`navigator.onLine` + appel de `/up` toutes les 30 s).
- **HTTPS obligatoire** : un service worker ne s'enregistre qu'en HTTPS (ou sur `localhost`). Le central l'a (certificat N0C). Pour une démonstration sur téléphone depuis un poste de développement : tunnel temporaire, voir `docs/demo-pwa.md`.
- **Serveurs de site** : `http://pain-dore.local` est en HTTP, donc **sans service worker** (voir « À vérifier »). Le site et le central sont deux origines différentes : la PWA s'installe et garde ses caches séparément pour chacune.

## À vérifier avant l'installation en boutique

- Les postes et tablettes ouvrent `http://pain-dore.local` en HTTP : le navigateur n'y autorise **pas** le service worker (ni l'installation, ni le hors connexion de la PWA). Il faudra un certificat local, signé par une autorité interne installée sur les tablettes, avant l'installation en boutique.

## À vérifier sur le compte PlanetHoster

- Intervalle minimal du cron (`schedule:run` chaque minute).
- Accès SSH.
- PostgreSQL 16 disponible chez l'hébergeur.
- PHP 8.4 disponible dans N0C, avec l'extension `bcmath`.
