#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "$0")/.." && pwd)"
# shellcheck source=lib/local-env.sh
source "$ROOT_DIR/scripts/lib/local-env.sh"

PHP_BIN="$(resolve_bin PHP_BIN php "$ESERVER_ROOT/php/php-8.2/bin/php")"
MYSQLD_BIN="$(resolve_bin MYSQLD_BIN mysqld "$ESERVER_ROOT/server/mysql-8.0/bin/mysqld")"
REDIS_SERVER_BIN="$(resolve_bin REDIS_SERVER_BIN redis-server "$ESERVER_ROOT/server/redis-7.2/bin/redis-server")"

write_local_runtime_configs "$ROOT_DIR"
CONFIG_FILE="$ROOT_DIR/runtime/mysql.cnf"
REDIS_CONFIG="$ROOT_DIR/runtime/redis.conf"

log() { printf '[Apizes 本地服务] %s\n' "$*"; }

if [ -f "$ROOT_DIR/runtime/mysql.pid" ] && kill -0 "$(cat "$ROOT_DIR/runtime/mysql.pid")" 2>/dev/null; then
  log '项目 MySQL 已在 3307 端口运行。'
else
  "$MYSQLD_BIN" --defaults-file="$CONFIG_FILE" --daemonize
  log '项目 MySQL 已在 3307 端口启动。'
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
  log '项目 Redis 已在 6380 端口运行。'
else
  if [ -f "$ROOT_DIR/runtime/redis.pid" ]; then
    stale_pid="$(cat "$ROOT_DIR/runtime/redis.pid")"
    if ! kill -0 "$stale_pid" 2>/dev/null; then
      rm -f "$ROOT_DIR/runtime/redis.pid"
    fi
  fi
  "$REDIS_SERVER_BIN" "$REDIS_CONFIG"
  for _ in $(seq 1 10); do
    if redis_ping; then
      log '项目 Redis 已在 6380 端口启动。'
      exit 0
    fi
    sleep 0.2
  done
  printf '[Apizes 本地服务][错误] 项目 Redis 未就绪，请查看 runtime/redis.log。\n' >&2
  exit 1
fi
