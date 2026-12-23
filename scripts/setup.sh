#!/usr/bin/env sh
# One-command local setup for macOS, Linux and Git Bash.
# Usage: sh scripts/setup.sh
# Add --docker to run the API, queue worker and web app inside Docker as well.

set -eu

cd "$(dirname "$0")/.."

if ! command -v docker >/dev/null 2>&1; then
  echo "Docker is required. Install Docker and run this script again." >&2
  exit 1
fi

echo "Starting PostgreSQL, Redis, Mailpit and object storage..."
docker compose up -d --wait postgres redis mailpit storage
docker compose up storage-init

if [ ! -f apps/api/.env ]; then
  cp apps/api/.env.example apps/api/.env
fi

if [ "${1:-}" = "--docker" ]; then
  docker compose --profile app up -d --build
  echo ""
  echo "Web:     http://localhost:3000"
  echo "API:     http://localhost:8000"
  echo "Mailpit: http://localhost:8025"
  exit 0
fi

(
  cd apps/api
  composer install --no-interaction
  if ! grep -q '^APP_KEY=base64:' .env; then
    php artisan key:generate
  fi
  php artisan migrate --force
  php artisan db:seed --force
)

(
  cd apps/web
  npm ci
)

echo ""
echo "Setup complete. Start the application in three terminals:"
echo "  cd apps/api && php artisan serve"
echo "  cd apps/api && php artisan queue:work --tries=3 --backoff=10"
echo "  cd apps/web && npm run dev"
echo ""
echo "Web: http://localhost:3000"
echo "Seeded accounts use the password from SEED_PASSWORD (default Password123!):"
echo "  admin@example.com, owner@example.com, member@example.com, team-admin@example.com"
