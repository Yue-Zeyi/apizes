# Apizes 宝塔一键安装包

这个目录随安装包一起发布，目标是把 PHPStudy/本地开发环境转换为可在宝塔生产服务器运行的标准部署。安装器不会启用演示用户、模拟供应商或模拟支付；支付、对象存储和真实供应商凭证请登录后台后填写。

## 1. 生成安装包

生产发布必须使用根目录的统一发行命令。它会在同一版本目录同时生成带版本号的完整安装包、现有站点更新包、校验文件和发布说明：

```bash
bash scripts/build-release.sh --version 20260906-160000
```

仅本地开发、确认 `frontend/dist` 已完成生产构建时，才使用单包脚本生成临时包（建议写入 `/tmp`）：

```bash
APIZES_SKIP_FRONTEND_BUILD=true APIZES_VERSION=20260906-160000 \
  bash scripts/build-bt-package.sh /tmp/apizes-bt-installer-20260906-160000.tar.gz
```

临时包不代表正式版本，不能替代 `version/<version>/` 中的不可变发行物。

完整安装和生产配置请阅读 [`docs/DEPLOYMENT.md`](../docs/DEPLOYMENT.md)；发布、升级、回滚、保留策略和工作区清理规则请阅读 [`docs/UPDATE.md`](../docs/UPDATE.md)。

脚本会优先使用仓库中的 `pnpm-lock.yaml` 执行可复现安装（没有 pnpm 时回退 npm），先执行前端生产构建，再将 `backend`、`frontend/dist`、`database.sql`、`openapi.yaml` 和安装器整理进压缩包。默认会内置 `backend/vendor`，因此网页安装不依赖 Composer；不会打包任何 `backend/.env*` 变体、用户上传目录、`node_modules`、已编译缓存和运行日志。若希望由服务器安装依赖，可设置 `APIZES_INCLUDE_VENDOR=false` 构建精简包。

## 2. 网页安装（推荐）

如果希望完全通过浏览器完成首次安装：

1. 在宝塔创建站点并绑定域名，临时将网站运行目录设置为解压后的安装包根目录（目录中应能看到 `backend`、`frontend`、`database.sql`、`install`）。
2. 在宝塔「数据库」中创建一个空的 MySQL 数据库和应用用户，并记下地址、端口、数据库名、用户名和密码。
3. 在宝塔 PHP 设置中安装 PHP 8.2、`pdo_mysql`、`mbstring`、`openssl`、`curl`、`fileinfo`、`redis` 和 Redis 服务。默认安装包已内置 Composer 依赖，不要求网页环境能找到 Composer 或 PHP CLI；CLI 仍建议为后续升级准备。
4. 浏览器访问 `https://你的域名/install`（若尚未申请证书，可以临时使用 `http://你的域名/install` 完成初始化，但安装后必须立即切换 HTTPS）。
5. 按页面提示填写站点地址、数据库、Redis 和超级管理员信息，点击「开始安装」。完整包内置 `backend/vendor` 时，网页向导可直接通过 PDO 初始化数据库、队列表和超级管理员，不会因为缺少 Composer/PHP CLI 阻塞首次安装；若检测到 CLI/Composer，则会使用 Laravel 命令完成迁移和缓存。
6. 安装完成后，在宝塔把网站运行目录切换为 `frontend/dist`，并按下方规则把 `/api`、`/sanctum/csrf-cookie`、`/docs` 转发到 `backend/public/index.php`。网页安装入口会通过锁定文件失效。

网页安装只接受空数据库，不会覆盖已有数据；如果检测到已有 `backend/.env` 或数据库表，会停止并提示使用 CLI 升级流程。通过 HTTP 临时安装时，向导会暂时关闭 Secure Cookie；申请 HTTPS 后必须将 `backend/.env` 的 `SESSION_SECURE_COOKIE` 改为 `true` 并执行 `php artisan optimize`。支付、对象存储和供应商凭证仍需登录后台「系统配置」填写。

## 3. 宝塔服务器准备

建议在宝塔软件商店安装并确认以下组件：

- Nginx
- MySQL 8.0
- PHP 8.2（CLI 与 PHP-FPM 使用同一版本）
- Redis
- Supervisor 管理器
- Composer

PHP 扩展至少需要 `pdo_mysql`、`mbstring`、`openssl`、`curl`、`fileinfo` 和 `redis`。安装器会在执行早期检查版本和扩展，检查不通过会停止，不会写入站点或数据库。

## 4. CLI 安装

将压缩包上传到服务器后执行：

```bash
mkdir -p /tmp/apizes-install
tar -xzf apizes-bt-installer.tar.gz -C /tmp/apizes-install
cd /tmp/apizes-install/apizes-bt
sudo bash install.sh \
  --domain api.example.com \
  --admin-email admin@example.com
```

交互模式会隐藏输入超级管理员密码和 MySQL 管理员密码。密码要求至少 14 位，同时包含大小写字母、数字和特殊字符。

无人值守安装示例（适合面板脚本或 CI）：

```bash
sudo bash install.sh \
  --non-interactive \
  --domain api.example.com \
  --admin-email admin@example.com \
  --admin-password 'Replace-With-A-Strong-Password!26' \
  --mysql-root-password 'your-mysql-root-password'
```

如需使用宝塔 MySQL 的 Unix Socket，可增加 `--mysql-socket /tmp/mysql.sock`；如 PHP-FPM Socket 不是自动探测到的路径，可增加 `--php-socket unix:/tmp/php-cgi-82.sock` 或 `--php-socket 127.0.0.1:9000`。

## 5. 安装器会完成什么

1. CLI 模式检测 root、PHP 8.2+、Composer、MySQL、Redis、OpenSSL 和 PHP 扩展；网页模式至少检测 PHP-FPM 扩展，完整包内置依赖时可不依赖 CLI/Composer 完成首次初始化。
2. 创建 utf8mb4 数据库和最小权限应用数据库用户。
3. 复制应用文件到 `/www/wwwroot/域名`（可用 `--install-dir` 覆盖）；如果发现已有 `.env` 或数据库表会在复制/导入前停止，不会覆盖现有站点。
4. 生成生产 `.env`、Laravel `APP_KEY` 和支付回调签名密钥。
5. 导入 `database.sql`，并自动补齐 `jobs`、`failed_jobs`、`job_batches` 队列表迁移。
6. 执行 Laravel 迁移、基础配置初始化、缓存和超级管理员创建。
7. 尝试写入宝塔 Nginx 配置、Supervisor 队列进程和 `/etc/cron.d/apizes-scheduler`。
8. 执行 `apizes:check-config --environment=production` 并打印结果。

数据库脚本不包含 `DROP` 操作，但完整安装器仍会在导入前拒绝已有表或已有 `.env`，避免重新生成 `APP_KEY` 使供应商/支付密文失效。已有站点必须使用版本化更新包；不要用 `install.sh --skip-admin` 代替升级。
`--skip-admin` 只适用于全新空库、由外部流程稍后创建管理员的特殊灾备场景。

## 6. SSL 与首次配置

安装器只写入 HTTP 站点配置，不会替你申请证书。安装完成后：

1. 在宝塔「网站 → SSL」为域名申请证书并开启强制 HTTPS。
2. 确认 `https://api.example.com/login` 可以打开。
3. 使用安装时创建的超级管理员登录，并立即修改初始密码。
4. 在「系统配置」分别填写站点信息、对象存储、支付宝电脑网站/当面付、微信支付、短信服务商和供应商凭证；保存敏感配置后不会明文回显。短信设置支持阿里云短信、腾讯云短信和自定义 HTTPS 网关，默认验证为干运行，不会发送真实短信。
5. 在「接口市场」检查商品、套餐、供应商路由，然后使用在线调试验证完整上游原始响应。
6. 检查队列：

   ```bash
   supervisorctl status apizes-queue
   tail -f /www/wwwroot/api.example.com/backend/storage/logs/queue-worker.log
   ```

7. 检查定时任务：

   ```bash
   tail -f /www/wwwroot/api.example.com/backend/storage/logs/scheduler.log
   ```

支付在安装阶段默认关闭（`APIZES_PAYMENTS_ENABLED=false`），这是为了避免未配置商户证书时误收款。完成支付宝/微信配置并确认回调地址使用 HTTPS 后，再从系统配置中启用对应渠道。

## 7. 手动配置回退

如果服务器没有宝塔 Nginx、Supervisor 或 cron 目录，安装器会给出警告但不会阻止应用安装。可使用以下文件作为模板：

- Nginx：`/www/server/panel/vhost/nginx/域名.conf`，根目录为 `frontend/dist`，`/api`、`/sanctum/csrf-cookie` 和 `/docs` 通过 PHP-FPM 转发到 `backend/public/index.php`。
- Supervisor：`/etc/supervisor/conf.d/apizes-worker.conf`。
- Scheduler：每分钟执行 `cd backend && php artisan schedule:run`。

完整的反向代理和安全说明也可参考 `docs/DEPLOYMENT.md`。

## 8. 常见问题

- **提示 PHP 7.x**：宝塔「PHP 命令行版本」仍指向旧版本。将 `/usr/bin/php` 或 PATH 切换到 PHP 8.2 后重新执行。
- **网页提示未找到 PHP CLI / Composer**：如果使用的是默认完整包且页面显示“使用内置依赖网页安装路径”，这只是提醒后续升级仍需 CLI/Composer，可继续首次安装；如果使用精简包（不含 `vendor`），则必须在宝塔安装 Composer 并确认 PHP 8.2 CLI 可执行。安装器会自动扫描 `/www/server/php/*/bin/php`、`/usr/bin/php`、`/usr/local/bin/php` 以及宝塔常见 Composer 路径。
- **MySQL 认证失败**：确认 root 密码、端口；宝塔常见端口不是 3306 时使用 `--db-port`，Socket 登录使用 `--mysql-socket`。
- **队列表不存在**：重新执行安装器会检查并生成迁移；也可以在 `backend` 目录手动运行 `php artisan migrate --force`。
- **生产配置检查失败**：通常是尚未申请 HTTPS，或启用支付后未配置至少一个真实渠道。按输出提示修复后再次执行检查命令。
- **上游请求失败**：先在后台供应渠道中验证基础 URL、协议、凭证位置（query/header/body），再到接口详情页在线调试；调用日志会保留平台请求与完整上游原始响应（受 `APIZES_UPSTREAM_RESPONSE_MAX_BYTES` 控制）。
