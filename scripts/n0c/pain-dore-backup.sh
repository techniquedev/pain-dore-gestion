#!/bin/bash
# Sauvegarde nocturne de la base du central (N0C). À copier dans ~/pain-dore-backup.sh (chmod 700).
# Mot de passe lu dans ~/pain-dore/.pgpass (droits 600, format hôte:port:base:utilisateur:mot_de_passe).
set -euo pipefail

DB="ahodxant_paindore"
DB_USER="ahodxant_paindore_app"
DEST="$HOME/backups/pain-dore"
export PGPASSFILE="$HOME/pain-dore/.pgpass"

mkdir -p "$DEST"
chmod 700 "$DEST"
FILE="$DEST/paindore-$(date +%Y%m%d-%H%M%S).sql.gz"
pg_dump -h localhost -p 5432 -U "$DB_USER" --no-owner --no-privileges "$DB" | gzip -9 > "$FILE"
chmod 600 "$FILE"

# Garde 14 jours
find "$DEST" -name 'paindore-*.sql.gz' -type f -mtime +14 -delete
