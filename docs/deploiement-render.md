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
2. **DemoSeeder seulement si la base est vide** (aucun utilisateur) : comptes de démo, mot de passe `Demo@2026` ;
   une démo d'avant le 08/12/2026 (sans caissière sur SITE-01) est complétée une fois par le même seeder ;
3. `storage:link`, `config:cache`, `route:cache`, `view:cache`.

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

## Vider les données de démonstration

`php artisan demo:purge` (Render → `paindore` → **Shell**) : confirmation, puis saisie du nom de la base. Le Shell
n'est pas disponible sur l'offre gratuite : à défaut, supprimer et recréer la base `paindore-db`.
