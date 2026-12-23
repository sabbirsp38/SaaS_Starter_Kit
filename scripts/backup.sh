#!/usr/bin/env sh
# Creates a PostgreSQL dump and a copy of the object storage bucket.
# Usage: sh scripts/backup.sh

set -eu

cd "$(dirname "$0")/.."

DATABASE="${POSTGRES_DB:-saas_kit}"
USER_NAME="${POSTGRES_USER:-saas}"
BUCKET="${AWS_BUCKET:-saas-kit}"
STAMP="$(date +%Y%m%d-%H%M%S)"
DIR="backups/$STAMP"

mkdir -p "$DIR/storage"

docker compose exec -T postgres pg_dump -U "$USER_NAME" -d "$DATABASE" -Fc -f /tmp/backup.dump
docker compose cp postgres:/tmp/backup.dump "$DIR/database.dump"
docker compose exec -T postgres rm -f /tmp/backup.dump

docker run --rm --network saas-kit_default \
  -e AWS_ACCESS_KEY_ID="${AWS_ACCESS_KEY_ID:-saas}" \
  -e AWS_SECRET_ACCESS_KEY="${AWS_SECRET_ACCESS_KEY:-secretsecret}" \
  -e AWS_DEFAULT_REGION=us-east-1 \
  -v "$(pwd)/$DIR/storage:/backup" amazon/aws-cli:latest \
  --endpoint-url http://storage:9000 s3 sync "s3://$BUCKET" /backup

echo "Backup written to $DIR"
