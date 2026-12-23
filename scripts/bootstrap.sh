#!/usr/bin/env bash
# AutoCanvas local bootstrap for macOS/Linux/WSL. Idempotent: safe to re-run.
# Needs MySQL 8.4, Redis and Mailpit running natively (Homebrew, apt, …) on their default ports.
# The database step connects as MYSQL_ROOT_USER (default root) with MYSQL_ROOT_PASSWORD (default
# empty). If your root account only allows socket auth, run `sudo mysql < scripts/local-db.sql`
# once yourself and re-run this with MYSQL_SKIP_SETUP=1.
set -euo pipefail
cd "$(dirname "$0")/.."

need() { command -v "$1" >/dev/null 2>&1 || { echo "Missing '$1'. $2" >&2; exit 1; }; }
port_open() { (exec 3<>"/dev/tcp/127.0.0.1/$1") 2>/dev/null; }

echo "== Checking toolchain"
need php "Install PHP 8.5."
need composer "Install Composer 2."
need node "Install Node 24 LTS."
need pnpm "Install pnpm."
need mysql "Install the MySQL 8.4 client and server."

php_version=$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')
[ "$php_version" = "8.5" ] || { echo "PHP 8.5 required, found $php_version." >&2; exit 1; }
node_major=$(node -p 'process.versions.node.split(".")[0]')
[ "$node_major" = "24" ] || echo "WARNING: Node 24 LTS is pinned; found Node $node_major." >&2

echo "== Checking local services"
port_open 3306 || { echo "MySQL is not listening on 3306. Start it and re-run." >&2; exit 1; }
port_open 6379 || { echo "Redis is not listening on 6379. Start it and re-run." >&2; exit 1; }
port_open 1025 || echo "WARNING: Mailpit is not listening on 1025; outgoing mail fails until it runs." >&2

if [ -z "${MYSQL_SKIP_SETUP:-}" ]; then
  echo "== Creating the local databases and app user"
  MYSQL_PWD="${MYSQL_ROOT_PASSWORD:-}" mysql -h127.0.0.1 -u"${MYSQL_ROOT_USER:-root}" < scripts/local-db.sql
fi

echo "== Installing API dependencies"
(
  cd apps/api
  composer install --no-interaction
  if [ ! -f .env ]; then cp .env.example .env && php artisan key:generate --ansi; fi
  php artisan migrate --ansi --force
  php artisan autocanvas:sync-permissions
  php artisan autocanvas:storage-setup
)

echo "== Installing web dependencies and generating API client"
pnpm install --frozen-lockfile
pnpm openapi:generate

cat <<'MSG'

Bootstrap complete.
  Seed:    (cd apps/api && php artisan db:seed)  (fictional local accounts)
  API:     (cd apps/api && php artisan serve)   -> http://localhost:8000
  Web:     pnpm --filter @autocanvas/web dev    -> http://localhost:5173
  Mailpit: http://localhost:8025
  Checks:  pnpm check && (cd apps/api && composer check)
MSG
