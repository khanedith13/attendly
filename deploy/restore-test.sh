#!/usr/bin/env bash
# Proves a backup can really be restored: loads the newest database backup into
# a scratch database, counts the rows, then drops the scratch database.
# It never touches the live database.
#
# Usage:   bash deploy/restore-test.sh /path/to/backup-folder
# Options: APP_DIR=/var/www/attendly/backend
#          RESTORE_DB_USER / RESTORE_DB_PASSWORD   a MySQL account that may create
#                                                  databases (defaults to the app's)
set -euo pipefail

BACKUP_DIR="${1:?Usage: restore-test.sh /path/to/backup-folder}"
APP_DIR="${APP_DIR:-/var/www/attendly/backend}"
SCRATCH="attendly_restore_test"

env_value() {
  grep -E "^$1=" "$APP_DIR/.env" | head -n1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'
}

LATEST="$(ls -1t "$BACKUP_DIR"/attendly-db-*.sql.gz | head -n1)"
export MYSQL_PWD="${RESTORE_DB_PASSWORD:-$(env_value DB_PASSWORD)}"
MYSQL_ARGS=(--host="$(env_value DB_HOST)" --port="$(env_value DB_PORT)" --user="${RESTORE_DB_USER:-$(env_value DB_USERNAME)}")

echo "Restoring $LATEST into $SCRATCH ..."
mysql "${MYSQL_ARGS[@]}" -e "DROP DATABASE IF EXISTS $SCRATCH; CREATE DATABASE $SCRATCH;"
gunzip -c "$LATEST" | mysql "${MYSQL_ARGS[@]}" "$SCRATCH"

for table in users events registrations attendances; do
  count="$(mysql "${MYSQL_ARGS[@]}" -N "$SCRATCH" -e "SELECT COUNT(*) FROM $table;")"
  echo "$table: $count rows"
done

mysql "${MYSQL_ARGS[@]}" -e "DROP DATABASE $SCRATCH;"
echo "Restore test passed. Scratch database removed."