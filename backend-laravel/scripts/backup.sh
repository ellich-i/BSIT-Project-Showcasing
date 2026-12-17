#!/usr/bin/env bash
# Backup: custom-format dump (compressed, restorable with pg_restore).
# Usage: DB_NAME=showcase_dev ./scripts/backup.sh
set -euo pipefail
DB_NAME="${DB_NAME:-showcase_dev}"; DB_USER="${DB_OWNER_USERNAME:-postgres}"
mkdir -p backups
FILE="backups/${DB_NAME}_$(date +%Y%m%d_%H%M%S).dump"
pg_dump -U "$DB_USER" -h "${DB_HOST:-127.0.0.1}" -p "${DB_PORT:-5432}" -Fc -f "$FILE" "$DB_NAME"
echo "Backup saved: $FILE"
