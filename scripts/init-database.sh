#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "$0")/.." && pwd)"
# shellcheck source=lib/local-env.sh
source "$ROOT_DIR/scripts/lib/local-env.sh"

MYSQL_BIN="$(resolve_bin MYSQL_BIN mysql "$ESERVER_ROOT/server/mysql-8.0/bin/mysql")"
MYSQLD_BIN="$(resolve_bin MYSQLD_BIN mysqld "$ESERVER_ROOT/server/mysql-8.0/bin/mysqld")"
DATA_DIR="$ROOT_DIR/runtime/mysql-data"
CONFIG_FILE="$ROOT_DIR/runtime/mysql.cnf"

write_local_runtime_configs "$ROOT_DIR"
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
printf '[Apizes 数据库] apizes 与 apizes_test 已就绪（127.0.0.1:3307）。\n'
