# Apizes 部署手册：安装、上线、运维与排障

> 适用项目：Apizes API 聚合交易平台
>
> 适用场景：宝塔 Linux 服务器、Nginx + PHP-FPM、MySQL 8、Redis 7。
>
> 本文是一份面向站点管理员的可执行手册。命令中的 `/www/wwwroot/你的域名/apizes-bt`、域名、用户名和密码都必须替换成实际值。所有密钥、证书私钥、数据库密码和 SMTP/短信凭证只应填写在服务器或后台配置页面，不能提交到代码仓库、工单或聊天记录。
>
> 文档分工：本手册覆盖首次安装、生产配置、上线验收和日常运维；打包、发布、升级与回滚见 [UPDATE.md](UPDATE.md)；功能、数据模型与业务规则见 [FUNCTIONAL_OVERVIEW.md](FUNCTIONAL_OVERVIEW.md)。

---

## 0. 先看结论：推荐的生产部署方式

Apizes 的生产目录建议保持下面的结构：

~~~text
/www/wwwroot/market.example.com/apizes-bt/
├── backend/                 # Laravel 应用（不能作为公网静态目录）
│   ├── artisan
│   ├── public/index.php
│   ├── storage/             # 运行日志、归档和缓存，需让 www 可写
│   └── .env                 # 生产密钥，权限 600，不进入发布包
├── frontend/
│   └── dist -> releases/release-YYYYMMDDHHMMSS
├── frontend/releases/       # 每个前端版本一个不可变目录
├── database.sql             # 全新安装基线，只用于新库初始化
├── openapi.yaml             # 机器可读接口契约
├── docs/                    # 部署、升级、功能与设计文档
├── install/                 # 首次网页安装入口，安装完成后自动锁定
└── installer/install.sh    # CLI 安装器
~~~

推荐让控制台和 API 使用同一个 HTTPS 域名，例如 `https://market.example.com`。这样浏览器 Cookie、CSRF 和 CORS 最简单，也不需要额外跨域配置。若必须拆成两个域名，必须同时修改前端构建时的 API 地址、Laravel 的 `FRONTEND_URL`、`SANCTUM_STATEFUL_DOMAINS` 和 `APIZES_CORS_ALLOWED_ORIGINS`，详见第 6 节。

首次安装使用完整包；已有站点升级只使用版本化更新包，不要把 `database.sql` 重新导入业务库，也不要重复执行完整安装器。

---

## 1. 服务器准备（宝塔）

### 1.1 建议资源

最低配置取决于接口调用量。小规模上线建议至少 2 vCPU、4 GB RAM、40 GB SSD；生产日志、归档和数据库增长较快时建议 4 vCPU、8 GB RAM 起步，并把 MySQL、Redis 和归档存储纳入监控。资源不足时优先扩容数据库磁盘和 Redis 内存，不要通过删除账务数据解决空间问题。

### 1.2 宝塔软件

在宝塔软件商店安装并启动：

- Nginx（推荐 1.22+）；
- MySQL 8.0（字符集 `utf8mb4`）；
- PHP 8.2（CLI 和 PHP-FPM 必须是同一主版本）；
- Redis 7.x；
- Supervisor 管理器；
- Composer（精简包、CLI 安装和后续升级需要）。

PHP 必须安装以下扩展：

~~~text
pdo_mysql
mbstring
openssl
curl
fileinfo
bcmath（金额与额度计算依赖）
redis（phpredis）
~~~

首次网页安装若完整包自带 `backend/vendor`，网页安装器可以在没有 Composer/PHP CLI 的情况下完成基础安装；但仍建议安装 CLI 和 Composer，因为后续迁移、缓存、更新和故障排查都需要它们。PHP 的 `proc_open`、`proc_close`、`proc_get_status` 不能被禁用，否则网页安装器无法调用 CLI；若使用内置 vendor 的纯 Web 安装，安装器会尽量走 PDO 原生流程，但运维仍应开启 CLI。

检查版本和扩展：

~~~bash
php -v
php -m | grep -E 'pdo_mysql|mbstring|openssl|curl|fileinfo|bcmath|redis'
composer --version
redis-cli ping
mysql --version
~~~

宝塔多版本 PHP 常见 CLI 路径为 `/www/server/php/82/bin/php`。后文用 `PHP_BIN` 表示实际路径，例如：

~~~bash
PHP_BIN=/www/server/php/82/bin/php
~~~

### 1.3 DNS、防火墙和时间

1. 将域名 A/AAAA 记录解析到服务器公网 IP；
2. 放行 TCP 80、443；MySQL/Redis 不要暴露到公网；
3. 设置服务器时区为 `Asia/Shanghai` 或与业务一致；
4. 确认服务器时间通过 NTP 同步，支付签名和验证码有效期依赖准确时间；
5. 为站点、数据库和对象存储规划独立备份，不要把备份放在同一块磁盘。

---

## 2. 数据库和 Redis 准备

### 2.1 通过宝塔创建数据库（网页安装必需）

在宝塔「数据库 → 添加数据库」创建一个空库：

- 数据库名：例如 `apizes`；
- 用户名：例如 `apizes_app`，不要使用 `root`；
- 密码：使用随机长密码并保存到密码管理器；
- 字符集：`utf8mb4`；
- 排序规则：`utf8mb4_unicode_ci`（或服务器统一的 utf8mb4 排序规则）；
- 访问权限：仅本机（`127.0.0.1`/`localhost`）。

网页安装器会连接这个数据库并执行基线导入。数据库必须是空库；若已存在业务表或用户数据，网页安装器会停止以避免覆盖。

### 2.2 CLI 安装器的数据库行为

CLI 安装器可以使用 MySQL 管理员账号创建数据库和应用用户，然后以应用用户导入结构。可用 `--db-host`、`--db-port`、`--db-name`、`--db-user`、`--db-password` 指定连接；若宝塔使用 Unix Socket，可增加 `--mysql-socket /tmp/mysql.sock`。

MySQL 管理员密码只在交互提示中输入，不要把密码写进公开脚本。完整安装器不会执行 `DROP DATABASE`，并且在发现已有表或已有 `.env` 时会主动停止；已有业务站点必须走版本化更新流程，不能重新导入基线。

### 2.3 Redis

Redis 只监听本机或内网地址，并按需设置密码。生产必须使用 Redis 作为缓存和队列：

~~~env
CACHE_STORE=redis
QUEUE_CONNECTION=redis
REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
REDIS_PASSWORD="<redis-password-or-empty>"
~~~

在安装前验证：

~~~bash
redis-cli -h 127.0.0.1 -p 6379 ping
# 有密码时：redis-cli -h 127.0.0.1 -p 6379 -a '<redis-password>' ping
~~~

---

## 3. 方式一：宝塔网页安装（适合第一次部署）

### 3.1 上传并解压完整包

1. 在宝塔「网站 → 添加站点」绑定域名，例如 `market.example.com`；
2. 临时把网站根目录设置为解压后的包根目录（该目录应能看到 `backend`、`frontend`、`database.sql`、`install`）；
3. 上传 `apizes-bt-installer-<version>.tar.gz`，核对 SHA-256 后解压；
4. 确保站点运行用户（通常为 `www`）对 `backend` 和 `install` 有读取权限，对 `backend/storage`、`backend/bootstrap/cache` 有写权限；
5. 在宝塔 PHP 设置中选择 PHP 8.2，并安装第 1 节的扩展。

### 3.2 打开安装向导

访问：

~~~text
https://你的域名/install
~~~

如果还没有证书，可以临时使用 HTTP，但安装完成后必须立即申请证书并强制 HTTPS。安装页面会检查 PHP、PDO MySQL、OpenSSL、Mbstring、cURL、Redis、`database.sql` 和目录可写性。

网页表单填写：

| 分组 | 填写内容 |
| --- | --- |
| 站点地址 | 最终访问地址，例如 `https://market.example.com`，不要带多余路径 |
| 数据库 | 宝塔创建的主机、端口、数据库名、应用用户和密码 |
| Redis | 地址、端口和密码；无密码可留空 |
| 超级管理员 | 用户名、邮箱、确认密码 |

管理员密码至少 14 位，并同时包含大小写字母、数字和特殊字符。不要使用域名、用户名、公司名或常见短语。

点击「开始安装」后不要刷新或重复提交。安装器会：

1. 检查数据库和 Redis；
2. 导入 `database.sql` 基线和权限数据；
3. 生成新的 `APP_KEY` 与支付回调密钥；
4. 写入生产 `.env`（权限 600）；
5. 安装依赖（若包内带 vendor 可直接使用）；
6. 执行迁移、基础 Seeder、缓存和存储链接；
7. 创建 `super_admin` 角色的初始超级管理员；
8. 写入 `installer/.installed` 锁文件。

### 3.3 安装成功后必须做的事

安装页面显示成功后：

1. 把宝塔网站运行目录改为 `frontend/dist`；
2. 按第 6 节配置 Nginx，把 API、CSRF 和公开文档转发给 Laravel；
3. 申请 SSL 并开启强制 HTTPS；
4. 确认 `/install` 返回 404/拒绝访问；
5. 登录 `/login`，修改初始密码；
6. 在后台「系统配置」填写邮件、短信、对象存储、支付和站点信息；
7. 配置 Supervisor 队列和 Scheduler；
8. 执行第 9 节的配置门禁和第 13 节的上线验收。

网页安装入口完成后会锁定。看到“网页安装已锁定”是正常现象；已有站点不要再次从网页安装器重装，更新使用 CLI/更新包。

### 3.4 网页安装常见限制

- 网页安装只接受空数据库，检测到已有 `.env` 或业务数据会停止；
- 完整包默认内置 vendor，但精简包需要 PHP CLI 和 Composer；
- PHP `proc_open` 被禁用时，网页安装器可能无法执行 Artisan；
- 网页安装器不会自动申请 SSL、配置真实支付商户或发送真实短信；
- 安装成功后仍需手工配置 Nginx、Supervisor 和定时任务（如果安装器无法写入这些目录）。

---

## 4. 方式二：CLI 一键安装（生产更推荐）

CLI 安装更适合正式服务器，因为错误输出完整、便于自动化；它只接受新站点/空数据库，后续升级请使用版本化更新包。

### 4.1 解压和校验

~~~bash
mkdir -p /tmp/apizes-install
tar -xzf apizes-bt-installer-<version>.tar.gz -C /tmp/apizes-install
cd /tmp/apizes-install/apizes-bt
sha256sum /path/to/apizes-bt-installer-<version>.tar.gz
~~~

macOS 可使用 `shasum -a 256`。核对发布方提供的校验值一致后再执行安装。

### 4.2 交互式安装（推荐）

~~~bash
sudo bash install.sh \
  --domain market.example.com \
  --admin-email admin@example.com
~~~

安装器会隐藏输入管理员初始密码和 MySQL 管理员密码，应用数据库密码省略时会随机生成。若站点路径不是 `/www/wwwroot/域名`，增加：

~~~bash
--install-dir /www/wwwroot/market.example.com/apizes-bt
~~~

### 4.3 无人值守安装

适合 CI 或面板脚本，但密码会出现在进程参数/历史记录中，执行后必须清理历史并立即轮换：

~~~bash
sudo bash install.sh \
  --non-interactive \
  --domain market.example.com \
  --admin-email admin@example.com \
  --admin-password '<strong-password>' \
  --mysql-root-password '<mysql-root-password>' \
  --db-name apizes \
  --db-user apizes_app \
  --db-password '<application-db-password>' \
  --redis-host 127.0.0.1 \
  --redis-port 6379 \
  --redis-password '<redis-password>'
~~~

更安全的做法是使用交互式安装，或从受保护的 CI secret 注入参数，不要把命令保存到仓库。

### 4.4 常用选项

| 选项 | 说明 |
| --- | --- |
| `--domain` | 必填，站点域名；可带 `http://`/`https://`，安装器会规范化 |
| `--install-dir` | 自定义安装目录，必须是绝对路径 |
| `--admin-username` | 初始超级管理员用户名，默认 `superadmin` |
| `--admin-email` | 初始超级管理员邮箱 |
| `--admin-password` | 初始密码，至少 14 位强密码 |
| `--db-*` | 应用数据库连接参数 |
| `--mysql-root-*` | 创建数据库/用户时使用的 MySQL 管理员连接 |
| `--mysql-socket` | MySQL Unix Socket 路径 |
| `--redis-*` | Redis 地址、端口、密码 |
| `--php-socket` | PHP-FPM Socket 或 `host:port`，自动探测失败时指定 |
| `--skip-nginx` | 不写宝塔 Nginx，改为手动配置 |
| `--skip-supervisor` | 不写 Supervisor，改为手动启动队列 |
| `--skip-cron` | 不写 `/etc/cron.d/apizes-scheduler`，改为手动配置 Scheduler |
| `--skip-admin` | 全新空库安装时跳过管理员创建；不能用于已有站点升级 |
| `--non-interactive` | 缺参数时直接失败，不弹出提示 |

### 4.5 CLI 安装器完成的检查

安装器会检测 root 权限、PHP 8.2+、Composer、MySQL、Redis、OpenSSL 和 PHP 扩展，且会拒绝已有 `.env` 或已有数据库表，创建最小权限应用数据库用户，生成 `.env`，导入基线，运行迁移和 Seeder，并尝试写入 Nginx、Supervisor 与 cron。自动配置失败时会给出警告，但不会伪造“服务已启动”；必须按第 6、7 节手动验收。

---

## 5. 方式三：无安装器时的手动部署

只有在 CLI/网页安装器不可用时才使用本节。所有命令都在应用目录执行，并把 `PHP_BIN` 替换为 PHP 8.2 CLI。

~~~bash
APP_DIR=/www/wwwroot/market.example.com/apizes-bt
PHP_BIN=/www/server/php/82/bin/php
cd "$APP_DIR/backend"

# 1) 依赖（完整包已有 vendor 时可跳过）
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

# 2) 从无密钥模板复制后编辑生产配置（完整包通常带有此模板）
cp .env.example .env
$PHP_BIN artisan key:generate --force

# 3) 先以应用数据库用户导入 database.sql 的基线（新库才允许）。
#    下面的 awk 会完整移除可能跨多行的 CREATE DATABASE 和 USE，
#    不要用简单的 sed 删除首行，否则会把 CHARACTER SET/COLLATE 残留给 MySQL。
awk '
  BEGIN { skip = 0 }
  {
    if (skip) { if ($0 ~ /;/) skip = 0; next }
    if ($0 ~ /^[[:space:]]*CREATE[[:space:]]+DATABASE[[:space:]]+IF[[:space:]]+NOT[[:space:]]+EXISTS[[:space:]]+`[^`]+`/) {
      if ($0 !~ /;/) skip = 1
      next
    }
    if ($0 ~ /^[[:space:]]*USE[[:space:]]+`[^`]+`[[:space:]]*;/) next
    print
  }
' "$APP_DIR/database.sql" | mysql --default-character-set=utf8mb4 \
  -h 127.0.0.1 -P 3306 -u apizes_app -p apizes

# 4) 迁移、基础权限/配置、存储和缓存
$PHP_BIN artisan migrate --force --no-interaction
$PHP_BIN artisan db:seed --force --no-interaction
$PHP_BIN artisan storage:link || true
$PHP_BIN artisan optimize:clear
$PHP_BIN artisan config:cache
$PHP_BIN artisan route:cache
$PHP_BIN artisan view:cache

# 5) 创建独立初始超级管理员（不要在生产启用演示 Seeder）
$PHP_BIN artisan apizes:create-super-admin superadmin admin@example.com
~~~

手动部署后继续执行 Nginx、权限、Supervisor、cron、SSL 和验收步骤。不要把 `APP_KEY`、`.env` 或数据库密码贴到终端输出中。

`backend/database/migrations` 只维护 `database.sql` 基线之后的增量变更，不替代基线：全新安装先导入基线再执行迁移，已有站点升级只执行迁移。

---

## 6. 宝塔网站、Nginx 与前端配置

### 6.1 站点根目录

生产站点根目录应为：

~~~text
/www/wwwroot/market.example.com/apizes-bt/frontend/dist
~~~

Laravel 的 `backend/public` 不是前端根目录，不能把整个 `backend` 暴露给 Nginx。只有 PHP-FPM 的 `SCRIPT_FILENAME` 指向 `backend/public/index.php`。

### 6.2 同域名推荐配置

在宝塔「网站 → 配置文件」确认至少包含以下逻辑。Socket 路径按服务器实际 PHP 8.2 配置调整：

~~~nginx
server {
    listen 80;
    listen [::]:80;
    server_name market.example.com;
    root /www/wwwroot/market.example.com/apizes-bt/frontend/dist;
    index index.html;
    client_max_body_size 20m;

    # 禁止读取部署文件、后端源码和运行目录
    location ~* ^/(?:\.env|database\.sql|openapi\.yaml|runtime|backend|vendor|storage)(?:/|$) {
        deny all;
        return 404;
    }

    # 安装完成后锁住网页安装入口
    location ^~ /install {
        deny all;
        return 404;
    }

    # API、Sanctum CSRF、公开文档和健康检查交给 Laravel
    location ~ ^/(api(?:/|$)|sanctum/csrf-cookie$|docs(?:/|$)|up$) {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME /www/wwwroot/market.example.com/apizes-bt/backend/public/index.php;
        fastcgi_param DOCUMENT_ROOT /www/wwwroot/market.example.com/apizes-bt/backend/public;
        fastcgi_param HTTP_PROXY "";
        fastcgi_param PATH_INFO "";
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
    }

    # Vue SPA 刷新时回到 index.html
    location / {
        try_files $uri $uri/ /index.html;
    }
}
~~~

如果使用宝塔自动生成的 HTTPS server，请把同样的 `root`、location 和 PHP-FPM 规则同步到 443 server；HTTP 只做 301 跳转。配置完成后：

~~~bash
nginx -t
systemctl reload nginx
~~~

### 6.3 前后端分域名

分域名时，例如控制台 `https://console.example.com`、API `https://api.example.com`：

- 前端构建前设置 `VITE_API_BASE_URL=https://api.example.com/api`；
- 如页面生成公开调用示例，设置 `VITE_API_PUBLIC_ORIGIN=https://api.example.com`；
- 后端 `.env` 设置 `FRONTEND_URL=https://console.example.com`；
- `SANCTUM_STATEFUL_DOMAINS=console.example.com`（只写主机和端口，不写协议、路径）；
- `APIZES_CORS_ALLOWED_ORIGINS=https://console.example.com`（必须是完整 HTTPS Origin，不可使用 `*`）；
- 允许跨域凭证，确认浏览器 Cookie 的 `Secure`、`HttpOnly`、`SameSite` 和 `SESSION_DOMAIN` 与域名规划一致；
- API 域名仍需把 `/api`、`/sanctum/csrf-cookie`、`/docs` 转到同一个 Laravel 应用。

跨域改动后必须实际打开登录页，检查浏览器 Network 中 CSRF Cookie、`X-XSRF-TOKEN` 和登录请求，而不是只看 Nginx 返回 200。

---

## 7. 生产 `.env` 配置基线

安装器会生成大部分基础值。手动部署或修改环境时，至少确认以下配置（示例中的值均为占位符）：

~~~env
APP_NAME=Apizes
APP_ENV=production
APP_KEY="base64:<32-byte-random-key>"
APP_DEBUG=false
APP_URL=https://market.example.com
APP_TIMEZONE=Asia/Shanghai
APP_LOCALE=zh_CN
APP_FALLBACK_LOCALE=zh_CN

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=apizes
DB_USERNAME=apizes_app
DB_PASSWORD="<database-password>"

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=true
SESSION_COOKIE=apizes-session
SESSION_HTTP_ONLY=true
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=lax

CACHE_STORE=redis
QUEUE_CONNECTION=redis
REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
REDIS_PASSWORD="<redis-password>"

FILESYSTEM_DISK=local
FRONTEND_URL=https://market.example.com
APIZES_CORS_ALLOWED_ORIGINS=https://market.example.com
SANCTUM_STATEFUL_DOMAINS=market.example.com

APIZES_DEMO_SEED_ENABLED=false
APIZES_DEMO_PAYMENTS_ENABLED=false
APIZES_MOCK_PROVIDERS_ENABLED=false
APIZES_RUNTIME_HEARTBEAT_ENABLED=true
APIZES_RUNTIME_HEARTBEAT_FRESH_SECONDS=180
APIZES_RUNTIME_HEARTBEAT_TTL_SECONDS=900
APIZES_PASSWORD_MIN_LENGTH=12
APIZES_PASSWORD_MAX_LENGTH=128
APIZES_PAYMENT_CALLBACK_SECRET="<random-long-secret>"
APIZES_PAYMENT_BRIDGE_ENABLED=false
~~~

文件权限：

~~~bash
chown www:www "$APP_DIR/backend/.env"
chmod 600 "$APP_DIR/backend/.env"
chown -R www:www "$APP_DIR/backend/storage" "$APP_DIR/backend/bootstrap/cache"
chmod -R ug+rwX "$APP_DIR/backend/storage" "$APP_DIR/backend/bootstrap/cache"
~~~

### 7.1 哪些配置放 `.env`，哪些配置放后台

系统配置中心读取优先级是：数据库中的安全配置 > `.env` > 代码默认值。后台保存的敏感字段会用 `APP_KEY` 加密，页面和 API 不回显明文。以下部署级配置仍必须放 `.env`，不能通过后台修改：

- `APP_KEY`、数据库连接、Redis 密码；
- PHP 文件系统根目录和站点运行路径；
- CORS 白名单、Sanctum 信任域名；
- 生产调试开关、队列驱动和缓存驱动；
- 其他会影响启动或安全边界的环境变量。

修改 `.env` 后必须清理/重建配置缓存，并重启队列：

~~~bash
cd "$APP_DIR/backend"
$PHP_BIN artisan optimize:clear
$PHP_BIN artisan config:cache
$PHP_BIN artisan queue:restart
supervisorctl restart apizes-queue
~~~

不要直接更换 `APP_KEY`。供应商凭证、支付私钥、SMTP 密码和短信密钥依赖它加密；轮换前先制定密文迁移和回滚方案。

---

## 8. 队列、Scheduler 和运行心跳

生产环境不能只启动 Nginx/PHP-FPM。必须长期运行：

1. Redis；
2. Laravel Queue Worker；
3. Laravel Scheduler（每分钟触发 `schedule:run`，或使用 `schedule:work`）。

### 8.1 Supervisor 队列配置

在 `/etc/supervisor/conf.d/apizes-worker.conf`（宝塔也可能使用自己的 Supervisor 配置目录）写入：

~~~ini
[program:apizes-queue]
command=/www/server/php/82/bin/php /www/wwwroot/market.example.com/apizes-bt/backend/artisan queue:work redis --sleep=3 --tries=3 --timeout=120 --max-time=3600
directory=/www/wwwroot/market.example.com/apizes-bt/backend
user=www
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
redirect_stderr=true
stdout_logfile=/www/wwwroot/market.example.com/apizes-bt/backend/storage/logs/queue-worker.log
stdout_logfile_maxbytes=20MB
stdout_logfile_backups=10
stopwaitsecs=30
~~~

应用：

~~~bash
supervisorctl reread
supervisorctl update
supervisorctl restart apizes-queue
supervisorctl status apizes-queue
~~~

队列进程必须使用与 PHP-FPM 相同的 PHP 8.2 和同一份 `.env`。不要用开发环境的 `queue:listen` 代替生产 worker。

### 8.2 Scheduler

推荐用 `/etc/cron.d/apizes-scheduler`：

~~~cron
SHELL=/bin/bash
PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin
* * * * * www cd /www/wwwroot/market.example.com/apizes-bt/backend && /www/server/php/82/bin/php artisan schedule:run >> /www/wwwroot/market.example.com/apizes-bt/backend/storage/logs/scheduler.log 2>&1
~~~

或由 Supervisor 常驻：

~~~ini
[program:apizes-scheduler]
command=/www/server/php/82/bin/php /www/wwwroot/market.example.com/apizes-bt/backend/artisan schedule:work
directory=/www/wwwroot/market.example.com/apizes-bt/backend
user=www
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
redirect_stderr=true
stdout_logfile=/www/wwwroot/market.example.com/apizes-bt/backend/storage/logs/scheduler.log
~~~

当前计划任务包括：

| 频率 | 任务 |
| --- | --- |
| 每分钟 | 运行心跳、待处理调用补偿、支付查单、退款查单 |
| 每小时 | 套餐过期、佣金释放、日统计聚合 |
| 每天 03:15 | 调用请求/响应正文归档 |

部署进程后可先手工执行一次：

~~~bash
cd "$APP_DIR/backend"
$PHP_BIN artisan apizes:runtime-heartbeat
$PHP_BIN artisan schedule:list
~~~

### 8.3 健康检查

~~~bash
curl -fsS https://market.example.com/api/health
~~~

生产健康接口会检查数据库、Redis、Scheduler 和 Queue Worker。心跳状态为 `waiting`、`stale` 或 `error` 时应视为故障并告警；`disabled` 只适合本地环境。发现队列积压时先查 Supervisor、Redis 和 `failed_jobs`，不要直接清空队列。

Scheduler 每分钟执行 `apizes:runtime-heartbeat`：先记录调度心跳，再向 Redis 队列派发队列进程心跳。因此 Scheduler 或 Queue Worker 任一停止，健康接口都会在新鲜期过后返回 HTTP 503；部署启动进程后可手工执行一次心跳命令，等待队列消费后再检查健康接口。

---

## 9. SSL、权限和安全加固

1. 在宝塔「网站 → SSL」申请可信证书，启用 HTTPS 和强制 HTTPS；
2. `APP_URL`、支付通知地址、邮件链接和前端公开 API Origin 都使用最终 HTTPS 地址；
3. Nginx 禁止访问 `.env`、`database.sql`、`backend`、`vendor`、`storage` 和 `runtime`；
4. 安装完成后锁定或删除网页 `/install` 入口（保留锁文件用于审计）；
5. `.env` 权限 600，`storage`/`bootstrap/cache` 仅给运行用户写权限；
6. MySQL、Redis、Supervisor 管理端不开放公网；
7. 防火墙限制 PHP-FPM/队列进程出站访问内网、回环和云元数据地址；
8. 生产关闭演示 Seeder、Mock 上游、演示支付和调试模式；
9. 定期轮换密码；
10. API Key 泄露时立即吊销并重建，供应商/支付/短信密钥轮换要同步更新后台配置和缓存；
11. 定期备份数据库、`.env`（加密保存）、上传文件和归档索引，并演练恢复。

生产门禁命令：

~~~bash
cd "$APP_DIR/backend"
$PHP_BIN artisan apizes:check-config --environment=production
~~~

命令会拒绝调试模式、非 HTTPS、演示能力、Mock 上游、缺少 `APP_KEY`/回调密钥、关闭或时间窗口无效的运行心跳、非 Redis 缓存/队列、非数据库或未加密 Session、非 Secure/HttpOnly Cookie、通配 CORS 和不可信 Sanctum 域名等不安全配置。它不能代替证书有效性、支付签约、短信资质和隐私合规审查。

---

## 10. 首次登录和后台初始化

### 10.1 超级管理员

使用安装器创建的账号登录后，立即：

1. 修改初始密码；
2. 检查「日志记录」中的登录和操作记录；
3. 创建日常运营账号，不要多人共用超级管理员；
4. 为运营、财务、客服、供应商维护人员创建最小权限角色。

超级管理员角色是 `super_admin`，拥有自定义角色和权限资源管理能力。普通角色只能授予自己拥有的权限；不要为了“方便”给所有账号开放全部权限。

### 10.2 推荐后台配置顺序

1. 「系统配置 → 基础设置」：系统名称、Logo、备案号、客服联系方式、时区；
2. 「系统配置 → 邮件设置」：SMTP 发件服务；
3. 「系统配置 → 短信设置」：阿里云、腾讯云或自定义 HTTPS 短信网关；
4. 「系统配置 → 存储设置」：本地或 S3 兼容对象存储；
5. 「系统配置 → 支付设置」：支付宝/微信渠道及具体支付产品；
6. 「系统配置 → 网关设置」：请求体限制、限流和上游响应保留上限；
7. 「系统配置 → 推广设置」：层级、比例、结算等待期和最低提现额；
8. 「供应渠道」：供应商基础地址、请求协议、超时、凭证位置和路由；
9. 「接口市场」：分类、商品介绍、请求/响应字段、成本价、零售价和次数套餐；
10. 使用商品详情的在线调试完成一次真实上游验收，再向客户开放商品。

---

## 11. 邮件、短信、对象存储和支付配置

### 11.1 SMTP 邮件

生产注册、找回密码和验证码应使用真实 SMTP：

~~~env
MAIL_MAILER=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=465
MAIL_USERNAME=<smtp-user>
MAIL_PASSWORD=<smtp-password>
MAIL_SCHEME=smtps
MAIL_FROM_ADDRESS=no-reply@example.com
MAIL_FROM_NAME="Apizes"
APIZES_REGISTRATION_VERIFICATION_REQUIRED=true
~~~

当前 Laravel 配置读取 `MAIL_SCHEME`：465/SSL 通常使用 `smtps`，587/STARTTLS 通常使用 `smtp`。实际值以邮件服务商要求为准。在后台「邮件设置」保存后发送一封注册/找回测试邮件；不要把 `MAIL_PASSWORD` 写进前端或公开日志。验证码默认有效期 10 分钟、冷却 60 秒、单次消费。

### 11.2 短信验证码

后台「系统配置 → 短信设置」支持：

- 阿里云短信：AccessKeyId、AccessKeySecret、地域、签名、TemplateCode；
- 腾讯云短信：SecretId、SecretKey、SDKAppID、地域、签名、TemplateId；
- 自定义 HTTPS 网关：请求方法、地址、请求头/查询参数/请求体 JSON，可使用 `${phone}`、`${code}`、`${template_code}` 变量。

保存后点击「验证短信配置」进行干运行检查。只有明确填写测试手机号并确认发送时才会产生真实短信费用。短信密钥会加密保存且不回显；自定义地址不得指向回环、内网或云元数据地址。确认模板变量名与服务商模板一致后，再打开 `sms.enabled`。

### 11.3 对象存储（COS/OSS/S3/MinIO）

在「系统配置 → 存储设置」切换默认存储磁盘为 `s3`，填写：

| 字段 | 腾讯云 COS 示例 | 阿里云 OSS 示例 |
| --- | --- | --- |
| 服务商 | `tencent_cos` | `aliyun_oss` |
| Endpoint | `https://cos.ap-guangzhou.myqcloud.com` | `https://oss-cn-hangzhou.aliyuncs.com` |
| 地域 | `ap-guangzhou` | `oss-cn-hangzhou` |
| Bucket | 通常为 `bucket-appid` | OSS Bucket 名称 |
| Path Style | 通常关闭 | 通常关闭 |

也支持 AWS S3、MinIO 和其他 S3 兼容服务。填写访问密钥、私密密钥、Bucket、Endpoint、地域、可选访问 URL 和目录前缀后，点击「测试当前存储」。探针会写入、读取并删除随机文件；测试结果写入审计日志。对象存储切换前不要删除本地历史归档，旧批次仍可能按原磁盘读取。探针和归档请求的等待时间可通过 `AWS_CONNECT_TIMEOUT`、`AWS_REQUEST_TIMEOUT` 限制。

### 11.4 支付渠道和产品权限

支付总开关、渠道开关和具体产品开关是三层独立配置。只有三层都启用且凭证完整，产品才会出现在可用支付方式中。

当前版本已实现：

- 支付宝 Native 当面付（扫码）；
- 支付宝电脑网站支付（Page，桌面收银台）；
- 微信 Native 扫码支付。

当前代码中支付宝手机网站支付（WAP）、微信 H5、微信 JSAPI、微信 APP 标记为未接入，保持关闭，不要只打开开关就对外销售。

支付宝需要 AppID、商户 PID、应用私钥、支付宝公钥、网关、异步通知地址；电脑网站支付还需要同步跳转/return 地址。微信需要 AppID、商户号、证书序列号、API v3 密钥、商户私钥、平台证书及通知地址。真实通知地址：

~~~text
POST https://你的域名/api/payment/notify/alipay
POST https://你的域名/api/payment/notify/wechat
POST https://你的域名/api/payment/notify/alipay/refund
POST https://你的域名/api/payment/notify/wechat/refund
~~~

生产支付步骤：

1. 在支付宝/微信商户后台完成产品签约、证书和回调白名单；
2. 在 Apizes 后台分别填写凭证并保存；
3. 点击「校验支付宝」/「校验微信支付」确认结构、HTTPS 和密钥格式；
4. 在沙箱或正式环境创建最小金额订单，确认异步通知、主动查单、过期关单和退款通知；
5. 确认 `APIZES_PAYMENT_BRIDGE_ENABLED=false`，不要让旧 HMAC 桥在生产绕过原生验签；
6. 确认 `APIZES_DEMO_PAYMENTS_ENABLED=false`，浏览器不能直接把订单标为已支付；
7. 开启 `payment.enabled` 和需要的产品开关；
8. 保持 `apizes:reconcile-payments`、`apizes:reconcile-payment-refunds` 每分钟运行。

安装器生成的 `.env` 默认关闭支付，但数据库基础配置会创建支付设置项；上线前必须在后台明确关闭未接入产品，或在完成真实商户验收后开启对应产品。配置结构校验通过不等于商户已签约或资金链路已验收。

---

## 12. 商品、供应商和 API 调用验收

### 12.1 配置供应渠道

在「供应渠道」中为每个上游维护：

- 名称、编码、基础 URL、HTTP 协议、超时时间和状态；
- Header、Query、Body 中的访问凭证位置；
- 签名参数、请求/响应字段映射、成功判定和上游请求号路径；
- 商品路由优先级、重试和熔断策略。

凭证保存后只回显键名或已配置状态。不要把上游密钥写到商品说明、请求日志或前端代码。生产先用上游官方测试数据完成在线调试，确认平台日志可以看到平台请求、上游请求号、HTTP 状态、业务码和完整原始响应（受 `APIZES_UPSTREAM_RESPONSE_MAX_BYTES` 限制）。

### 12.2 商品和套餐

推荐顺序：先建分类，再建商品，再建成本/零售价和套餐，最后发布供应商路由。每个商品应填写：

- 中文名称、简介、详细介绍、标签和分类；
- 统一接口路径、HTTP 方法、请求 Content-Type；
- 请求字段、必填项、示例值和响应字段；
- 计费模式：`balance_only`、`package_first` 或 `package_only`；
- 单次零售价、供应商成本、失败是否计费和可售状态；
- 不同次数套餐、有效期和退款规则。

身份核验等敏感商品建议只启用 `package_only`，并在文档中明确个人信息授权、用途、保存期限和删除流程。

### 12.3 客户调用方式

客户在「密钥管理」创建 API Key，并按商品详情页的统一路径调用。典型请求：

~~~bash
curl -X POST 'https://market.example.com/api/v1/logistics/query' \
  -H 'Authorization: Bearer <API_KEY>' \
  -H 'Content-Type: application/json' \
  -H 'Idempotency-Key: order-20260906-0001' \
  -d '{"tracking_number":"SF1234567890"}'
~~~

密钥只在创建时完整显示一次；应存放在客户服务端环境变量中，不要放浏览器、移动端源码或 Git。调用成功才扣减套餐/余额；未知结果由补偿任务处理。在线调试会真实消耗额度，应使用专用测试账号和小额套餐。

公开用户文档：

- 可视化页面：`https://你的域名/docs`；
- 机器读取：`https://你的域名/docs/openapi.yaml?download=1`；
- 控制台内的小白说明：登录后进入「对接说明」。

浏览器直接打开原始 YAML 默认会回到可视化文档，这是预期行为。

### 12.4 演示能力与生产差异

以下能力只用于本地闭环，上线前必须逐一确认：

- Mock 上游只用于本地联调；生产适配器必须实现签名、超时、错误映射、供应商请求号和结果查询。
- 旧 `POST /api/payment/callback/{channel}` HMAC 桥只用于迁移和测试，生产启用原生支付时必须保持 `APIZES_PAYMENT_BRIDGE_ENABLED=false`。
- 演示充值接口只在本地/测试启用；生产充值只能通过支付通知或主动查单入账，浏览器和后台都不能直接把订单置为已支付。
- 退款先冻结对应余额，渠道确认成功后才本地冲正；处理中的退款由 `apizes:reconcile-payment-refunds` 持续查询。真实资金退款必须在沙箱或正式商户环境完成小额验收。
- 实名认证目前是加密存储、脱敏展示加人工审核的内部流程，不是权威数据源核验；如需法定实名结果，必须接入有合法来源和授权边界的服务商，并落实最小化采集、访问审计、保存期限和删除流程。
- 在线调试会真实扣费并写入调用日志，生产应使用专用测试账号和小额套餐，并提示用户不要提交无关敏感信息。
- 应用的 SSRF 校验与实际 HTTP 连接不是同一次 DNS 解析，无法单独消除 DNS rebinding；必须同时用防火墙、容器网络策略或出站代理禁止 PHP-FPM、队列与定时任务访问内网和云元数据地址段。
- 上线前确认个人信息处理、三要素数据来源、支付、发票、分销层级与税务要求。

---

## 13. 上线前验收清单

建议按顺序逐项勾选并保存结果：

### 基础可用性

- [ ] DNS 解析、80/443、防火墙和 SSL 正常；
- [ ] `/`、`/login`、`/register` 可打开，SPA 刷新不 404；
- [ ] `/api/health` 返回成功且数据库/Redis/心跳均健康；
- [ ] `/docs` 返回中文可视化文档；
- [ ] `/docs/openapi.yaml?download=1` 可供机器下载；
- [ ] `/install` 已锁定并返回 404/拒绝访问；
- [ ] `.env`、`database.sql`、`backend`、`vendor` 和 `storage` 无法通过 HTTP 下载。

### 账户和权限

- [ ] 超级管理员能登录；
- [ ] 初始密码已修改，临时密码和终端历史已清理；
- [ ] 普通运营账号只能访问授权菜单；
- [ ] 登录、操作、余额调整和审计记录可查询；
- [ ] 注册邮箱验证码可收取；短信仅在真实模板验收后启用。

### API 业务链路

- [ ] 分类、商品、套餐和供应商路由已发布；
- [ ] API Key 创建、吊销和产品 scope 生效；
- [ ] 成功调用扣费/扣次，业务失败释放预占，未知结果可补偿；
- [ ] 调用日志包含 request ID、平台请求、上游请求和原始响应；
- [ ] 限流、幂等、超时、重试和熔断行为符合预期；
- [ ] 上游证书校验正常，出站网络不允许内网/元数据地址。

### 财务和支付

- [ ] 套餐购买、充值、订单状态和退款流水可核对；
- [ ] 支付宝/微信只开启已签约且已实现的产品；
- [ ] 沙箱/正式小额支付通知、查单、关单和退款均验收；
- [ ] 佣金释放、提现审核和账务审计可追溯；
- [ ] 不存在演示支付或人工直接伪造“已支付”路径。

### 运维和数据

- [ ] Supervisor 队列为 `RUNNING`；
- [ ] Scheduler 每分钟执行，日志无持续错误；
- [ ] 失败队列、Redis 内存、磁盘、MySQL 慢查询和 P95 延迟有告警；
- [ ] 已完成一次数据库、`.env`、storage 和发布目录恢复演练；
- [ ] 已设置日志、调用正文和归档保留周期。

---

## 14. 日常运维命令

以下命令在 `backend` 目录执行：

~~~bash
cd /www/wwwroot/market.example.com/apizes-bt/backend
PHP_BIN=/www/server/php/82/bin/php

# 配置门禁与路由/任务检查
$PHP_BIN artisan apizes:check-config --environment=production
$PHP_BIN artisan route:list
$PHP_BIN artisan schedule:list

# 运行状态与补偿（按需、确认影响后执行）
$PHP_BIN artisan apizes:runtime-heartbeat
$PHP_BIN artisan apizes:reconcile-pending --minutes=10 --limit=200
$PHP_BIN artisan apizes:reconcile-payments --limit=200
$PHP_BIN artisan apizes:reconcile-payment-refunds --limit=200
$PHP_BIN artisan apizes:aggregate-daily
$PHP_BIN artisan apizes:archive-payloads --limit=500

# 缓存与队列
$PHP_BIN artisan optimize:clear
$PHP_BIN artisan config:cache
$PHP_BIN artisan queue:restart
supervisorctl status apizes-queue
~~~

不要在高峰期手工重复执行退款、余额调整或归档命令；先查看任务是否已由 Scheduler 派发。钱包、套餐额度、佣金和审计流水不可删除或覆盖。

例行检查：

- 监控 `/api/health` 的数据库、Redis、Scheduler 和 Queue Worker 状态，以及队列积压、补偿任务积压、供应商成功率、P95 延迟与毛利异常；
- 每日核对钱包账本、套餐计数恒等式、支付订单、佣金与提现总额；
- 关注 `sessions` 表行数和最老的 `last_activity`：过期会话由 Laravel 按 `SESSION_LIFETIME` 随机清理，低流量站点可在维护任务中按同一阈值删除历史会话。

### 14.1 日志位置

~~~text
backend/storage/logs/laravel.log
backend/storage/logs/queue-worker.log
backend/storage/logs/scheduler.log
~~~

日志轮转应由 Laravel/系统 logrotate 管理。不要让 Nginx、PHP-FPM 或队列日志无限增长。

### 14.2 百万级调用日志

- `api_call_logs` 使用时间+主键索引和游标分页，管理查询默认七天窗口；
- `api_call_payloads` 与主表分离，正文按保留天数归档到对象存储；
- `payload_archive_batches` 保存数量、大小、SHA-256、ID 范围和磁盘，状态页不扫描所有正文文件；
- 日汇总优先读取统计表，不在仪表盘实时扫描百万级明细；
- 单表达到数千万级前先按月归档；启用 MySQL RANGE 分区前核对所有唯一键都包含分区键；
- 账务流水永不清理，只能迁移到只读历史库并保留校验副本；
- 历史调用退款、套餐退款和超时补偿会向队列派发原日期的统计重建任务，必须保持 Queue Worker 常驻并监控失败任务；
- 升级前已有的归档文件会按路径回填为历史批次，`storage_size_bytes` 显示为未测量；切换到对象存储后，历史详情仍按批次记录从原磁盘读取，迁移旧文件时保留原磁盘配置直至校验完成；
- 供应商凭证密文不属于审计内容，`database.sql` 会从旧审计快照中移除该字段，执行前按常规变更流程备份数据库。

---

## 15. 常见故障排查

### 15.1 访问 404 或刷新白屏

- 确认网站根目录是 `frontend/dist`，不是项目根目录或 `backend/public`；
- 确认 `location /` 有 `try_files $uri $uri/ /index.html`；
- 检查入口 HTML 引用的 JS/CSS 文件是否存在于当前 release；
- 若只有 `/api` 404，检查 API location 是否优先于 SPA location 并指向 `backend/public/index.php`。

### 15.2 502 Bad Gateway

- `php-fpm` 是否运行；
- `fastcgi_pass` 是否指向 PHP 8.2 实际 Socket；
- `SCRIPT_FILENAME` 是否为 `backend/public/index.php`；
- 查看 Nginx error log 和 PHP-FPM log；
- 确认 CLI、FPM、队列使用同一 PHP 扩展集合。

### 15.3 419 CSRF 或登录后立即退出

- `/sanctum/csrf-cookie` 是否也转发给 Laravel；
- 浏览器是否收到 `XSRF-TOKEN` 和 Session Cookie；
- HTTPS 下 `SESSION_SECURE_COOKIE=true`；
- 同域部署时 `SANCTUM_STATEFUL_DOMAINS` 写主机，不写 `https://`；
- 分域部署时 `FRONTEND_URL`、CORS Origin、Cookie Domain 和浏览器 Origin 必须一致；
- 修改 `.env` 后执行 `optimize:clear`、`config:cache` 并刷新浏览器 Cookie。

### 15.4 队列/健康检查 stale

- `supervisorctl status apizes-queue` 是否 RUNNING；
- Redis 是否返回 PONG、队列连接是否为 redis；
- Scheduler cron 是否每分钟执行；
- 手工运行 `apizes:runtime-heartbeat` 后查看队列日志；
- 检查 `failed_jobs`、磁盘空间和 PHP worker 超时。

### 15.5 “上游服务不可用”

- 供应商基础 URL、协议和证书链是否正确；
- 凭证到底应放 Query、Header 还是 Body；
- 请求方法、Content-Type、字段映射和成功判定是否与上游文档一致；
- 服务器出站防火墙/DNS 是否允许目标地址；
- 查看调用详情中的上游 HTTP 状态、原始响应、供应商请求号和平台 request ID；
- 不要只看前端的统一错误文案，先在后台查看完整上游原始响应。

### 15.6 支付订单不入账

- 支付总开关、渠道开关和具体产品开关是否同时启用；
- 商户证书、平台公钥/API v3 密钥和商户号是否对应同一环境；
- 通知地址是否公网 HTTPS、路径是否正确；
- 服务器时间是否准确；
- 队列、查单和退款补偿任务是否运行；
- 检查 `payment_attempts`、回调日志和渠道后台订单状态；
- 不要通过数据库手改订单为已支付。

### 15.7 邮件/短信不发送

- SMTP 端口、加密方式、发件地址和服务商白名单；
- 短信签名、模板编码、变量名和地域；
- 后台配置是否保存成功（敏感字段不回显是正常的）；
- 是否仍关闭了 `registration_verification_required` 或 `sms.enabled`；
- 查看 Laravel 日志和供应商返回码，先用干运行/沙箱，不要反复发送真实短信。

---

## 16. 最后提醒

- `database.sql` 是新库基线，不是升级脚本；
- 完整安装包和更新包都要有版本号和 SHA-256；
- `.env`、账务流水、调用正文和用户数据不能随意清理；
- 支付、短信、实名和上游数据服务上线前要完成资质、授权、隐私和税务评审；
- 生产门禁通过只代表技术配置满足要求，不代表第三方商户签约或业务合规已经完成；
- 每次更新都先备份、再迁移、后切换，并保留可验证的旧版本回滚路径。
