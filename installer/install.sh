#!/usr/bin/env bash
set -Eeuo pipefail

# Apizes 宝塔一键安装器。仅用于新站点/空数据库，不会覆盖已有站点数据。
IFS=$'\n\t'
SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
PACKAGE_DIR="$(cd -- "$SCRIPT_DIR/.." && pwd -P)"

DOMAIN=""
INSTALL_DIR=""
ADMIN_USERNAME="superadmin"
ADMIN_EMAIL=""
ADMIN_PASSWORD=""
DB_HOST="127.0.0.1"
DB_PORT="3306"
DB_NAME="apizes"
DB_USER="apizes"
DB_PASSWORD=""
MYSQL_ROOT_USER="root"
MYSQL_ROOT_PASSWORD=""
MYSQL_SOCKET=""
REDIS_HOST="127.0.0.1"
REDIS_PORT="6379"
REDIS_PASSWORD=""
PHP_SOCKET=""
NON_INTERACTIVE="false"
SKIP_NGINX="false"
SKIP_SUPERVISOR="false"
SKIP_CRON="false"
SKIP_ADMIN="false"

usage() {
  cat <<'USAGE'
Apizes 宝塔一键安装器

用法：sudo bash installer/install.sh [选项]

  --domain DOMAIN                 站点域名，例如 api.example.com
  --install-dir PATH              安装目录（默认 /www/wwwroot/DOMAIN）
  --admin-username NAME           超级管理员用户名（默认 superadmin）
  --admin-email EMAIL             超级管理员邮箱
  --admin-password PASSWORD       初始密码（至少 14 位，含大小写、数字、特殊字符）
  --db-host HOST                  MySQL 地址（默认 127.0.0.1）
  --db-port PORT                  MySQL 端口（默认 3306）
  --db-name NAME                  数据库名（默认 apizes）
  --db-user USER                  应用数据库用户（默认 apizes）
  --db-password PASSWORD          应用数据库密码（省略则自动生成）
  --mysql-root-user USER          MySQL 管理员用户（默认 root）
  --mysql-root-password PASSWORD  MySQL 管理员密码
  --mysql-socket PATH              使用 MySQL Unix Socket（可选）
  --redis-host HOST               Redis 地址（默认 127.0.0.1）
  --redis-port PORT               Redis 端口（默认 6379）
  --redis-password PASSWORD       Redis 密码（可选）
  --php-socket VALUE              PHP-FPM Socket 或 host:port（自动探测）
  --non-interactive               缺少参数时直接失败，不提示输入
  --skip-nginx                    不写入宝塔 Nginx 站点配置
  --skip-supervisor               不写入 Supervisor 队列配置
  --skip-cron                     不写入 Laravel Scheduler 定时任务
  --skip-admin                    全新空库安装时跳过管理员创建（不能用于升级已有站点）
  -h, --help                      显示帮助

示例：sudo bash installer/install.sh --domain api.example.com --admin-email admin@example.com
USAGE
}

log() { printf '[Apizes] %s\n' "$*"; }
warn() { printf '[Apizes][警告] %s\n' "$*" >&2; }
die() { printf '[Apizes][错误] %s\n' "$*" >&2; exit 1; }
on_error() {
  local code=$?
  printf '[Apizes][错误] 安装在第 %s 行失败（退出码 %s）。请查看上方命令输出。\n' "${BASH_LINENO[0]:-?}" "$code" >&2
  exit "$code"
}
trap on_error ERR

require_arg() { [[ $# -eq 2 && -n "$2" ]] || die "选项 $1 缺少参数"; }

while [[ $# -gt 0 ]]; do
  case "$1" in
    --domain) require_arg "$1" "${2:-}"; DOMAIN="$2"; shift 2 ;;
    --install-dir) require_arg "$1" "${2:-}"; INSTALL_DIR="$2"; shift 2 ;;
    --admin-username) require_arg "$1" "${2:-}"; ADMIN_USERNAME="$2"; shift 2 ;;
    --admin-email) require_arg "$1" "${2:-}"; ADMIN_EMAIL="$2"; shift 2 ;;
    --admin-password) require_arg "$1" "${2:-}"; ADMIN_PASSWORD="$2"; shift 2 ;;
    --db-host) require_arg "$1" "${2:-}"; DB_HOST="$2"; shift 2 ;;
    --db-port) require_arg "$1" "${2:-}"; DB_PORT="$2"; shift 2 ;;
    --db-name) require_arg "$1" "${2:-}"; DB_NAME="$2"; shift 2 ;;
    --db-user) require_arg "$1" "${2:-}"; DB_USER="$2"; shift 2 ;;
    --db-password) require_arg "$1" "${2:-}"; DB_PASSWORD="$2"; shift 2 ;;
    --mysql-root-user) require_arg "$1" "${2:-}"; MYSQL_ROOT_USER="$2"; shift 2 ;;
    --mysql-root-password) require_arg "$1" "${2:-}"; MYSQL_ROOT_PASSWORD="$2"; shift 2 ;;
    --mysql-socket) require_arg "$1" "${2:-}"; MYSQL_SOCKET="$2"; shift 2 ;;
    --redis-host) require_arg "$1" "${2:-}"; REDIS_HOST="$2"; shift 2 ;;
    --redis-port) require_arg "$1" "${2:-}"; REDIS_PORT="$2"; shift 2 ;;
    --redis-password) require_arg "$1" "${2:-}"; REDIS_PASSWORD="$2"; shift 2 ;;
    --php-socket) require_arg "$1" "${2:-}"; PHP_SOCKET="$2"; shift 2 ;;
    --non-interactive) NON_INTERACTIVE="true"; shift ;;
    --skip-nginx) SKIP_NGINX="true"; shift ;;
    --skip-supervisor) SKIP_SUPERVISOR="true"; shift ;;
    --skip-cron) SKIP_CRON="true"; shift ;;
    --skip-admin) SKIP_ADMIN="true"; shift ;;
    -h|--help) usage; exit 0 ;;
    *) die "未知选项：$1（使用 --help 查看帮助）" ;;
  esac
done

[[ "$(id -u)" -eq 0 ]] || die '宝塔安装需要 root 权限，请使用 sudo 或 root 用户执行。'
command -v awk >/dev/null 2>&1 || die '系统缺少 awk'
command -v sed >/dev/null 2>&1 || die '系统缺少 sed'
command -v tar >/dev/null 2>&1 || die '系统缺少 tar'
command -v openssl >/dev/null 2>&1 || die '系统缺少 openssl'

PHP_BIN="$(command -v php || true)"
if [[ -z "$PHP_BIN" ]] || ! "$PHP_BIN" -r 'exit(version_compare(PHP_VERSION, "8.2.0", ">=") ? 0 : 1);' >/dev/null 2>&1; then
  # 宝塔通常将多个版本安装在 /www/server/php/*/bin/php；当系统 PATH
  # 仍指向旧版本时，自动选择满足要求的最高版本。
  for candidate in $(find /www/server/php -type f -path '*/bin/php' 2>/dev/null | sort -Vr); do
    if "$candidate" -r 'exit(version_compare(PHP_VERSION, "8.2.0", ">=") ? 0 : 1);' >/dev/null 2>&1; then
      PHP_BIN="$candidate"
      break
    fi
  done
fi
[[ -n "$PHP_BIN" ]] || die '未找到 PHP CLI，请在宝塔安装 PHP 8.2 或更高版本。'
PHP_VERSION="$($PHP_BIN -r 'echo PHP_VERSION;' 2>/dev/null || true)"
[[ -n "$PHP_VERSION" ]] || die '无法读取 PHP 版本。'
"$PHP_BIN" -r 'exit(version_compare(PHP_VERSION, "8.2.0", ">=") ? 0 : 1);' \
  || die "当前 PHP 为 $PHP_VERSION，项目要求 PHP 8.2+。请在宝塔安装或切换到 PHP 8.2。"

COMPOSER_BIN="$(command -v composer || true)"
if [[ -z "$COMPOSER_BIN" ]]; then
  for candidate in /usr/local/bin/composer /usr/bin/composer /www/server/php/composer/bin/composer; do
    [[ -x "$candidate" ]] && { COMPOSER_BIN="$candidate"; break; }
  done
fi
[[ -n "$COMPOSER_BIN" ]] || die '未找到 Composer，请在宝塔软件商店安装 Composer。'
MYSQL_BIN="$(command -v mysql || true)"
[[ -n "$MYSQL_BIN" ]] || die '未找到 mysql 客户端，请安装 MySQL 8 并确保命令在 PATH 中。'

for extension in pdo_mysql mbstring openssl curl fileinfo bcmath; do
  "$PHP_BIN" -m 2>/dev/null | awk '{print tolower($0)}' | grep -qx "$extension" \
    || die "PHP 缺少扩展 $extension，请在宝塔 PHP 8.2 设置中安装。"
done
"$PHP_BIN" -m 2>/dev/null | awk '{print tolower($0)}' | grep -qx redis \
  || die 'PHP 缺少 redis 扩展，请在宝塔 PHP 8.2 设置中安装 redis。'

if [[ -z "$DOMAIN" ]]; then
  if [[ "$NON_INTERACTIVE" == true || ! -t 0 ]]; then die '非交互模式必须提供 --domain。'; fi
  read -r -p '请输入站点域名（例如 api.example.com）：' DOMAIN
fi
DOMAIN="${DOMAIN#http://}"
DOMAIN="${DOMAIN#https://}"
DOMAIN="${DOMAIN%%/*}"
[[ "$DOMAIN" =~ ^[A-Za-z0-9][A-Za-z0-9.-]*[A-Za-z0-9]$ ]] || die "域名格式不正确：$DOMAIN"
[[ "$DOMAIN" != *..* ]] || die "域名不能包含连续点号：$DOMAIN"
INSTALL_DIR="${INSTALL_DIR:-/www/wwwroot/$DOMAIN}"
[[ "$INSTALL_DIR" = /* ]] || die '--install-dir 必须使用绝对路径。'

[[ "$ADMIN_USERNAME" =~ ^[A-Za-z][A-Za-z0-9_.-]{2,63}$ ]] || die '超级管理员用户名格式不正确。'
if [[ "$SKIP_ADMIN" != true ]]; then
  if [[ -z "$ADMIN_EMAIL" ]]; then
    if [[ "$NON_INTERACTIVE" == true || ! -t 0 ]]; then die '非交互模式必须提供 --admin-email。'; fi
    read -r -p '请输入超级管理员邮箱：' ADMIN_EMAIL
  fi
  [[ "$ADMIN_EMAIL" =~ ^[^[:space:]@]+@[^[:space:]@]+\.[^[:space:]@]+$ ]] || die '管理员邮箱格式不正确。'
fi

password_is_strong() {
  local value="$1"
  [[ ${#value} -ge 14 ]] && [[ "$value" =~ [a-z] ]] && [[ "$value" =~ [A-Z] ]] \
    && [[ "$value" =~ [0-9] ]] && [[ "$value" =~ [^A-Za-z0-9] ]]
}
if [[ "$SKIP_ADMIN" == true ]]; then
  ADMIN_PASSWORD=''
elif [[ -z "$ADMIN_PASSWORD" ]]; then
  if [[ "$NON_INTERACTIVE" == true || ! -t 0 ]]; then die '非交互模式必须提供 --admin-password。'; fi
  while true; do
    read -r -s -p '请输入超级管理员初始密码（至少 14 位，输入不显示）：' ADMIN_PASSWORD; printf '\n'
    read -r -s -p '请再次输入初始密码：' ADMIN_PASSWORD_CONFIRM; printf '\n'
    [[ "$ADMIN_PASSWORD" == "$ADMIN_PASSWORD_CONFIRM" ]] || { warn '两次密码不一致，请重试。'; continue; }
    password_is_strong "$ADMIN_PASSWORD" && break
    warn '密码至少 14 位，并同时包含大小写字母、数字和特殊字符。'
  done
fi
if [[ "$SKIP_ADMIN" != true ]]; then
  password_is_strong "$ADMIN_PASSWORD" || die '管理员密码强度不足（至少 14 位，含大小写、数字和特殊字符）。'
fi

[[ "$DB_NAME" =~ ^[A-Za-z0-9_]{1,64}$ ]] || die '数据库名只能包含字母、数字和下划线。'
[[ "$DB_USER" =~ ^[A-Za-z0-9_]{1,32}$ ]] || die '数据库用户名只能包含字母、数字和下划线。'
[[ "$DB_USER" != root ]] || die '请为应用创建独立数据库用户，不要使用 MySQL root 作为应用账户。'
[[ "$DB_PORT" =~ ^[0-9]+$ ]] || die '数据库端口格式不正确。'
[[ "$REDIS_PORT" =~ ^[0-9]+$ ]] || die 'Redis 端口格式不正确。'
[[ "$DB_PASSWORD" != *$'\n'* && "$REDIS_PASSWORD" != *$'\n'* ]] || die '数据库或 Redis 密码不能包含换行符。'
[[ -n "$DB_PASSWORD" ]] || DB_PASSWORD="$(openssl rand -hex 24 2>/dev/null || "$PHP_BIN" -r 'echo bin2hex(random_bytes(24));')"

sql_escape() {
  local value="$1"
  value="${value//\\/\\\\}"
  value="${value//\'/\'\'}"
  printf '%s' "$value"
}
env_quote() {
  local value="$1"
  value="${value//\\/\\\\}"
  value="${value//\"/\\\"}"
  value="${value//\$/\\\$}"
  printf '"%s"' "$value"
}
mysql_root() {
  local -a args=(--connect-timeout=8 -h "$DB_HOST" -P "$DB_PORT" -u "$MYSQL_ROOT_USER")
  [[ -n "$MYSQL_SOCKET" ]] && args+=(--socket="$MYSQL_SOCKET")
  MYSQL_PWD="$MYSQL_ROOT_PASSWORD" "$MYSQL_BIN" "${args[@]}" "$@"
}
mysql_app() {
  local -a args=(--connect-timeout=8 -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" --database="$DB_NAME")
  [[ -n "$MYSQL_SOCKET" ]] && args+=(--socket="$MYSQL_SOCKET")
  MYSQL_PWD="$DB_PASSWORD" "$MYSQL_BIN" "${args[@]}" "$@"
}

if ! mysql_root -Nse 'SELECT 1' >/dev/null 2>&1; then
  if [[ "$NON_INTERACTIVE" == true || ! -t 0 ]]; then
    die "无法连接 MySQL 管理员账户 $MYSQL_ROOT_USER@$DB_HOST:$DB_PORT，请检查密码、端口或使用 --mysql-socket。"
  fi
  read -r -s -p "请输入 MySQL 管理员密码（$MYSQL_ROOT_USER）：" MYSQL_ROOT_PASSWORD; printf '\n'
  mysql_root -Nse 'SELECT 1' >/dev/null 2>&1 || die 'MySQL 管理员认证失败。'
fi

if command -v redis-cli >/dev/null 2>&1; then
  REDIS_ARGS=(-h "$REDIS_HOST" -p "$REDIS_PORT")
  [[ -n "$REDIS_PASSWORD" ]] && REDIS_ARGS+=(-a "$REDIS_PASSWORD")
  redis-cli --no-auth-warning "${REDIS_ARGS[@]}" ping 2>/dev/null | grep -qx PONG \
    || die "Redis 连接失败：$REDIS_HOST:$REDIS_PORT，请确认服务、密码和端口。"
else
  warn '未找到 redis-cli，跳过 Redis 连通性检查；安装后请确认 Redis 服务可用。'
fi

DB_PASSWORD_SQL="$(sql_escape "$DB_PASSWORD")"
DB_NAME_SQL="$(sql_escape "$DB_NAME")"
DB_USER_SQL="$(sql_escape "$DB_USER")"
mysql_root <<SQL
CREATE DATABASE IF NOT EXISTS \`$DB_NAME_SQL\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
SQL
if [[ "$DB_USER" != root ]]; then
  mysql_root <<SQL
CREATE USER IF NOT EXISTS '$DB_USER_SQL'@'127.0.0.1' IDENTIFIED BY '$DB_PASSWORD_SQL';
ALTER USER '$DB_USER_SQL'@'127.0.0.1' IDENTIFIED BY '$DB_PASSWORD_SQL';
CREATE USER IF NOT EXISTS '$DB_USER_SQL'@'localhost' IDENTIFIED BY '$DB_PASSWORD_SQL';
ALTER USER '$DB_USER_SQL'@'localhost' IDENTIFIED BY '$DB_PASSWORD_SQL';
GRANT ALL PRIVILEGES ON \`$DB_NAME_SQL\`.* TO '$DB_USER_SQL'@'127.0.0.1';
GRANT ALL PRIVILEGES ON \`$DB_NAME_SQL\`.* TO '$DB_USER_SQL'@'localhost';
FLUSH PRIVILEGES;
SQL
fi

# Refuse to touch an existing site or database before copying any application
# files.  The complete installer is not an upgrade mechanism: re-importing the
# baseline or regenerating APP_KEY would be unsafe for live encrypted config.
[[ ! -e "$INSTALL_DIR/backend/.env" ]] || die "检测到现有 $INSTALL_DIR/backend/.env。完整安装器只接受新站点/空库，请使用版本化更新包。"
EXISTING_TABLE_COUNT="$(mysql_app -Nse 'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()' | tr -d '[:space:]')"
[[ "$EXISTING_TABLE_COUNT" =~ ^[0-9]+$ ]] || die '无法检查目标数据库现有表数量。'
[[ "$EXISTING_TABLE_COUNT" == 0 ]] || die "目标数据库已有 $EXISTING_TABLE_COUNT 张表。为避免覆盖业务数据，完整安装器已停止；已有站点请使用版本化更新包。"

mkdir -p "$INSTALL_DIR"
if [[ "$PACKAGE_DIR" != "$INSTALL_DIR" ]]; then
  log "复制应用文件到 $INSTALL_DIR"
  mkdir -p "$INSTALL_DIR/backend" "$INSTALL_DIR/frontend"
  if command -v rsync >/dev/null 2>&1; then
    rsync -a --exclude='.env' --exclude='vendor/' --exclude='.phpunit.result.cache' \
      "$PACKAGE_DIR/backend/" "$INSTALL_DIR/backend/"
    rsync -a "$PACKAGE_DIR/frontend/dist/" "$INSTALL_DIR/frontend/dist/"
    rsync -a "$PACKAGE_DIR/install/" "$INSTALL_DIR/install/"
  else
    tar -C "$PACKAGE_DIR/backend" --exclude='.env' --exclude='vendor' --exclude='.phpunit.result.cache' -cf - . \
      | tar -C "$INSTALL_DIR/backend" -xf -
    mkdir -p "$INSTALL_DIR/frontend/dist"
    tar -C "$PACKAGE_DIR/frontend/dist" -cf - . | tar -C "$INSTALL_DIR/frontend/dist" -xf -
    mkdir -p "$INSTALL_DIR/install"
    tar -C "$PACKAGE_DIR/install" -cf - . | tar -C "$INSTALL_DIR/install" -xf -
  fi
  cp -f "$PACKAGE_DIR/database.sql" "$INSTALL_DIR/database.sql"
  [[ -f "$INSTALL_DIR/openapi.yaml" ]] || cp -f "$PACKAGE_DIR/openapi.yaml" "$INSTALL_DIR/openapi.yaml"
else
  log '安装目录就是当前安装包目录，跳过文件复制。'
fi

APP_DIR="$INSTALL_DIR/backend"
FRONTEND_DIR="$INSTALL_DIR/frontend/dist"
[[ -f "$APP_DIR/artisan" ]] || die '安装包缺少 backend/artisan。'
[[ -f "$INSTALL_DIR/database.sql" ]] || die '安装包缺少 database.sql。'
[[ -f "$FRONTEND_DIR/index.html" ]] || die '安装包缺少 frontend/dist/index.html，请重新生成安装包。'

ENV_FILE="$APP_DIR/.env"
# The complete installer is intentionally a fresh-install tool.  Re-running
# it against an existing site would generate a new APP_KEY and invalidate the
# encrypted supplier/payment credentials even if the old .env were backed up.
# Existing sites must use the versioned update package instead.
[[ ! -e "$ENV_FILE" ]] || die "检测到现有 $ENV_FILE。完整安装器只接受新站点/空库；请使用 scripts/apply-update-package.sh 更新已有站点。"

APP_KEY="base64:$(openssl rand -base64 32 | tr -d '\n')"
CALLBACK_SECRET="$(openssl rand -hex 32)"
APP_URL="https://$DOMAIN"
DB_PASSWORD_ENV="$(env_quote "$DB_PASSWORD")"
REDIS_PASSWORD_ENV="$(env_quote "$REDIS_PASSWORD")"
cat > "$ENV_FILE" <<ENV
APP_NAME=Apizes
APP_ENV=production
APP_KEY=$APP_KEY
APP_DEBUG=false
APP_URL=$APP_URL
APP_TIMEZONE=Asia/Shanghai
APP_LOCALE=zh_CN
APP_FALLBACK_LOCALE=zh_CN
BCRYPT_ROUNDS=12
LOG_CHANNEL=stack
LOG_STACK=single
LOG_LEVEL=info
DB_CONNECTION=mysql
DB_HOST=$DB_HOST
DB_PORT=$DB_PORT
DB_DATABASE=$DB_NAME
DB_USERNAME=$DB_USER
DB_PASSWORD=$DB_PASSWORD_ENV
SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=true
SESSION_COOKIE=apizes-session
SESSION_HTTP_ONLY=true
SESSION_SECURE_COOKIE=true
CACHE_STORE=redis
QUEUE_CONNECTION=redis
REDIS_CLIENT=phpredis
REDIS_HOST=$REDIS_HOST
REDIS_PASSWORD=$REDIS_PASSWORD_ENV
REDIS_PORT=$REDIS_PORT
FILESYSTEM_DISK=local
FRONTEND_URL=$APP_URL
APIZES_CORS_ALLOWED_ORIGINS=$APP_URL
SANCTUM_STATEFUL_DOMAINS=$DOMAIN
APIZES_DEMO_SEED_ENABLED=false
APIZES_DEMO_PAYMENTS_ENABLED=false
APIZES_MOCK_PROVIDERS_ENABLED=false
APIZES_RUNTIME_HEARTBEAT_ENABLED=true
APIZES_RUNTIME_HEARTBEAT_FRESH_SECONDS=180
APIZES_RUNTIME_HEARTBEAT_TTL_SECONDS=900
APIZES_PASSWORD_MIN_LENGTH=12
APIZES_PASSWORD_MAX_LENGTH=128
APIZES_PAYMENTS_ENABLED=false
APIZES_PAYMENT_BRIDGE_ENABLED=false
APIZES_PAYMENT_CALLBACK_SECRET=$CALLBACK_SECRET
APIZES_PAYMENT_CALLBACK_TOLERANCE=300
APIZES_ALIPAY_ENABLED=false
APIZES_ALIPAY_NATIVE_ENABLED=true
APIZES_ALIPAY_PAGE_ENABLED=true
APIZES_ALIPAY_WAP_ENABLED=false
APIZES_WECHAT_ENABLED=false
APIZES_WECHAT_NATIVE_ENABLED=true
APIZES_WECHAT_H5_ENABLED=false
APIZES_WECHAT_JSAPI_ENABLED=false
APIZES_WECHAT_APP_ENABLED=false
APIZES_STORAGE_OBJECT_PROVIDER=aws_s3
APIZES_UPSTREAM_RESPONSE_MAX_BYTES=0
VITE_APP_NAME=Apizes
ENV
chmod 600 "$ENV_FILE"

mkdir -p "$APP_DIR/storage/framework/cache" "$APP_DIR/storage/framework/sessions" \
  "$APP_DIR/storage/framework/views" "$APP_DIR/storage/logs" "$APP_DIR/bootstrap/cache"
if id www >/dev/null 2>&1; then
  chown -R www:www "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"
  chmod -R ug+rwX "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"
fi

log '安装 PHP 依赖（生产模式）'
(cd "$APP_DIR" && "$COMPOSER_BIN" install --no-dev --no-interaction --prefer-dist --optimize-autoloader)

# The baseline SQL is also usable by the local MySQL bootstrap, so it contains
# a CREATE DATABASE and USE statement.  The application connection is already
# pointed at the database created above; remove those two statements before
# piping the file to the application user.  CREATE DATABASE is deliberately
# handled as a multi-line statement because database.sql formats its charset
# and collation clauses on following lines.
strip_database_selection() {
  awk '
    BEGIN { skipping_create = 0 }
    {
      line = $0
      if (skipping_create) {
        if (line ~ /;/) {
          skipping_create = 0
        }
        next
      }
      if (line ~ /^[[:space:]]*CREATE[[:space:]]+DATABASE[[:space:]]+IF[[:space:]]+NOT[[:space:]]+EXISTS[[:space:]]+`[^`]+`/) {
        if (line !~ /;/) {
          skipping_create = 1
        }
        next
      }
      if (line ~ /^[[:space:]]*USE[[:space:]]+`[^`]+`[[:space:]]*;/) {
        next
      }
      print
    }
  '
}

log '导入数据库结构和基础 RBAC 数据'
strip_database_selection < "$INSTALL_DIR/database.sql" \
  | mysql_app --default-character-set=utf8mb4

table_exists() {
  local table="$1"
  mysql_app -Nse "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = '$table'" \
    | tr -d '[:space:]' | grep -qx '1'
}

log '补齐 Laravel 队列表迁移'
if ! table_exists jobs; then (cd "$APP_DIR" && "$PHP_BIN" artisan queue:table --quiet); fi
if ! table_exists failed_jobs; then (cd "$APP_DIR" && "$PHP_BIN" artisan queue:failed-table --quiet); fi
if ! table_exists job_batches; then (cd "$APP_DIR" && "$PHP_BIN" artisan queue:batches-table --quiet); fi

log '执行 Laravel 迁移和系统初始化'
(cd "$APP_DIR" && "$PHP_BIN" artisan migrate --force --no-interaction)
(cd "$APP_DIR" && "$PHP_BIN" artisan db:seed --force --no-interaction)
(cd "$APP_DIR" && "$PHP_BIN" artisan storage:link >/dev/null 2>&1 || true)
(cd "$APP_DIR" && "$PHP_BIN" artisan optimize:clear >/dev/null)
(cd "$APP_DIR" && "$PHP_BIN" artisan config:cache >/dev/null)
(cd "$APP_DIR" && "$PHP_BIN" artisan view:cache >/dev/null)

if [[ "$SKIP_ADMIN" == true ]]; then
  warn '已跳过超级管理员创建（--skip-admin）。'
else
  ADMIN_USERNAME_SQL="$(sql_escape "$ADMIN_USERNAME")"
  ADMIN_EMAIL_SQL="$(sql_escape "$ADMIN_EMAIL")"
  if mysql_app -Nse "SELECT COUNT(*) FROM users WHERE username = '$ADMIN_USERNAME_SQL' OR email = '$ADMIN_EMAIL_SQL'" \
    | tr -d '[:space:]' | grep -qx '0'; then
    log '创建超级管理员账户'
    (cd "$APP_DIR" && "$PHP_BIN" artisan apizes:create-super-admin "$ADMIN_USERNAME" "$ADMIN_EMAIL" --password="$ADMIN_PASSWORD")
  else
    warn "用户名或邮箱已存在，跳过超级管理员创建：$ADMIN_USERNAME"
  fi
fi

detect_php_socket() {
  [[ -n "$PHP_SOCKET" ]] && return
  local candidate
  candidate="$(find /tmp -maxdepth 1 -type s -name 'php-cgi-*.sock' -print 2>/dev/null | sort -V | tail -1 || true)"
  if [[ -n "$candidate" ]]; then PHP_SOCKET="unix:$candidate"; else PHP_SOCKET='127.0.0.1:9000'; fi
}
detect_php_socket

write_nginx() {
  [[ "$SKIP_NGINX" == true ]] && { warn '已跳过 Nginx 配置，请在宝塔网站设置中手动配置。'; return; }
  local nginx_bin="$(command -v nginx || true)"
  local conf_dir='/www/server/panel/vhost/nginx'
  [[ -d "$conf_dir" ]] || conf_dir='/etc/nginx/sites-available'
  if [[ -z "$nginx_bin" || ! -d "$conf_dir" ]]; then
    warn '未检测到宝塔 Nginx 配置目录，已跳过自动写入；请参考 installer/README.md。'
    return
  fi
  local conf="$conf_dir/$DOMAIN.conf"
  [[ -f "$conf" ]] && cp -p "$conf" "$conf.backup.$(date +%Y%m%d%H%M%S)"
  cat > "$conf" <<NGINX
server {
    listen 80;
    listen [::]:80;
    server_name $DOMAIN;
    root $FRONTEND_DIR;
    index index.html;
    client_max_body_size 20m;

    location ~* ^/(?:\\.env|database\\.sql|openapi\\.yaml|runtime|backend|vendor|storage)(?:/|$) {
        deny all;
        return 404;
    }

    location ^~ /install {
        deny all;
        return 404;
    }

    location ~ ^/(api(?:/|$)|sanctum/csrf-cookie$|docs(?:/|$)|up$) {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $APP_DIR/public/index.php;
        fastcgi_param DOCUMENT_ROOT $APP_DIR/public;
        fastcgi_param HTTP_PROXY "";
        fastcgi_param PATH_INFO "";
        fastcgi_pass $PHP_SOCKET;
    }

    location / {
        try_files \$uri \$uri/ /index.html;
    }
}
NGINX
  chmod 644 "$conf"
  if "$nginx_bin" -t >/dev/null 2>&1; then
    if command -v systemctl >/dev/null 2>&1; then
      systemctl reload nginx >/dev/null 2>&1 || true
    else
      "$nginx_bin" -s reload >/dev/null 2>&1 || true
    fi
    log "Nginx 配置已写入：$conf"
  else
    warn "Nginx 配置校验失败，已保留文件 $conf，请先修正宝塔站点配置再 reload。"
  fi
}

write_supervisor() {
  [[ "$SKIP_SUPERVISOR" == true ]] && { warn '已跳过 Supervisor 配置，请手动启动 queue:work。'; return; }
  local supervisorctl="$(command -v supervisorctl || true)"
  local conf_dir=''
  for candidate in /etc/supervisor/conf.d /etc/supervisord.d /www/server/panel/plugin/supervisor/config; do
    if [[ -d "$candidate" ]]; then conf_dir="$candidate"; break; fi
  done
  if [[ -z "$conf_dir" ]]; then
    warn '未检测到 Supervisor 配置目录，已跳过自动写入；请参考 installer/README.md。'
    return
  fi
  local conf="$conf_dir/apizes-worker.conf"
  [[ -f "$conf" ]] && cp -p "$conf" "$conf.backup.$(date +%Y%m%d%H%M%S)"
  local run_user='www'; id www >/dev/null 2>&1 || run_user='root'
  cat > "$conf" <<SUPERVISOR
[program:apizes-queue]
command=$PHP_BIN $APP_DIR/artisan queue:work redis --sleep=3 --tries=3 --timeout=120 --max-time=3600
directory=$APP_DIR
user=$run_user
numprocs=1
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
redirect_stderr=true
stdout_logfile=$APP_DIR/storage/logs/queue-worker.log
stdout_logfile_maxbytes=20MB
stdout_logfile_backups=10
stopwaitsecs=30
SUPERVISOR
  chmod 644 "$conf"
  if [[ -n "$supervisorctl" ]]; then
    "$supervisorctl" reread >/dev/null 2>&1 || true
    "$supervisorctl" update apizes-queue >/dev/null 2>&1 || true
    "$supervisorctl" restart apizes-queue >/dev/null 2>&1 || "$supervisorctl" start apizes-queue >/dev/null 2>&1 || true
  fi
  log "Supervisor 队列配置已写入：$conf"
}

write_scheduler() {
  [[ "$SKIP_CRON" == true ]] && { warn '已跳过 Scheduler 定时任务，请手动执行 schedule:run。'; return; }
  local cron_dir='/etc/cron.d'
  [[ -d "$cron_dir" ]] || { warn '系统没有 /etc/cron.d，已跳过 Scheduler；请参考 installer/README.md。'; return; }
  local run_user='www'; id www >/dev/null 2>&1 || run_user='root'
  local cron_file="$cron_dir/apizes-scheduler"
  [[ -f "$cron_file" ]] && cp -p "$cron_file" "$cron_file.backup.$(date +%Y%m%d%H%M%S)"
  cat > "$cron_file" <<CRON
SHELL=/bin/bash
PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin
* * * * * $run_user cd $APP_DIR && $PHP_BIN artisan schedule:run >> $APP_DIR/storage/logs/scheduler.log 2>&1
CRON
  chmod 644 "$cron_file"
  log "Laravel Scheduler 已写入：$cron_file"
}

write_nginx
write_supervisor
write_scheduler

log '执行生产配置检查'
if (cd "$APP_DIR" && "$PHP_BIN" artisan apizes:check-config --environment=production); then
  log '生产配置检查通过。'
else
  warn '生产配置检查未通过，请先完成 HTTPS、支付或其他系统配置，再重新执行：'
  warn "cd $APP_DIR && $PHP_BIN artisan apizes:check-config --environment=production"
fi

cat <<SUMMARY

============================================================
Apizes 宝塔安装完成
============================================================
站点域名：$DOMAIN
安装目录：$INSTALL_DIR
管理后台：https://$DOMAIN/login
超级管理员：$ADMIN_USERNAME
数据库：$DB_NAME（应用用户：$DB_USER）

下一步：
1. 在宝塔为 $DOMAIN 申请并强制 HTTPS，然后 reload Nginx。
2. 登录后台「系统配置」，填写支付宝/微信支付、对象存储和上游供应商凭证。
3. 在「接口市场」检查商品和供应商路由，使用在线调试验证上游响应。
4. 修改超级管理员初始密码，并妥善保存数据库配置：$ENV_FILE
5. 查看运行状态：supervisorctl status apizes-queue

说明：安装器不会自动申请 SSL 证书，也不会启用演示数据、模拟供应商或模拟支付。
============================================================
SUMMARY
