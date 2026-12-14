#!/usr/bin/env sh
set -eu

# Non-destructive PostgreSQL backup. Credentials must come from the environment
# or a PG passfile; they are never placed in the command line.
: "${BACKUP_FILE:?Set BACKUP_FILE to an explicit .dump destination}"

DB_PORT="${DB_PORT:-5433}"
DB_NAME="${DB_NAME:-${DB_DATABASE:-}}"
DB_USER="${DB_USER:-${DB_USERNAME:-}}"
: "${DB_HOST:?Set DB_HOST to the private PostgreSQL host}"
: "${DB_NAME:?Set DB_NAME or DB_DATABASE to the database name}"
: "${DB_USER:?Set DB_USER or DB_USERNAME to the database role}"
FORCE="${FORCE:-no}"

case "$BACKUP_FILE" in
  *.dump) ;;
  *) echo "BACKUP_FILE must use the .dump extension" >&2; exit 2 ;;
esac

if [ -e "$BACKUP_FILE" ] && [ "$FORCE" != "yes" ]; then
  echo "Refusing to overwrite existing backup: $BACKUP_FILE (set FORCE=yes after approval)" >&2
  exit 2
fi

command -v pg_dump >/dev/null 2>&1 || { echo "pg_dump is required" >&2; exit 2; }
command -v pg_restore >/dev/null 2>&1 || { echo "pg_restore is required" >&2; exit 2; }
mkdir -p "$(dirname "$BACKUP_FILE")"

if [ -n "${DB_PASSWORD:-}" ] && [ -z "${PGPASSFILE:-}" ]; then
  export PGPASSWORD="$DB_PASSWORD"
fi

pg_dump \
  --format=custom \
  --no-owner \
  --no-acl \
  --host="$DB_HOST" \
  --port="$DB_PORT" \
  --username="$DB_USER" \
  --dbname="$DB_NAME" \
  --file="$BACKUP_FILE"

pg_restore --list "$BACKUP_FILE" >/dev/null
if command -v shasum >/dev/null 2>&1; then
  shasum -a 256 "$BACKUP_FILE" > "${BACKUP_FILE}.sha256"
elif command -v sha256sum >/dev/null 2>&1; then
  sha256sum "$BACKUP_FILE" > "${BACKUP_FILE}.sha256"
else
  echo "Neither shasum nor sha256sum is available" >&2
  exit 2
fi

echo "Created and validated PostgreSQL backup: $BACKUP_FILE"
