#!/usr/bin/env bash
# Nightly backup of the Attendly database and the selfie files.
#
# Usage:   bash deploy/backup.sh /path/to/backup-folder
# Options: APP_DIR=/var/www/attendly/backend   where the backend lives
#          KEEP_DAYS=14                        how long old backups are kept
set -euo pipefail

BACKUP_DIR="${1:?Usage: backup.sh /path/to/backup-folder}"
APP_DIR="${APP_DIR:-/var/www/attendly/backend}"
KEEP_DAYS="${KEEP_DAYS:-14}"
STAMP="$(date +%Y-%m-%d_%H%M%S)"

env_value() {
  grep -E "^$1=" "$APP_DIR/.env" | head -n1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'
}

export MYSQL_PWD="$(env_value DB_PASSWORD)"

mkdir -p "$BACKUP_DIR"

mysqldump \
  --host="$(env_value DB_HOST)" \
  --port="$(env_value DB_PORT)" \
  --user="$(env_value DB_USERNAME)" \
  --single-transaction --no-tablespaces --routines \
  "$(env_value DB_DATABASE)" | gzip > "$BACKUP_DIR/attendly-db-$STAMP.sql.gz"

SELFIES="$APP_DIR/storage/app/private/attendance"
if [ -d "$SELFIES" ]; then
  tar -czf "$BACKUP_DIR/attendly-selfies-$STAMP.tar.gz" -C "$APP_DIR/storage/app/private" attendance
fi

find "$BACKUP_DIR" -name 'attendly-*' -type f -mtime +"$KEEP_DAYS" -delete

echo "Backup finished: $BACKUP_DIR (stamp $STAMP)"