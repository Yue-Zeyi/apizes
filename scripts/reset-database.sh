#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "$0")/.." && pwd)"
# shellcheck source=lib/local-env.sh
source "$ROOT_DIR/scripts/lib/local-env.sh"

MYSQL_BIN="$(resolve_bin MYSQL_BIN mysql "$ESERVER_ROOT/server/mysql-8.0/bin/mysql")"

write_local_runtime_configs "$ROOT_DIR"
CONFIG_FILE="$ROOT_DIR/runtime/mysql.cnf"

"$MYSQL_BIN" --defaults-file="$CONFIG_FILE" -uroot -e "DROP DATABASE IF EXISTS apizes; DROP DATABASE IF EXISTS apizes_test;"
"$ROOT_DIR/scripts/init-database.sh"
