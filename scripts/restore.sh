#!/usr/bin/env sh
# Restores a backup created by scripts/backup.sh.
# Usage: sh scripts/restore.sh backups/20261222-120000 [database]
# Pass a separate database name to verify a backup without changing live data.

set -eu

cd "$(dirname "$0")/.."

if [ $# -lt 1 ]; then
  echo "Usage: sh scripts/restore.sh <backup-directory> [database]" >&2
  exit 1
fi

BACKUP="$1"
DATABASE="${2:-${POSTGRES_DB:-saas_kit}}"
USER_NAME="${POSTGRES_USER:-saas}"
BUCKET="${AWS_BUCKET:-saas-kit}"

if [ ! -f "$BACKUP/database.dump" ]; then
  echo "No database.dump found in $BACKUP" >&2
  exit 1
fi

EXISTS="$(docker compose exec -T postgres psql -U "$USER_NAME" -d postgres -tAc "SELECT 1 FROM pg_database WHERE datname = '$DATABASE'")"
if [ "$(echo "$EXISTS" | tr -d '[:space:]')" != "1" ]; then
  docker compose exec -T postgres createdb -U "$USER_NAME" "$DATABASE"
fi

docker compose cp "$BACKUP/database.dump" postgres:/tmp/restore.dump
docker compose exec -T postgres pg_restore -U "$USER_NAME" -d "$DATABASE" --clean --if-exists --no-owner /tmp/restore.dump
docker compose exec -T postgres rm -f /tmp/restore.dump

if [ -d "$BACKUP/storage" ] && [ "${SKIP_STORAGE:-0}" != "1" ]; then
  docker run --rm --network saas-kit_default \
    -e AWS_ACCESS_KEY_ID="${AWS_ACCESS_KEY_ID:-saas}" \
    -e AWS_SECRET_ACCESS_KEY="${AWS_SECRET_ACCESS_KEY:-secretsecret}" \
    -e AWS_DEFAULT_REGION=us-east-1 \
    -v "$(cd "$BACKUP/storage" && pwd):/backup" amazon/aws-cli:latest \
    --endpoint-url http://storage:9000 s3 sync /backup "s3://$BUCKET"
fi

echo "Restored $BACKUP into database $DATABASE"
