#!/bin/bash
# Sauvegarde nocturne de la base du central (N0C). À copier dans ~/pain-dore-backup.sh (chmod 700).
# Identifiants lus dans le .env de l'application (droits 600) : aucun mot de passe recopié ailleurs.
set -euo pipefail

APP_DIR="${APP_DIR:-$HOME/pain-dore}"
DEST="${DEST:-$HOME/backups/pain-dore}"
ENV_FILE="$APP_DIR/.env"

env_value() {
    grep -E "^$1=" "$ENV_FILE" | tail -1 | cut -d= -f2- | sed -E "s/^'(.*)'\$/\\1/; s/^\"(.*)\"\$/\\1/"
}

DB="$(env_value DB_DATABASE)"
DB_USER="$(env_value DB_USERNAME)"
DB_HOST="$(env_value DB_HOST)"
DB_PORT="$(env_value DB_PORT)"
PGPASSWORD="$(env_value DB_PASSWORD)"
export PGPASSWORD

mkdir -p "$DEST"
chmod 700 "$DEST"
FILE="$DEST/paindore-$(date +%Y%m%d-%H%M%S).sql.gz"
pg_dump -h "${DB_HOST:-localhost}" -p "${DB_PORT:-5432}" -U "$DB_USER" --no-owner --no-privileges "$DB" | gzip -9 > "$FILE"
chmod 600 "$FILE"

# Garde 14 jours
find "$DEST" -name 'paindore-*.sql.gz' -type f -mtime +14 -delete

echo "$(date '+%F %T') sauvegarde OK : $FILE ($(du -h "$FILE" | cut -f1))"
