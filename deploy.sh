#!/bin/bash
# Mise à jour du central sur PlanetHoster N0C (à lancer dans ~/pain-dore).
# Le compte reste en PHP 7.3 : on appelle PHP 8.4 par son chemin, avec les extensions du sélecteur.
# Les assets ne sont PAS compilés ici : envoyer public/build depuis un poste (voir docs/serveur-production.md).
set -euo pipefail
cd "$(dirname "$0")"

PHP="/opt/alt/php84/usr/bin/php"
export PHP_INI_SCAN_DIR="/opt/alt/php84/link/conf:/etc/cl.php.d/alt-php84"
export GIT_SSH_COMMAND="ssh -i $PWD/.deploy/github -o IdentitiesOnly=yes -o UserKnownHostsFile=$PWD/.deploy/known_hosts"

git pull --ff-only
"$PHP" composer.phar install --no-dev --optimize-autoloader --no-interaction
"$PHP" artisan migrate --force
"$PHP" artisan config:cache
"$PHP" artisan route:cache
"$PHP" artisan view:cache

echo
echo "Rappel : envoyer les assets construits en local si le front a changé :"
echo "  npm run build && scp -P 5022 -i ~/.ssh/n0c-pain-dore -r public/build public/sw.js public/workbox-*.js public/manifest.webmanifest ahodxant@node17-eu.n0c.com:pain-dore/public/"
