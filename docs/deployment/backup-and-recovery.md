# Backup and recovery

Required production controls are encrypted scheduled PostgreSQL backups, tested PITR/base backups, private media backups, essential configuration backup, analytics/AI knowledge backup, offsite retention, and separately protected recovery keys. A successful backup job is not evidence of recoverability.

## Repository tooling

`deploy/scripts/backup-database.sh` creates a PostgreSQL custom-format dump and a SHA-256 sidecar, then validates the archive with `pg_restore --list`. It is non-destructive and refuses to overwrite an existing archive unless `FORCE=yes` is explicitly supplied. Credentials must be supplied through a PostgreSQL passfile or the process environment; passwords are not command-line arguments.

Example against the local disposable cluster:

```sh
DB_HOST=127.0.0.1 DB_PORT=55432 DB_NAME=educore DB_USER=educore \
  DB_PASSWORD='use-a-local-secret' BACKUP_FILE=/private/tmp/educore-acceptance.dump \
  deploy/scripts/backup-database.sh
```

Restore verification is deliberately fail-closed. The target database name must be an isolated disposable name (`*_restore`, `*_recovery`, or `educore_disposable*`) and `CONFIRM_RESTORE=yes` is required:

```sh
DB_HOST=127.0.0.1 DB_PORT=55432 DB_NAME=educore_restore DB_USER=educore \
  DB_PASSWORD='use-a-local-secret' BACKUP_FILE=/private/tmp/educore-acceptance.dump \
  CONFIRM_RESTORE=yes deploy/scripts/verify-backup-restore.sh
```

These commands do not provision production schedules, encryption keys, offsite retention, PITR, media/analytics backups, or measured RPO/RTO. Those remain infrastructure gates and must be configured and exercised in the target environment.
