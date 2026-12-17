#!/usr/bin/env bash
# Restore a backup into a FRESH database, then check the row counts.
# Usage: ./scripts/restore.sh backups/file.dump showcase_restored
set -euo pipefail
FILE="$1"; TARGET="${2:-showcase_restored}"; DB_USER="${DB_OWNER_USERNAME:-postgres}"
H="${DB_HOST:-127.0.0.1}"; P="${DB_PORT:-5432}"
dropdb  -U "$DB_USER" -h "$H" -p "$P" --if-exists "$TARGET"
createdb -U "$DB_USER" -h "$H" -p "$P" "$TARGET"
pg_restore -U "$DB_USER" -h "$H" -p "$P" -d "$TARGET" --no-owner "$FILE"
psql -U "$DB_USER" -h "$H" -p "$P" -d "$TARGET" -c "SELECT 'users' t, count(*) FROM users UNION ALL SELECT 'projects', count(*) FROM projects;"
