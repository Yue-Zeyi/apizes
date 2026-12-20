#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "$0")/.." && pwd)"
# shellcheck source=lib/local-env.sh
source "$ROOT_DIR/scripts/lib/local-env.sh"

PHP_BIN="$(resolve_bin PHP_BIN php "$ESERVER_ROOT/php/php-8.2/bin/php")"

"$ROOT_DIR/scripts/init-database.sh"

cleanup() {
  jobs -pr | while IFS= read -r pid; do
    kill "$pid" 2>/dev/null || true
  done
}
trap cleanup EXIT INT TERM

(
  cd "$ROOT_DIR/backend"
  "$PHP_BIN" artisan serve --host=127.0.0.1 --port=8000
) &
(
  cd "$ROOT_DIR/backend"
  "$PHP_BIN" artisan queue:work --sleep=1 --tries=3
) &
(
  cd "$ROOT_DIR/backend"
  "$PHP_BIN" artisan schedule:work
) &
(
  cd "$ROOT_DIR/frontend"
  pnpm dev --host 127.0.0.1 --port 5173
) &

echo "Apizes console: http://127.0.0.1:5173"
echo "Apizes API:     http://127.0.0.1:8000/api"
wait
