#!/usr/bin/env bash
# AutoCanvas local bootstrap for macOS/Linux/WSL. Idempotent: safe to re-run.
set -euo pipefail
cd "$(dirname "$0")/.."

need() { command -v "$1" >/dev/null 2>&1 || { echo "Missing '$1'. $2" >&2; exit 1; }; }

echo "== Checking toolchain"
need php "Install PHP 8.5."
need composer "Install Composer 2."
need node "Install Node 24 LTS."
need pnpm "Install pnpm."
need docker "Install Docker."

php_version=$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')
[ "$php_version" = "8.5" ] || { echo "PHP 8.5 required, found $php_version." >&2; exit 1; }
node_major=$(node -p 'process.versions.node.split(".")[0]')
[ "$node_major" = "24" ] || echo "WARNING: Node 24 LTS is pinned; found Node $node_major." >&2

docker info >/dev/null 2>&1 || { echo "Docker is installed but not running. Start it and re-run." >&2; exit 1; }

echo "== Starting MySQL, Redis, Mailpit and SeaweedFS"
docker compose -f infrastructure/docker-compose.dev.yml up -d --wait

echo "== Installing API dependencies"
(
  cd apps/api
  composer install --no-interaction
  if [ ! -f .env ]; then cp .env.example .env && php artisan key:generate --ansi; fi
  php artisan migrate --ansi
  php artisan autocanvas:storage-setup
)

echo "== Installing web dependencies and generating API client"
pnpm install --frozen-lockfile
pnpm openapi:generate

cat <<'MSG'

Bootstrap complete.
  API:     (cd apps/api && php artisan serve)   -> http://localhost:8000
  Web:     pnpm --filter @autocanvas/web dev    -> http://localhost:5173
  Mailpit: http://localhost:8025
  Checks:  pnpm check && (cd apps/api && composer check)
MSG
