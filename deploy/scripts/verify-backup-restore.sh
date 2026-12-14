#!/usr/bin/env sh
set -eu

# Restore verification is intentionally fail-closed. Use only an isolated,
# disposable database; this script will refuse normal application databases.
: "${BACKUP_FILE:?Set BACKUP_FILE to a validated .dump file}"
: "${DB_HOST:?Set DB_HOST to the disposable PostgreSQL host}"
: "${DB_NAME:?Set DB_NAME to the disposable restore database}"
: "${DB_USER:?Set DB_USER to the disposable restore role}"
: "${CONFIRM_RESTORE:?Set CONFIRM_RESTORE=yes after selecting an isolated target}"

DB_PORT="${DB_PORT:-5433}"
case "$DB_NAME" in
  *_restore|*_recovery|educore_disposable*) ;;
  *) echo "Refusing restore: DB_NAME must end in _restore/_recovery or start with educore_disposable" >&2; exit 2 ;;
esac
[ "$CONFIRM_RESTORE" = "yes" ] || { echo "Set CONFIRM_RESTORE=yes" >&2; exit 2; }
[ -f "$BACKUP_FILE" ] || { echo "Backup file not found: $BACKUP_FILE" >&2; exit 2; }
command -v pg_restore >/dev/null 2>&1 || { echo "pg_restore is required" >&2; exit 2; }

if [ -n "${DB_PASSWORD:-}" ] && [ -z "${PGPASSFILE:-}" ]; then
  export PGPASSWORD="$DB_PASSWORD"
fi

pg_restore \
  --clean \
  --if-exists \
  --no-owner \
  --no-acl \
  --exit-on-error \
  --host="$DB_HOST" \
  --port="$DB_PORT" \
  --username="$DB_USER" \
  --dbname="$DB_NAME" \
  "$BACKUP_FILE"

echo "Disposable PostgreSQL restore verification passed: $DB_NAME"
