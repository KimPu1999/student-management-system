#!/usr/bin/env sh
set -eu
: "${RELEASE_TAG:?Set RELEASE_TAG to an approved immutable image/release tag}"
: "${DEPLOY_ENV_FILE:=deploy/.env.production}"
[ -f "$DEPLOY_ENV_FILE" ] || { echo "Missing deployment env file" >&2; exit 1; }
echo "Deploying approved release ${RELEASE_TAG}; migrations must be reviewed separately."
docker compose --env-file "$DEPLOY_ENV_FILE" -f deploy/docker-compose.production.yml config >/dev/null
docker compose --env-file "$DEPLOY_ENV_FILE" -f deploy/docker-compose.production.yml up -d --build
docker compose --env-file "$DEPLOY_ENV_FILE" -f deploy/docker-compose.production.yml ps
