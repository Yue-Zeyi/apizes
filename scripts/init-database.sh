#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "$0")/.." && pwd)"
MYSQL_BIN="/Applications/EServer/childApp/server/mysql-8.0/bin/mysql"
MYSQLD_BIN="/Applications/EServer/childApp/server/mysql-8.0/bin/mysqld"
DATA_DIR="$ROOT_DIR/runtime/mysql-data"
CONFIG_FILE="$ROOT_DIR/runtime/mysql.cnf"

mkdir -p "$ROOT_DIR/runtime"
if [ ! -d "$DATA_DIR/mysql" ]; then
  mkdir -p "$DATA_DIR"
  "$MYSQLD_BIN" --defaults-file="$CONFIG_FILE" --initialize-insecure
fi

"$ROOT_DIR/scripts/start-services.sh"

for _ in $(seq 1 30); do
  if "$MYSQL_BIN" --defaults-file="$CONFIG_FILE" -uroot -e "SELECT 1" >/dev/null 2>&1; then
    break
  fi
  sleep 1
done

"$MYSQL_BIN" --defaults-file="$CONFIG_FILE" -uroot < "$ROOT_DIR/database.sql"
sed 's/`apizes`/`apizes_test`/g' "$ROOT_DIR/database.sql" | "$MYSQL_BIN" --defaults-file="$CONFIG_FILE" -uroot
echo "Databases apizes and apizes_test are ready on 127.0.0.1:3307."

