#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "$0")/.." && pwd)"
MYSQL_BIN="/Applications/EServer/childApp/server/mysql-8.0/bin/mysql"
CONFIG_FILE="$ROOT_DIR/runtime/mysql.cnf"

"$MYSQL_BIN" --defaults-file="$CONFIG_FILE" -uroot -e "DROP DATABASE IF EXISTS apizes; DROP DATABASE IF EXISTS apizes_test;"
"$ROOT_DIR/scripts/init-database.sh"

