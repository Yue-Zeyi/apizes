#!/usr/bin/env bash
# 本地开发脚本（dev.sh / init-database.sh / reset-database.sh / start-services.sh）
# 共用的环境定位。生产部署不使用本文件。
#
# 二进制定位顺序：同名环境变量 → EServer 默认安装位置（根目录可用 ESERVER_ROOT 调整）→
# PATH 中的命令。可以指定的变量：PHP_BIN、MYSQL_BIN、MYSQLD_BIN、REDIS_SERVER_BIN。
# EServer 的 /Applications/EServer/bin/php 是不带引号转发参数的垫片脚本，会拆散带空格的
# 参数，所以优先使用真实二进制。

ESERVER_ROOT="${ESERVER_ROOT:-/Applications/EServer/childApp}"

# resolve_bin <变量名> <命令名> <兜底路径>：把定位到的可执行文件写到标准输出。
resolve_bin() {
  local variable="$1" command_name="$2" fallback="$3" resolved
  resolved="${!variable:-}"
  if [[ -z "$resolved" && -x "$fallback" ]]; then
    resolved="$fallback"
  fi
  if [[ -z "$resolved" ]]; then
    resolved="$(command -v "$command_name" 2>/dev/null || true)"
  fi
  if [[ -z "$resolved" ]]; then
    printf '[Apizes] 找不到 %s：请安装后加入 PATH，或用 %s 指定路径。\n' "$command_name" "$variable" >&2
    return 1
  fi
  printf '%s\n' "$resolved"
}

# write_local_runtime_configs <项目根目录>
# 本地 MySQL 与 Redis 的配置不在版本库里：缺失时按项目约定生成，已存在的不覆盖。
# MySQL 监听 127.0.0.1:3307，Redis 监听 127.0.0.1:6380，数据和日志都落在 runtime/。
write_local_runtime_configs() {
  local runtime="$1/runtime" lower_case_table_names=0
  mkdir -p "$runtime" "$runtime/redis-data"

  if [[ ! -f "$runtime/mysql.cnf" ]]; then
    # macOS 文件系统不区分大小写，建库时要声明；该参数只能在初始化数据目录时确定。
    if [[ "$(uname -s)" == 'Darwin' ]]; then
      lower_case_table_names=2
    fi
    cat > "$runtime/mysql.cnf" <<EOF
[client]
port = 3307
socket = $runtime/mysql.sock
default-character-set = utf8mb4

[mysqld]
datadir = $runtime/mysql-data
port = 3307
bind-address = 127.0.0.1
socket = $runtime/mysql.sock
pid-file = $runtime/mysql.pid
log-error = $runtime/mysql.log
character-set-server = utf8mb4
collation-server = utf8mb4_unicode_ci
default_authentication_plugin = mysql_native_password
explicit_defaults_for_timestamp = ON
skip-ssl
skip-mysqlx
lower_case_table_names = $lower_case_table_names
max_connections = 100
innodb_buffer_pool_size = 256M
EOF
  fi

  if [[ ! -f "$runtime/redis.conf" ]]; then
    cat > "$runtime/redis.conf" <<EOF
bind 127.0.0.1
protected-mode yes
port 6380
tcp-backlog 511
timeout 0
tcp-keepalive 300

daemonize yes
supervised no
pidfile $runtime/redis.pid
loglevel notice
logfile $runtime/redis.log

databases 16
dir $runtime/redis-data
dbfilename dump.rdb

save 3600 1
save 300 100
save 60 10000
stop-writes-on-bgsave-error yes
rdbcompression yes
rdbchecksum yes

appendonly no
maxmemory-policy noeviction
EOF
  fi
}
