# Lot 1 (semaine 2) : design system, comptes, rôles, sites et emplacements

Date : 01/12/2026. Périmètre : semaine 2 du calendrier uniquement (comptes, rôles d'accès, sites et emplacements).

## Ce qui a été fait

### 1. Design system

- **Polices embarquées** : `@fontsource/inter` (400 à 700) dans `resources/css/app.css`, `@fontsource/dm-sans` importée uniquement par `resources/js/layouts/auth-layout.tsx` (chargée avec les pages de connexion). Le lien `fonts.bunny.net` est retiré de `app.blade.php` : plus aucune ressource externe.
- **Tokens** (`app.css`, bloc `@theme`) : chaque couleur de la maquette est une variable CSS `--color-pd-*` et une classe Tailwind (`text-pd-ink`, `border-pd-line`, `bg-pd-accent-soft`…). Les variables shadcn du kit (`--primary`, `--border`…) pointent sur ces couleurs, donc les boutons, champs et dialogues existants suivent.
- **Composants partagés** (`resources/js/shared/`) : `Card`, `KpiCard` (prop `available={false}` + `availableLabel="Disponible en S3"`), `DataTable`, `Badge` (success / warning / neutral / danger / info), `SegmentedControl`, `PageHeader`, et pour les formulaires `Field` et `NativeSelect`.
- **Helpers** (`shared/format.ts`) : `formatFcfa(418000)` → « 418 000 FCFA » ; `formatQuantity('19.520', 'sacs')` → « 19,52 sacs » (arrondi calculé en centièmes avec `BigInt`, jamais en flottant) ; `formatDateTime` → « 30/11/2026 19:21 » en heure `Africa/Porto-Novo`. Vérifiés à la main avec Node (cas 0, négatifs, 1 234,999, 0,005).
- **Mise en page** (`layouts/app-layout.tsx`) : barre d'icônes 64 px (Accueil + les 7 groupes, infobulles), panneau de sous-menu de 224 px repliable (état mémorisé dans le navigateur), barre du haut « Rôle · Site », nom en 15 px / 600, date-heure de Porto-Novo, badge « Synchronisé » statique, bouton « Changer d'utilisateur » (déconnexion puis `/login`). En dessous de 1024 px, la barre d'icônes est remplacée par un tiroir.
- **Le menu est calculé côté serveur** (`Identity\Domain\Screens` + `Application\Navigation`) : un groupe ou un écran n'est envoyé au navigateur que si l'utilisateur a la permission correspondante. Les écrans des semaines suivantes n'existent pas dans le catalogue, donc ne s'affichent pas.
- **Connexion** : moitié gauche `#3B2A1F`, « La boulangerie, *pilotée simplement.* » (`#F0A04B`), bouton `#6B4423`, DM Sans. Pas de liste de comptes. Les pages mot de passe oublié, réinitialisation et confirmation utilisent la même mise en page.
- **Supprimés** : écran « Apparence », mode sombre (`.dark`, `use-appearance`, classes `dark:`), page `welcome`, sidebar / header / breadcrumbs du kit et leurs dépendances.

### 2. Rôles

`Permissions::defaultRoles()` contient les 12 rôles (code anglais, libellé français). Nouvelles permissions : `identity.role.view`, `identity.site.view` et `identity.scope.all_sites` (« Vue Direction », voir points à décider).

| Rôle | Permissions (semaine 2) |
|---|---|
| director | toutes |
| controller | lecture : comptes, rôles, sites, produits, fiches, stock (tous sites), vue Direction |
| manager | lecture de son site : comptes de l'équipe, sites, produits, fiches, stock |
| central_storekeeper, site_storekeeper | produits, stock, entrées, sorties, inventaires, transferts |
| purchasing, baker, oven_operator, pastry_operator, shopkeeper, cashier, driver | consultation des produits |

- **Migration** `2026_12_01_100000_accounts_roles_and_sites` : `admin` → `director` et `storekeeper` → `site_storekeeper`, sur la même ligne de `roles`, donc les comptes gardent leur affectation. Vérifié sur la base de développement : le compte créé par `user:create-admin` est maintenant `director`.
- **`PermissionResolver`** : un rôle portant `identity.scope.all_sites` donne ses permissions sur tous les sites. Sans cela, le directeur affecté à « Direction Générale » n'aurait eu aucun droit sur les boutiques (par exemple pour y attribuer un rôle). Un compte désactivé, ou un rôle sur un site désactivé, ne donne aucune permission.
- **`user:create-admin`** : attribue `director`, crée le site en type `headquarters`, demande un code PIN (avec confirmation).

### 3. Utilisateurs

Écran **Administration › Utilisateurs** (`/admin/users`) : nom, identifiant (e-mail), poste, site, statut (Actif / Désactivé / Verrouillé), dernière connexion ; filtres site et poste.

- **Création** (`/admin/users/create`) : Action `CreateUserWithRole`, qui appelle `CreateUser` puis `AssignRole` dans une seule transaction (tout ou rien). Création et rôle **uniquement sur le central**, comme le prévoit l'architecture.
- **PIN** : 4 à 6 chiffres, obligatoire à l'écran, haché en Argon2id dans `users.pin_hash`. Il n'apparaît jamais en clair, ni dans l'audit, ni dans l'outbox (seul le hachage y est, comme pour le mot de passe). La connexion par PIN n'est pas dans ce lot.
- **Désactivation / réactivation** : Actions `DeactivateUser` et `ReactivateUser` (audit + outbox, version incrémentée, central uniquement, jamais de suppression, impossible de se désactiver soi-même). Un compte désactivé ne peut plus se connecter. S'il est connecté, il est déconnecté à la requête suivante (middleware `EnsureUserIsActive`).
- **Verrouillage** : au 5e échec consécutif (`pain_dore.security.max_failed_logins`), le compte est verrouillé jusqu'au déverrouillage (`UnlockUser`, permission `identity.user.manage`, donc le directeur). Une connexion réussie remet le compteur à zéro et enregistre `last_login_at`. Le limiteur Laravel par IP + e-mail est conservé, relevé à 10 essais, contre les essais sur des adresses inexistantes.

### 4. Rôles & droits

Écran `/admin/roles` (lecture seule), tableau « Rôle | Écrans accessibles » calculé depuis les permissions réelles en base (`Accounts::roles()` + `Screens::accessibleWith()`).

### 5. Sites et emplacements

- `sites.type` (`headquarters`, `production`, `shop`, contrainte CHECK) et `sites.is_active`. Actions `SaveSite` (création et modification ; le code est figé) et `ChangeSiteStatus` (désactivation / réactivation, rien n'est supprimé). Toutes réservées au central, avec audit et outbox.
- `warehouses.type` (8 types, contrainte CHECK), enum `Inventory\Domain\WarehouseType`.
- Écran `/admin/sites` : une carte par site avec ses emplacements (code + libellé).
- **Pas d'accès croisé aux tables** : Identity lit les emplacements par un nouveau contrat `Shared\Application\Contracts\StorageLocations`, implémenté par Inventory (`DatabaseStorageLocations`). Inventory lit les sites par `Identity\Application\Sites`. Les tests d'architecture passent.
- **DemoSeeder** : DG (Direction Générale), SITE1 (Unité de production et magasin central, avec MAG-MP, MAG-S1, CF-01, ATL-B, ATL-P, ATL-YG, STK-PF, STK-V1), SITE2 (Boutique A), SITE3 (Boutique B), et un compte par rôle. Il reste idempotent.

### 6. Accueil par rôle

`/dashboard` redirige vers `/overview` (tableau de bord DG, vide avec son `PageHeader`) si l'utilisateur a la vue Direction (directeur, contrôleur). Sinon, il va vers `/home` : « Bonjour Prénom », poste · site, et raccourcis vers ses écrans, ou « Vos écrans arrivent avec les prochaines livraisons ». `/` redirige vers `/dashboard`.

## URL des écrans

| Écran | URL | Accès |
|---|---|---|
| Connexion | `/login` | tous |
| Accueil | `/home` | tout compte connecté |
| Tableau de bord DG | `/overview` | `identity.scope.all_sites` |
| Utilisateurs | `/admin/users` | `identity.user.manage` (gestion), `identity.user.view` (lecture, limitée à ses sites) |
| Nouveau compte | `/admin/users/create` | `identity.user.manage` |
| Rôles & droits | `/admin/roles` | `identity.role.view` |
| Sites & emplacements | `/admin/sites` | `identity.site.manage` (gestion), `identity.site.view` (lecture, limitée à ses sites) |
| Mon compte | `/settings/profile`, `/settings/password` | tout compte connecté |

## Comment tester en local

Création de comptes, désactivation et gestion des sites exigent le mode central.

```powershell
php artisan migrate
php artisan db:seed --class="Database\Seeders\DemoSeeder"
```

Puis, dans `.env` : `APP_ROLE=central` et `PAIN_DORE_SITE_ID=` (vide), et lancer `php artisan serve`. Pour ne pas toucher au `.env`, depuis Git Bash : `APP_ROLE=central PAIN_DORE_SITE_ID= php artisan serve`. Les variables du processus priment sur le `.env`.

Comptes de démonstration (mot de passe et PIN : variables `DEMO_PASSWORD` et `DEMO_PIN` du serveur) : `directeur@`, `controleur@`, `achats@`, `gerant@`, `magasinier.central@`, `magasinier.site@`, `boulanger@`, `enfourneur@`, `patissiere@`, `boutiquier@`, `caissiere@`, `livreur@` suivis de `paindore.demo`.

En mode `site`, les écrans restent consultables, mais « Nouveau compte » est remplacé par une mention, et les Actions refusent avec « … uniquement en ligne, sur le central. »

**Vérifié dans le navigateur** (mode central, compte directeur) : connexion, Utilisateurs, Sites & emplacements, Rôles & droits. **Non vérifié visuellement** : le tiroir en dessous de 1024 px (la fenêtre de test n'a pas pu être redimensionnée). Le code est en place, mais il faut le contrôler sur une tablette.

## Écarts et pourquoi

1. **Maquette et cahier des charges B.3 absents du dépôt** : le travail suit la description de votre demande. Les tailles non précisées (fond de page `#F8FAFC`, fonds clairs des badges success / danger / info, titre de page 24 px) sont des choix de ma part, à comparer avec la maquette.
2. **Bouton principal de l'application en `#C96A12`** et non `#F28A2E` : un texte blanc sur `#F28A2E` n'atteint pas un contraste lisible (environ 2,6:1). `#F28A2E` sert aux focus, à la marque et à la barre de progression.
3. **Séparateurs** : `formatFcfa` utilise une espace fine insécable entre les milliers et une espace insécable avant « FCFA », pour qu'un montant ne se coupe jamais en fin de ligne. Le rendu est « 418 000 FCFA ».
4. **Lecture pour le gérant et le contrôleur** : la demande réserve Utilisateurs à `identity.user.manage` et Sites à `identity.site.manage`. Pour que la « lecture de son site et de son équipe » (gérant) et la « lecture » (contrôleur) aient un écran, ces deux écrans s'ouvrent aussi en lecture seule avec `identity.user.view` et `identity.site.view`, limités aux sites d'affectation (sauf vue Direction). Les actions restent réservées aux permissions `manage`.
5. **Écrans des magasiniers et des autres rôles** : leurs permissions (mouvements, inventaires, consultation des produits) existent, mais aucun écran de la semaine 2 ne les utilise. Leur accueil affiche donc « Vos écrans arrivent avec les prochaines livraisons ».
6. **`locked_until` remplacé par `locked_at`** : le verrou ne s'arrête pas avec le temps, il dure jusqu'au déverrouillage par le directeur. La colonne n'avait jamais été utilisée.
7. **Tests du kit modifiés** (comportement voulu) : la déconnexion redirige vers `/login` et non plus vers `/` ; `/dashboard` redirige au lieu de répondre 200. La factory `User` fixe `is_active = true`.
8. **`phpunit.xml(.dist)`** : `PAIN_DORE_SITE_ID` est forcé à vide pour les tests. Le `.env` local contient `PAIN_DORE_SITE_ID=COT01`, un code et non un UUID, qui faisait échouer toute vérification de droit sans site explicite.
9. **Locale** : `config/app.php` fixe `locale = 'fr'`, quel que soit le `.env`, et `lang/fr` contient les messages de validation utilisés.
10. **Anciens entrepôts MAG / VIT** du premier site (COT01) : ils sont conservés, avec les types `central_store` et `sales_stock`. Le seeder ne supprime rien.

## État des tests

| Commande | Résultat |
|---|---|
| `vendor/bin/pest` | 120 réussis, 1 ignoré (test de concurrence : pcntl absent sous Windows, exécuté en CI), 633 assertions |
| `vendor/bin/phpstan analyse` (niveau 8) | aucune erreur |
| `vendor/bin/pint --test` | OK |
| `npm run types` (`tsc --noEmit`, nouveau script) | aucune erreur (les 3 erreurs du kit ont disparu avec la réécriture des pages) |
| `npm run build` | OK |

Nouveaux tests : `RolesAndPermissionsTest`, `CreateUserWithRoleTest`, `UserStatusTest`, `SiteActionsTest`, `LoginTest`, `AdminRoutesTest` (chaque route : visiteur, accès refusé, nominal), `StorageLocationsTest`, plus les compléments de `CreateUserTest`, `CreateAdminCommandTest` et `DemoSeederTest`.

**Durée** : 166 s pour la suite complète en local. Près d'une minute vient du `migrate:fresh` initial : les DDL sont lentes sur le MariaDB de ce poste.

## Points à décider

1. **Permission `identity.scope.all_sites`** : elle porte à la fois « droits valables sur tous les sites » et « accès au tableau de bord DG ». Faut-il deux permissions distinctes quand le module de pilotage arrivera ?
2. **Identifiant de connexion** : c'est l'adresse e-mail. Le personnel des boutiques n'en a pas toujours. Faut-il un identifiant court (ex. `afi.b2`) avant le lot de connexion par PIN ?
3. **Verrouillage et synchronisation** : le verrou est posé sur l'instance où ont eu lieu les échecs, et les événements `identity.user.locked` / `unlocked` partent dans l'outbox. Un déverrouillage fait sur le central ne sera appliqué au site qu'une fois la synchronisation en place. D'ici là, il faut déverrouiller sur le site concerné.
4. **Hachages dans l'outbox** : `pin_hash` rejoint `password_hash` dans `identity.user.created`. À confirmer avec la protection du canal de synchronisation.
5. **Emplacements des boutiques** : la demande n'en liste que pour le SITE1. Faut-il un stock de vente (STK-V2, STK-V3) pour la Boutique A et la Boutique B ?
6. **Création d'emplacements** : l'écran les affiche, mais ne permet pas d'en créer ou d'en modifier (hors périmètre). À prévoir avec les écrans Inventory.
7. **Le dernier directeur** : on ne peut pas se désactiver soi-même ni désactiver un site où l'on a un rôle. En revanche, rien n'empêche un directeur d'en désactiver un autre. Faut-il interdire la désactivation du dernier compte `director` actif ?
8. **`.env` local** : `PAIN_DORE_SITE_ID=COT01` n'est pas valide (UUID attendu). Le vider, ou y mettre l'id du site affiché par `user:create-admin`.
9. **Pagination** de la liste des utilisateurs : absente (quelques dizaines de comptes attendus).
