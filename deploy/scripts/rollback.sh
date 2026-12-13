#!/usr/bin/env sh
set -eu
: "${PREVIOUS_RELEASE_TAG:?Set PREVIOUS_RELEASE_TAG to an approved compatible release}"
: "${DEPLOY_ENV_FILE:=deploy/.env.production}"
[ "${CONFIRM_ROLLBACK:-}" = "yes" ] || { echo "Set CONFIRM_ROLLBACK=yes after change approval" >&2; exit 1; }
echo "Rollback requested to ${PREVIOUS_RELEASE_TAG}. Database restore is intentionally not automated."
docker compose --env-file "$DEPLOY_ENV_FILE" -f deploy/docker-compose.production.yml up -d --build
docker compose --env-file "$DEPLOY_ENV_FILE" -f deploy/docker-compose.production.yml ps
