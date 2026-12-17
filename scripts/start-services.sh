#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "$0")/.." && pwd)"
PHP_BIN="/Applications/EServer/childApp/php/php-8.2/bin/php"
MYSQLD_BIN="/Applications/EServer/childApp/server/mysql-8.0/bin/mysqld"
CONFIG_FILE="$ROOT_DIR/runtime/mysql.cnf"
REDIS_SERVER="/Applications/EServer/childApp/server/redis-7.2/bin/redis-server"
REDIS_CONFIG="$ROOT_DIR/runtime/redis.conf"

mkdir -p "$ROOT_DIR/runtime" "$ROOT_DIR/runtime/redis-data"
if [ -f "$ROOT_DIR/runtime/mysql.pid" ] && kill -0 "$(cat "$ROOT_DIR/runtime/mysql.pid")" 2>/dev/null; then
  echo "Project MySQL is already running on port 3307."
else
  "$MYSQLD_BIN" --defaults-file="$CONFIG_FILE" --daemonize
  echo "Project MySQL started on port 3307."
fi

redis_ping() {
  "$PHP_BIN" -r '
    $socket = @stream_socket_client("tcp://127.0.0.1:6380", $errorNumber, $errorMessage, 1);
    if (! is_resource($socket)) {
        exit(1);
    }
    stream_set_timeout($socket, 1);
    fwrite($socket, "*1\r\n\$4\r\nPING\r\n");
    $reply = fgets($socket);
    fclose($socket);
    exit($reply === "+PONG\r\n" ? 0 : 1);
  '
}

if redis_ping; then
  echo "Project Redis is already running on port 6380."
else
  if [ -f "$ROOT_DIR/runtime/redis.pid" ]; then
    stale_pid="$(cat "$ROOT_DIR/runtime/redis.pid")"
    if ! kill -0 "$stale_pid" 2>/dev/null; then
      rm -f "$ROOT_DIR/runtime/redis.pid"
    fi
  fi
  "$REDIS_SERVER" "$REDIS_CONFIG"
  for _ in $(seq 1 10); do
    if redis_ping; then
      echo "Project Redis started on port 6380."
      exit 0
    fi
    sleep 0.2
  done
  echo "Project Redis did not become ready; check runtime/redis.log." >&2
  exit 1
fi
