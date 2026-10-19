#!/usr/bin/env bash
# Restore a backup INTO THE LIVE DATABASE, replacing its contents. Stop the API first and run verify-backup.sh beforehand.
# Usage: scripts/restore-db.sh backups/ekin-YYYYMMDD-HHMMSS.dump --yes
set -euo pipefail
cd "$(dirname "$0")/.."
file="${1:?Usage: scripts/restore-db.sh <backup.dump> --yes}"
[ "${2:-}" = "--yes" ] || { echo "This replaces the live database with $file. Re-run with --yes to confirm." >&2; exit 1; }
[ -f "$file" ] || { echo "No such file: $file" >&2; exit 1; }
if [ -n "$(docker compose ps --status running --services | grep -x api || true)" ]; then
  echo "The API is running. Stop it first: docker compose stop api" >&2
  exit 1
fi
docker compose exec -T postgres sh -c 'pg_restore -U "$POSTGRES_USER" -d "$POSTGRES_DB" --clean --if-exists --no-owner' < "$file"
echo "Restored $file. Start the API again: docker compose up -d api"
