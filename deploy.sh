#!/bin/bash
# Mise à jour du central sur PlanetHoster N0C (à lancer dans ~/pain-dore).
# PHP 8.4 appelé par son chemin, pour ne pas dépendre du sélecteur N0C du compte.
# Les assets ne sont PAS compilés ici : envoyer public/build depuis un poste (voir docs/serveur-production.md).
set -euo pipefail
cd "$(dirname "$0")"

PHP="/opt/alt/php84/usr/bin/php"
# Dépôt public, cloné en HTTPS : la clé de déploiement ne sert que si le dépôt redevient privé.
if [ -f "$PWD/.deploy/github" ]; then
    export GIT_SSH_COMMAND="ssh -i $PWD/.deploy/github -o IdentitiesOnly=yes -o UserKnownHostsFile=$PWD/.deploy/known_hosts"
fi

# 1. Sauvegarde juste avant : si une migration échoue, c'est elle qu'on restaure (docs/serveur-production.md).
BACKUP="$HOME/pain-dore-backup.sh"
if [ ! -x "$BACKUP" ]; then
    echo "Sauvegarde introuvable ($BACKUP) : mise à jour annulée." >&2
    exit 1
fi
"$BACKUP"

# 2. Maintenance pendant la mise à jour : aucune vente ni réception ne s'écrit pendant que le schéma change.
#    En cas d'échec, le site reste en maintenance : vérifier, restaurer si besoin, puis « php artisan up ».
trap 'echo >&2; echo "ÉCHEC : le site reste en maintenance. Voir docs/serveur-production.md (restauration)." >&2' ERR
"$PHP" artisan down --retry=60

git pull --ff-only
"$PHP" composer.phar install --no-dev --optimize-autoloader --no-interaction
"$PHP" artisan migrate --force
"$PHP" artisan config:cache
"$PHP" artisan route:cache
"$PHP" artisan view:cache

# 3. Contrôles de cohérence avant de rouvrir.
"$PHP" artisan inventory:verify
"$PHP" artisan sales:verify

"$PHP" artisan up

echo
echo "Rappel : envoyer les assets construits en local si le front a changé :"
echo "  npm run build && rsync -az -e 'ssh -p 5022 -i ~/.ssh/n0c-pain-dore' public/build public/sw.js public/workbox-*.js public/manifest.webmanifest utktmuez@node173-eu.n0c.com:pain-dore/public/"
