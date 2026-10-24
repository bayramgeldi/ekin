#!/usr/bin/env bash
# Prove a backup restores: load it into a throwaway database, compare row counts with the live database, then drop it.
# Never modifies the live database. Usage: scripts/verify-backup.sh backups/ekin-YYYYMMDD-HHMMSS.dump
set -euo pipefail
cd "$(dirname "$0")/.."
file="${1:?Usage: scripts/verify-backup.sh <backup.dump>}"
[ -f "$file" ] || { echo "No such file: $file" >&2; exit 1; }
check=ekin_restore_check
psql_exec() { docker compose exec -T postgres sh -c "psql -U \"\$POSTGRES_USER\" -v ON_ERROR_STOP=1 -At $*"; }
cleanup() { psql_exec "-d postgres -c 'DROP DATABASE IF EXISTS $check'" > /dev/null 2>&1 || true; }
trap cleanup EXIT
cleanup
psql_exec "-d postgres -c 'CREATE DATABASE $check'" > /dev/null
docker compose exec -T postgres sh -c "pg_restore -U \"\$POSTGRES_USER\" -d $check --no-owner" < "$file"
status=0
for table in users spaces plants care_tasks api_tokens event_actions plant_profiles plant_icons ai_usage; do
  restored=$(psql_exec "-d $check -c 'SELECT count(*) FROM $table'" 2>/dev/null || echo "missing")
  live=$(psql_exec "-d \"\$POSTGRES_DB\" -c 'SELECT count(*) FROM $table'" 2>/dev/null || echo "missing")
  printf '%-14s backup=%-8s live=%s\n' "$table" "$restored" "$live"
  # Only a table that exists in the live database must also exist in the backup (an older backup predates newer tables).
  [ "$restored" = "missing" ] && [ "$live" != "missing" ] && status=1
done
[ "$status" = 0 ] && echo "Backup restored successfully into a temporary database (now dropped)." || echo "Backup is missing expected tables." >&2
exit "$status"
