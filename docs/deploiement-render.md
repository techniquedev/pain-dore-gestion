# Déploiement de recette sur Render (offre gratuite)

Le déploiement sur PlanetHoster N0C est suspendu (domaine sans DNS, compte bloqué en PHP 7.3 pour le web : voir
docs/serveur-production.md). En attendant, la recette tourne sur Render.

- **Service web** `paindore` : Docker (`Dockerfile`), région Frankfurt, offre gratuite, contrôle de santé `/up`.
- **Base** `paindore-db` : PostgreSQL 16 gratuite, reliée par `DB_URL`.
- **Fichiers** : `render.yaml` (Blueprint), `Dockerfile`, `.dockerignore`, `docker/60-pain-dore-start.sh`.

## Première mise en ligne

1. Sur un poste du projet, générer la clé d'application et la garder sous la main (ne jamais la commiter) :
   `php artisan key:generate --show` → une valeur `base64:…`.
2. Render → **New** → **Blueprint**.
3. Connecter GitHub si demandé, puis choisir le dépôt **techniquedev/pain-dore-gestion**, branche **main**.
   Render lit `render.yaml` et propose le service `paindore` et la base `paindore-db`.
4. Render demande la valeur de **APP_KEY** (variable `sync: false`) : coller la valeur `base64:…` de l'étape 1.
5. **Apply**. Render crée la base, construit l'image (5 à 10 minutes : Node puis Composer) et démarre le service.
6. Dans le service `paindore`, noter l'adresse affichée en haut (`https://paindore….onrender.com`). Si elle diffère de
   `https://paindore.onrender.com`, corriger **APP_URL** dans Environment (Save, Rebuild and Deploy).
7. Prévenir l'équipe : vérification avec curl de `/login`, d'un fichier `/build/…` et de `/manifest.webmanifest`.

## Ce que fait le démarrage du conteneur

`docker/60-pain-dore-start.sh`, à chaque démarrage :

1. `php artisan migrate --force` ;
2. si **DEMO_RESET** porte un nouveau jeton, remise à zéro de la démo (voir plus bas) ;
3. **DemoSeeder seulement si la base est vide** (aucun utilisateur) : comptes de démo, mot de passe et PIN tirés de `DEMO_PASSWORD` et `DEMO_PIN` (variables à renseigner dans Render, jamais dans le dépôt) ;
   une démo d'avant le 08/12/2026 (sans caissière sur SITE-01) est complétée une fois par le même seeder ;
4. `storage:link`, `config:cache`, `route:cache`, `view:cache`.

Journaux : sur stderr, visibles dans Render → `paindore` → **Logs**. Sessions et cache en base. HTTPS terminé par
Render : `TRUSTED_PROXIES=*` pour que Laravel génère des URL en https.

## Mises à jour

Chaque push sur `main` relance la construction et le déploiement (Auto-Deploy). Les assets sont compilés dans l'image.

## Limites de l'offre gratuite

- Le service **s'endort après 15 minutes sans visite** : la première requête prend environ une minute.
  **Avant une démonstration, ouvrir l'adresse quelques minutes avant.**
- La base gratuite **expire 30 jours après sa création** (Render prévient avant) : c'est une base de recette.
- Pas de cron : le planificateur (`schedule:run`) ne tourne pas sur Render gratuit.
- Disque non persistant : rien d'important ne doit être écrit dans `storage/` (les sessions sont en base).
  Les **photos** des produits et des réceptions sont donc perdues à chaque redéploiement ou redémarrage.

## Remettre la démo à zéro (sans Shell)

La variable **DEMO_RESET** relance `migrate:fresh` puis `DemoSeeder` **une seule fois par jeton** : le jeton est gardé
en base (table `demo_resets`), et tant qu'il ne change pas, les redémarrages suivants ne touchent à rien.

1. Render → `paindore` → **Environment** → ajouter ou modifier **DEMO_RESET** avec une valeur jamais utilisée,
   par exemple la date et l'heure : `2026-12-10-1600`.
2. **Save, Rebuild and Deploy** (ou **Save and Deploy**). Toutes les données sont effacées et la démo est rechargée
   (comptes de démo, mot de passe `DEMO_PASSWORD`).
3. Vérifier dans **Logs** : `[pain-dore] Démo réinitialisée.`

Pour une nouvelle remise à zéro, changer encore la valeur. La variable peut rester en place, ou être vidée ou supprimée.
Refusé si `APP_ENV=production` (message dans les journaux, l'application démarre quand même) : jamais sur la
production. Les photos sont perdues comme à chaque redéploiement.

## Connexion de démo en un clic : inactive sur Render

Render tourne avec `APP_ENV=staging`. `POST /demo/account` n'existe (sinon 404) qu'avec `APP_ENV=local`, une adresse
localhost et `PAIN_DORE_DEMO_LOGIN=true` (absente par défaut). Ne jamais mettre `APP_ENV=local` sur Render. Les comptes de
démo s'y utilisent par l'écran de connexion.

## Vider les données de démonstration

`php artisan demo:purge` (Render → `paindore` → **Shell**) : confirmation, puis saisie du nom de la base. Le Shell
n'est pas disponible sur l'offre gratuite : à défaut, supprimer et recréer la base `paindore-db`.
