# Création du premier administrateur et données de démonstration

Date : 30/11/2026.

## Démarrage rapide

À lancer depuis **PowerShell ou cmd**, dans `C:\develop\Boulangerie\pain-dore-app` :

```powershell
php artisan user:create-admin
php artisan db:seed --class="Database\Seeders\DemoSeeder"
php artisan serve
```

Puis ouvrir **http://127.0.0.1:8000/login** et se connecter avec l'e-mail et le mot de passe saisis à la première commande. Après connexion, l'application affiche le tableau de bord (`/dashboard`).

Remarques :

- **Masquage du mot de passe** : sous Windows, la saisie n'est masquée qu'en PowerShell ou cmd. Dans Git Bash (mintty), Symfony ne peut pas masquer la saisie et l'afficherait en clair.
- **Ordre des commandes** : `user:create-admin` d'abord, car les entrepôts de démonstration sont créés sur le premier site. Si le seeder est lancé avant, il crée le catalogue et signale qu'aucun entrepôt n'a été créé. Il suffit alors de le relancer, puisqu'il est idempotent.
- **Assets front** : ils sont déjà compilés dans `public/build`, donc `php artisan serve` suffit. Pour modifier le front avec rechargement à chaud, lancer en plus `npm run dev` dans un second terminal.
- **`composer run dev`** : cette commande, prévue par le kit, ne fonctionne pas entièrement sous Windows. Elle démarre `php artisan pail`, qui exige l'extension pcntl.
- **Réinitialisation du mot de passe** : avec `MAIL_MAILER=log`, l'e-mail de réinitialisation n'est pas envoyé. Il est écrit dans `storage/logs/laravel.log`.
- **Vérification faite** : avec `php artisan serve`, `/login` répond 200, `/dashboard` redirige vers `/login` quand on n'est pas connecté, et `/register` répond 404 (inscription publique retirée).

## Ce qui a été créé

### 1. Action `CreateUser`

Fichier : `app/Modules/Identity/Application/Actions/CreateUser.php`, avec le DTO `Application/Data/UserData.php`.

Déroulement, selon le modèle de `RecordStockMovement` :

1. **Contrôle d'accès** : `Authorizer::ensure($actorId, identity.user.manage)`.
2. **Validation hors transaction** : nom obligatoire, e-mail valide normalisé (espaces retirés, minuscules), mot de passe de 8 caractères au moins.
3. **`Transaction::run`** :
   - contrôle de l'unicité de l'e-mail, comptes supprimés (soft delete) compris, car la contrainte UNIQUE porte sur toute la table ;
   - création par Eloquent : le mot de passe est **haché par le cast `'hashed'`** (Argon2id, `HASH_DRIVER=argon2id`) ;
   - écriture dans `audit_logs`, **sans le mot de passe** ;
   - événement outbox `identity.user.created`.
4. **Doublon** : une adresse déjà prise lève `BusinessRuleViolation` (réponse 422 en HTTP). Une création simultanée de la même adresse est aussi interceptée : l'erreur de contrainte UNIQUE est convertie en `BusinessRuleViolation`.

**Auteur nul (`$actorId = null`)** : c'est le cas de l'amorçage, quand aucun compte n'existe encore pour autoriser l'opération. Ce mode n'est accepté qu'en console ; depuis une requête HTTP, l'Action lève `AuthorizationException`.

**Payload outbox** : il contient le **hachage** du mot de passe (`password_hash`), jamais le mot de passe en clair. Le commentaire de la migration `users` prévoit en effet que le hachage soit synchronisé vers les sites pour permettre la connexion hors ligne.

### 2. Commande `user:create-admin`

Fichiers : `app/Modules/Identity/Infrastructure/Console/CreateAdminCommand.php` et `Application/Actions/BootstrapAdmin.php`.

Questions posées dans l'ordre :

1. code du site ;
2. nom du site, seulement si le code n'existe pas encore (sinon la commande affiche le site existant) ;
3. nom de l'administrateur ;
4. e-mail ;
5. mot de passe, masqué, 8 caractères minimum, avec confirmation.

Chaque saisie invalide est redemandée, trois fois au plus. La commande refuse le mode `--no-interaction`.

Avant les questions, la commande relance `IdentitySeeder`, qui est idempotent, pour garantir que le rôle `admin` existe.

**Choix d'architecture** : la commande ne fait que poser les questions. Les écritures sont dans l'Action `BootstrapAdmin`, conformément à la règle « écritures uniquement via des Actions ». Dans une seule transaction, cette Action :

- crée le site s'il n'existe pas, avec audit et outbox `identity.site.created` ;
- crée l'utilisateur **via `CreateUser`** ;
- écrit directement le rôle `admin` dans `user_site_roles`, avec audit et outbox `identity.role.assigned`. `AssignRole` est réservée au central et exige un acteur déjà administrateur.

Si une étape échoue (par exemple un e-mail déjà pris), rien n'est écrit : ni site, ni compte, ni rôle.

En mode `APP_ROLE=site` sans `PAIN_DORE_SITE_ID`, la commande affiche à la fin l'id du site à renseigner dans `.env` pour activer le filtrage par site.

### 3. Données de démonstration

**Écart avec la demande, pour respecter les règles 5 et 7 du socle.** Les entrepôts appartiennent au module Inventory, et les sites au module Identity. Un seeder du module Catalog ne peut donc pas les écrire, et le test d'architecture interdit à Catalog de dépendre d'Inventory. La création est donc répartie en trois seeders :

| Seeder | Contenu |
|---|---|
| `App\Modules\Catalog\Database\Seeders\DemoSeeder` | 4 unités (kg, g, L, pièce `pc`), 3 catégories (Pains, Viennoiseries, Matières premières), 5 matières premières (farine T55, sucre, beurre, levure, sel, avec seuils d'alerte), 4 produits finis (baguette, pain de mie, croissant, pain au chocolat), avec leur prix enseigne |
| `App\Modules\Inventory\Database\Seeders\DemoSeeder` | 2 entrepôts (`MAG` Magasin, `VIT` Vitrine) sur le premier site |
| `Database\Seeders\DemoSeeder` (niveau application) | Enchaîne `IdentitySeeder`, le seeder Catalog et le seeder Inventory : **c'est celui à lancer** |

Le premier site est lu par une nouvelle interface publique d'Identity, `App\Modules\Identity\Application\Sites` (`firstId()`, `findByCode()`). Inventory n'accède donc jamais à la table `sites`.

Les trois seeders sont **idempotents** : une donnée déjà présente (même code d'unité, même nom de catégorie, même SKU, même entrepôt sur le site, prix enseigne existant) est conservée telle quelle.

Prix de démonstration en F CFA, purement indicatifs :

| Produit | Prix |
|---|---|
| Baguette | 250 |
| Pain de mie | 1 000 |
| Croissant | 400 |
| Pain au chocolat | 500 |

### Tests ajoutés

`app/Modules/Identity/Tests/CreateUserTest.php` :

- cas nominal : e-mail normalisé, hachage Argon2id vérifié par `Hash::check`, `created_by` renseigné, audit sans mot de passe, outbox avec le hachage et jamais le mot de passe en clair ;
- e-mail en double refusé, quelle que soit la casse, sans aucune écriture ;
- adresse d'un compte supprimé refusée ;
- refus sans la permission `identity.user.manage` (caissier) ;
- mot de passe de moins de 8 caractères refusé ;
- atomicité : une panne de l'outbox ne laisse ni compte, ni audit.

`app/Modules/Identity/Tests/CreateAdminCommandTest.php` :

- création du site, de l'administrateur et de son rôle (le résolveur confirme `identity.user.manage` sur ce site), avec un mot de passe trop court redemandé ;
- rattachement à un site existant sans le recréer ;
- e-mail déjà pris : échec de la commande et aucune écriture.

`tests/Feature/DemoSeederTest.php` :

- contenu attendu (4 unités, 3 catégories, 9 produits, 4 prix, 2 entrepôts) et comptes identiques après un second passage ;
- pas d'entrepôt tant qu'aucun site n'existe.

### Autres modifications

- `Id::toBytes()` et `Id::fromBytes()` ont un type de retour conditionnel : non nul si l'entrée n'est pas nulle. C'est utile à PHPStan dans tout le socle.
- `@property string|null $created_by` est ajouté sur le modèle `User`.

## État final

| Commande | Résultat |
|---|---|
| `vendor/bin/pest` | 51 tests réussis, 1 ignoré (concurrence, pcntl absent sous Windows, exécuté en CI), 179 assertions |
| `vendor/bin/phpstan analyse` (niveau 8) | Aucune erreur |
| `vendor/bin/pint --test` | OK |

Aucun test existant n'a été modifié.

## Points à décider

1. **Prix de démonstration** : 250, 1 000, 400 et 500 F CFA sont des valeurs indicatives, à remplacer par les vrais prix.
2. **Synchronisation du hachage du mot de passe** : le payload outbox `identity.user.created` le contient, comme prévu par la migration `users`. À confirmer, ainsi que la protection du canal de synchronisation (HMAC prévu, HTTPS).
3. **`PAIN_DORE_SITE_ID`** : sur un serveur de site, il faut l'écrire dans `.env` après la création du site. La commande `site:register`, prévue au README, devra s'en charger.
4. **Création des autres comptes** : `CreateUser` est prête, mais l'écran de gestion des comptes (lot Identity du README) reste à faire.
