#!/usr/bin/env bash
# Back up the Ekin PostgreSQL database to backups/ekin-<timestamp>.dump (custom format).
# Usage: scripts/backup-db.sh [keep]   (keep = number of backups to retain, default 14)
set -euo pipefail
cd "$(dirname "$0")/.."
keep="${1:-14}"
mkdir -p backups
file="backups/ekin-$(date +%Y%m%d-%H%M%S).dump"
docker compose exec -T postgres sh -c 'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" -Fc' > "$file"
# A backup that cannot be listed is not a backup.
docker compose exec -T postgres pg_restore --list < "$file" > /dev/null
echo "Backup written to $file ($(wc -c < "$file") bytes)"
# Retain only the newest $keep backups.
ls -1t backups/ekin-*.dump 2>/dev/null | tail -n +"$((keep + 1))" | while read -r old; do rm -- "$old"; echo "Removed old backup $old"; done
