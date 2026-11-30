# Rapport d'installation du socle Le Pain Doré

Date : 30/11/2026. Environnement : Windows 10, PHP 8.4.25, Composer 2.11.3, Node 24.22.1, MariaDB 11.4.14.

## État final

| Commande | Résultat |
|---|---|
| `php artisan migrate` | OK : 7 migrations (users, cache, jobs, identity, catalog, inventory, sync) |
| `php artisan db:seed --class="App\Modules\Identity\Database\Seeders\IdentitySeeder"` | OK : 18 permissions, 5 rôles, 42 liaisons rôle-permission. Relancé une seconde fois sans doublon (idempotent) |
| `php artisan migrate:rollback` | OK : les 7 migrations sont annulées, il ne reste que la table `migrations` |
| `php artisan migrate` (après le rollback) | OK |
| `vendor/bin/pest` | 40 tests réussis, 1 ignoré (111 assertions) |
| `vendor/bin/phpstan analyse` (niveau 8) | Aucune erreur |
| `vendor/bin/pint --test` | OK |

Le test ignoré est le test de concurrence (« reste exact sous 25 sorties simultanées »). Il exige l'extension `pcntl`, qui n'existe pas sous Windows. Il tournera dans la CI GitHub (Linux).

La base de développement `pain_dore` est migrée et seedée. La base de test `pain_dore_test` est créée.

## Ce qui a échoué et ce qui a été corrigé

### 1. `setup.sh` (dans `./pain-dore`, hors du dépôt git, donc non commité)

- **Composer bloqué** : `composer create-project` est resté figé plus de 10 minutes après « Generating optimized autoload files », sur une connexion réseau en état CLOSE_WAIT vers packagist. Correction : `COMPOSER_NO_AUDIT=1`, et `--no-scripts` sur `create-project`. Les scripts utiles (copie du `.env`, `package:discover`, `key:generate`) sont relancés explicitement. Le kit lançait aussi un `migrate` sur SQLite, inutile ici.
- **Chemin relatif** : avec `./pain-dore-app`, le script faisait `cd "$TARGET"` puis `cp -R … "$TARGET/"`. La copie partait donc dans `pain-dore-app/pain-dore-app`. Correction : le chemin est rendu absolu juste après la création du projet.
- **Plugin Pest** : `composer config allow-plugins.pestphp/pest-plugin true` est ajouté avant le `composer require`, qui sinon peut être bloqué en mode `--no-interaction`.
- **Version du kit** : la contrainte `laravel/react-starter-kit:^1.0` est explicite. La v1.0.1 est la dernière version publiée pour Laravel 12.

Après correction, le script a terminé avec le code 0. Il reste lent (plusieurs minutes de réseau), mais il ne bloque plus.

### 2. Identifiants MariaDB

Le `phpunit.xml` du socle est versionné et contient les identifiants de la CI (`root` / `root`). Y écrire le mot de passe local aurait cassé la CI et exposé ce mot de passe dans git. Correction :

- `phpunit.xml.dist` est versionné, avec les identifiants de la CI ;
- `phpunit.xml` est local, ajouté au `.gitignore`, et contient les identifiants du poste. PHPUnit et Pest le lisent en priorité.

`DB_*` est renseigné dans `.env`, qui n'est pas versionné.

### 3. Identifiants en VARBINARY(16) au lieu de BINARY(16)

Ce bug ne faisait échouer aucun test. Dans Laravel 12, `binary($col, 16)` génère un `VARBINARY(16)`, et les 84 colonnes d'identifiant l'étaient. Correction : `fixed: true` dans les macros `uuidPrimary`, `uuidRef` et `commonColumns`, et dans toutes les colonnes `binary(…, 16)` des migrations. Vérifié dans `information_schema` : 84 colonnes en `binary(16)`.

### 4. Tests du kit en échec (10 au premier lancement de Pest)

- **8 tests « Vite manifest not found »** : le front n'était pas compilé. Correction locale : `npm ci && npm run build`. Dans `ci.yml`, le build front passait après les tests ; il est maintenant placé avant.
- **« email verification status is unchanged… »** : vrai bug. `Rule::unique(User::class)->ignore($user->id)` comparait la colonne `users.id` (binaire) à l'UUID texte, et l'utilisateur entrait en conflit avec son propre e-mail. Correction dans `ProfileUpdateRequest` : la règle exclut l'utilisateur par une clause `where` sur son id converti en binaire. Ce test a ensuite été retiré avec la vérification d'e-mail (voir la section « Décisions prises »).
- **« user can delete their account »** : le test attendait une suppression physique, alors que le modèle `User` utilise `SoftDeletes`. Ce test a été retiré avec l'auto-suppression (voir la section « Décisions prises »).
- **`tests.yml` du kit supprimé** : ce workflow lançait PHPUnit sans service MariaDB, alors que `phpunit.xml.dist` pointe vers MariaDB. Il échouait à coup sûr et faisait doublon avec `ci.yml`.

### 5. Pint

72 fichiers ne respectaient pas les règles : surtout l'absence de `declare(strict_types=1)` dans le kit, les migrations et la config, plus des mises en forme du preset laravel. Pint a été appliqué, sans changement de comportement. Les tests ont été relancés ensuite : aucune régression.

### 6. PHPStan niveau 8 (34 erreurs)

Toutes les erreurs sont corrigées par du typage réel, sans `@phpstan-ignore` ni baseline.

Dans le socle :

- `RecordStockMovement` : l'info produit est vérifiée non nulle dans une variable locale, puis rangée dans le tableau.
- `Transaction::run` et `afterCommit` prennent une `Closure` au lieu d'un `callable`, comme l'attend `DB::transaction`.
- `UuidBuilder` : les signatures de `whereIn` et `whereNotIn` sont typées.
- Le builder binaire est déclaré par la propriété standard `protected static string $builder = UuidBuilder::class` (dans `BaseModel` et `User`), au lieu d'une surcharge non générique de `newEloquentBuilder`. Vérifié : les deux modèles utilisent bien `UuidBuilder`.

Dans le kit :

- `Controller::currentUser()` renvoie un utilisateur typé (`AuthenticationException` sinon). Il remplace `$request->user()`, nullable, dans les contrôleurs d'authentification et de paramètres.
- `HandleInertiaRequests` : la citation est découpée sans valeur nulle possible.
- `LoginRequest` : `Stringable::lower()` remplace `Str::lower(Stringable)`.

## Décisions prises

Décisions validées par vous :

1. **Pas d'auto-suppression du compte.** Route `DELETE settings/profile`, méthode `destroy`, composant `delete-user.tsx` et 2 tests retirés. La suppression physique est incompatible avec `SoftDeletes`, avec la synchronisation des comptes vers les sites et avec la clé étrangère `user_site_roles → users`.
2. **Pas de vérification d'e-mail.** Routes, 3 contrôleurs, écran `verify-email.tsx`, bloc « email unverified » du profil, `EmailVerificationTest` et le test « email verification status is unchanged » retirés. Cela règle aussi la dernière erreur PHPStan : l'événement `Verified` recevait un `User` qui n'implémente pas `MustVerifyEmail`.
3. **Pas d'inscription publique.** Route `/register`, `RegisteredUserController`, écran `register.tsx`, liens « Sign up » et « Register », et `RegistrationTest` retirés. Les comptes sont créés par un administrateur (permission `identity.user.manage`).

Conservés : la connexion, la déconnexion, la confirmation du mot de passe et la réinitialisation du mot de passe par e-mail.

Décision technique de ma part : quand l'e-mail du profil change, `email_verified_at` est toujours remis à `null`. Ce comportement est sans effet aujourd'hui, mais `test_profile_information_can_be_updated` le vérifie, et je n'ai pas voulu modifier ce test.

Aucun test du socle (Arch, Unit, Inventory) n'a été modifié ou affaibli.

## Commits créés (`git log --oneline`)

```
4349c13 Auth : comptes gérés par l'administrateur uniquement
e2c8e4d PHPStan niveau 8 : typage du socle et du kit
0c56a1f Style : application de Pint (strict_types partout, preset laravel)
e393ac6 Kit : unicité de l'e-mail avec ids binaires, CI dans le bon ordre
10c0fa7 Migrations : identifiants en BINARY(16) et non VARBINARY(16)
c39b5bb Config : phpunit.xml.dist versionné (identifiants CI), phpunit.xml local ignoré
48957d5 Socle Le Pain Doré : modules Identity, Catalog, Inventory, Sync
```

`48957d5` est le commit initial créé par `setup.sh`. Les 6 suivants sont les lots de corrections.

## Points restants ou à décider

1. **Corriger `setup.sh` dans `./pain-dore`** : ce dossier n'est pas un dépôt git, donc la correction n'y est pas commitée. Il faudra la reporter là où le socle est versionné. Les autres corrections (BINARY(16), Pint, PHPStan, CI) n'existent que dans `pain-dore-app` : un nouveau lancement de `setup.sh` depuis le socle d'origine les perdrait.
2. **Test de concurrence** : il n'a pas tourné localement (pas de `pcntl` sous Windows). Il faut vérifier qu'il passe au premier run de la CI GitHub.
3. **Version de PHP en CI** : `ci.yml` utilise PHP 8.3, mais `composer.lock` a été généré sous PHP 8.4. À surveiller au premier push. Si un paquet exige 8.4, il faudra passer la CI en 8.4 ou ajouter `config.platform.php` dans `composer.json`.
4. **Erreurs front déjà présentes dans le kit**, non vérifiées par la CI (`package.json` n'a pas de script `types`) :
   - `tsc --noEmit` relève 3 erreurs dans `login.tsx`, `reset-password.tsx` et `welcome.tsx` ;
   - `prettier --check` signale `app-header.tsx` et `ssr.jsx`.

   À corriger, ou à accepter avant d'ajouter un script `types`.
5. **`lint.yml` du kit, conservé** : il lance `pint` en mode correction (pas `--test`) et `npm run lint` avec `--fix`. Il ne fait donc jamais échouer la CI. À garder, adapter ou supprimer, selon votre choix.
6. **`APP_TIMEZONE=UTC` en double dans `.env` et `.env.example`** : la ligne existe dans le kit et `setup.sh` la rajoute. C'est sans effet (même valeur), mais à nettoyer dans `env.additions`.
7. **Création des comptes** : sans inscription publique, il n'existe encore aucun moyen de créer le premier administrateur. Il faudra une commande (par exemple `user:create-admin`) ou un écran de gestion des comptes (lot Identity, déjà prévu dans le README).
8. **Audit Composer** : il a été désactivé pendant l'installation. Lancer `composer audit` à part.
