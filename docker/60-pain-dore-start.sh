#!/bin/sh
# Démarrage du conteneur (Render) : exécuté par l'entrypoint de serversideup/php avant Nginx et PHP-FPM.
set -e
cd /var/www/html

# Adresse publique fournie par Render si APP_URL n'est pas renseignée.
if [ -z "${APP_URL:-}" ] && [ -n "${RENDER_EXTERNAL_URL:-}" ]; then
    export APP_URL="$RENDER_EXTERNAL_URL"
fi

php artisan migrate --force --no-interaction

# Remise à zéro de la démo si DEMO_RESET porte un nouveau jeton (une fois par jeton, refusée en production).
# Un échec n'empêche pas le démarrage : l'application repart avec les données existantes.
if [ -n "${DEMO_RESET:-}" ]; then
    php artisan demo:reset "$DEMO_RESET" --no-interaction \
        || echo "[pain-dore] Réinitialisation de la démo non faite : voir les lignes ci-dessus"
fi

# Données de démonstration si la base est vide (aucun utilisateur), ou pour compléter une démo d'avant le
# 08/12/2026 (compte directeur@paindore.demo présent, caissiere.site1@paindore.demo absent).
USERS=$(php artisan tinker --execute='echo "PD_USERS=".DB::table("users")->count();' 2>/dev/null | grep -o 'PD_USERS=[0-9]*' | cut -d= -f2)
if [ "${USERS:-}" = "0" ]; then
    echo "[pain-dore] Base vide : chargement du DemoSeeder"
    php artisan db:seed --class='Database\Seeders\DemoSeeder' --force --no-interaction
elif php artisan tinker --execute='echo "PD_OLD_DEMO=".(int) (DB::table("users")->where("email", "directeur@paindore.demo")->exists() && ! DB::table("users")->where("email", "caissiere.site1@paindore.demo")->exists());' 2>/dev/null | grep -q 'PD_OLD_DEMO=1'; then
    echo "[pain-dore] Ancienne démo : ajout des nouveaux comptes et données"
    php artisan db:seed --class='Database\Seeders\DemoSeeder' --force --no-interaction \
        || echo "[pain-dore] Démo non complétée : l'application démarre avec les données existantes"
else
    echo "[pain-dore] Base déjà remplie (${USERS:-?} utilisateurs) : pas de données de démo"
fi

php artisan storage:link --force >/dev/null 2>&1 || true
php artisan config:cache
php artisan route:cache
php artisan view:cache
