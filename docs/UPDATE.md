# Apizes 发布与升级手册

本文规定 Apizes 的版本、打包、发布、升级、回滚和保留策略，以及开发机工作区清理规则。适用于宝塔 Linux、Nginx、PHP 8.2、MySQL 8 和 Redis 7。更新命令默认尽量保持 dry-run；只有明确添加 `--apply`/`--execute` 才会写入目标目录。

## 1. 版本与发行物规则

版本号使用可排序且不含路径分隔符的字符串，默认是 UTC 时间戳，例如 `20260906-160000`。每次可交付发布必须同时生成两份包：

| 文件 | 用途 | 重要限制 |
| --- | --- | --- |
| `apizes-bt-installer-<version>.tar.gz` | 新站点、灾备或空库重装 | 只对空数据库使用；包含 `database.sql` 和生产依赖 |
| `apizes-update-<version>.tar.gz` | 已运行站点升级 | 不含 `database.sql`、`.env`、`vendor`、运行数据；只执行增量迁移 |

每个 `version/<version>/` 发行目录还必须有 `SHA256SUMS` 和 `RELEASE_NOTES.md`。项目不再生成根目录下载别名，避免把“最新包”误当成正在运行的版本。旧版本目录不可覆盖或删除，至少保留最近 8 个已验证版本和对应数据库/配置备份。

## 2. 一键生成发行物

在项目根目录执行：

```bash
cd /Applications/EServer/www/apizes.cc
bash scripts/build-release.sh --version 20260906-160000
```

输出目录为 `version/20260906-160000/`，包含完整包、更新包、校验文件和发布说明。脚本会：

1. 构建一次前端生产资源；
2. 生成带版本号的完整安装包；
3. 复用同一次前端构建生成更新包；
4. 校验更新包清单、路径和敏感文件；
5. 检查完整包的入口、依赖和安装器；
6. 写入版本目录校验文件和发布说明，不覆盖其他版本。

只检查不写文件：

```bash
bash scripts/build-release.sh --version 20260906-160000 --dry-run
```

单独生成更新包时：

```bash
bash scripts/build-update-package.sh --version 20260906-160000
bash scripts/verify-update-package.sh version/20260906-160000/apizes-update-20260906-160000.tar.gz
```

如果已手动完成并验证 `frontend/dist`，可使用 `--skip-frontend-build`。

单独生成完整安装包时：

```bash
bash scripts/build-bt-package.sh ./version/<version>/apizes-bt-installer-<version>.tar.gz
```

完整包默认内置 `backend/vendor`，网页安装不依赖服务器 Composer；如需在服务器上安装依赖，设置 `APIZES_INCLUDE_VENDOR=false` 生成精简包（精简包需要 PHP CLI 和 Composer）。打包后立即记录 SHA-256 并写入发布记录。

每次发布的顺序：

1. 更新版本号、变更说明和兼容性说明；
2. 生成完整安装包和更新包（`build-release.sh` 一次完成）；
3. 校验两个包并保存 SHA-256；
4. 在测试环境部署更新包，执行后端/前端测试和核心流程验收；
5. 上线前备份数据库、`.env`、`storage` 和当前发布目录（第 3 节）；
6. 应用更新（第 5、6 节）并验收（第 7 节）；
7. 保留旧 release 和备份，至少观察一个完整业务周期后再按第 9 节清理。

以下内容不得进入发行包、对象存储公开桶或代码仓库：

- `backend/.env` 及任何含真实密钥的环境文件（`.env.example` 仅作无密钥模板，可保留）；
- 支付宝应用私钥、微信商户私钥、平台证书和 API v3 密钥；
- 短信 AccessKey/SecretKey、邮件密码、供应商访问凭证；
- `backend/storage/logs`、用户上传文件、调用原文和归档文件；
- `runtime/mysql-data`、本机临时数据库、`.DS_Store`、`node_modules`、测试缓存；
- 任何包含 Token 的 shell 历史。

## 3. 更新前检查与备份

维护窗口开始前，确认：

- 版本包 SHA-256 与发布方一致；
- `/api/health`、登录、调用、订单和队列当前正常；
- 已备份 MySQL（含 binlog/恢复点）、`backend/.env`、`backend/storage`、对象存储清单、当前前端 release 和 Supervisor/Nginx 配置（更新包不带 `vendor` 时还要备份 `backend/vendor`）；
- 磁盘剩余空间至少为更新包解压后体积的 2 倍；
- 没有正在执行的大额支付、退款或账务批处理；
- 已阅读 `RELEASE_NOTES.md`，确认迁移兼容性和回滚方式；
- 备份文件已确认可读、大小合理，并已复制到异机。

示例（路径按实际站点替换，命令不会打印密码）：

```bash
APP_DIR=/www/wwwroot/你的域名/apizes-bt
PHP_BIN=/www/server/php/82/bin/php
cd "$APP_DIR"
mkdir -p backups/manual-$(date -u +%Y%m%d%H%M%S)
cp -p backend/.env backups/manual-*/.env
tar -czf backups/manual-*/storage.tar.gz backend/storage
mysqldump --single-transaction --routines --triggers -h 127.0.0.1 -u apizes_app -p apizes > backups/manual-*/database.sql
```

不要用 `reset-database.sh`、`database.sql` 或 `DROP DATABASE` 作为生产更新步骤。

## 4. 在服务器上校验和发布

把更新包上传到服务器的临时目录后先校验：

```bash
bash /tmp/apizes/verify-update-package.sh /tmp/apizes-update-20260906-160000.tar.gz
```

若使用发布脚本复制到服务器的版本仓库，默认是 dry-run：

```bash
bash scripts/publish-update-package.sh /tmp/apizes-update-20260906-160000.tar.gz \
  --destination /www/wwwroot/你的域名/apizes-bt/releases
```

确认目标是新版本目录且同名文件不存在后，才追加 `--execute`。该脚本不覆盖旧包、不删除旧版本。

## 5. 应用更新（推荐脚本流程）

先在实际应用目录执行 dry-run：

```bash
sudo bash scripts/apply-update-package.sh \
  /tmp/apizes-update-20260906-160000.tar.gz \
  --app-dir /www/wwwroot/你的域名/apizes-bt \
  --php /www/server/php/82/bin/php
```

确认计划、备份位置、迁移和维护窗口无误后执行：

```bash
sudo bash scripts/apply-update-package.sh \
  /tmp/apizes-update-20260906-160000.tar.gz \
  --app-dir /www/wwwroot/你的域名/apizes-bt \
  --php /www/server/php/82/bin/php \
  --apply
```

脚本的安全约束：

1. 校验 `UPDATE_MANIFEST`、路径和每个文件的 SHA-256；
2. 要求目标存在且保留 `backend/.env`；
3. 先建立带版本号的后端/前端 release 和更新前备份；
4. 只执行 `php artisan migrate --force`，绝不导入 `database.sql`；
5. 重建配置、路由和视图缓存；
6. 前端写入 `frontend/releases/<version>` 后再原子切换 `frontend/dist`；若旧 `dist` 是相对软链接，会先解析并复制真实目录，确保备份可回滚；
7. 要求目标 PHP CLI 为 8.2+，尝试重启 Supervisor 队列并记录运行心跳；
8. 不删除旧 release、账务数据、调用日志、用户上传或对象存储对象。

更新脚本不会改动 `backend/.env`。升级后，旧 `.env` 中已不在 `backend/.env.example` 出现的键可以手动删除，保留也不影响运行；例如 2026-12-17 移除动态验证码后不再读取的 `APIZES_ADMIN_MFA_REQUIRED`、`APIZES_MFA_CHALLENGE_MINUTES`、`APIZES_AUTH_MFA_MAX_ATTEMPTS`、`APIZES_AUTH_MFA_RATE_DECAY`。

如站点使用共享 vendor、特殊 PHP 扩展或自定义部署编排，可把更新包解压到临时目录后按同一顺序手工执行；不要直接 `rsync --delete` 覆盖整个站点。

## 6. 手工更新顺序（脚本不可用时）

在维护窗口内按以下顺序执行：

1. 公告并暂停后台高风险操作；
2. 校验更新包 SHA-256 和发布清单；
3. 暂停 Scheduler 触发，等待正在处理的任务完成；必要时停止队列并记录未完成任务数量，不要直接 `queue:clear`；
4. 将更新包解压到临时目录，检查清单和文件权限；
5. 进入维护模式，把后端代码同步到新的 release/代码目录，保留现有 `.env`、`storage` 和用户文件；
6. 如发布说明包含迁移，执行 `composer install --no-dev --optimize-autoloader`（或使用更新包内 vendor），再执行 `php artisan migrate --force`；
7. **不要**在已有业务库重新导入 `database.sql`，不要运行会覆盖生产数据的演示 Seeder；
8. 清理并重建 Laravel 配置/路由/视图缓存；
9. 前端静态文件放入新的 `frontend/releases/<version>`，原子切换 `frontend/dist` 软链接；
10. `php artisan queue:restart`，启动队列和 Scheduler，退出维护模式；
11. 运行配置门禁、健康检查和核心流程验收（第 7 节）；
12. 保留旧 release 和备份，观察稳定后再按第 9 节清理。

后端命令：

```bash
cd /www/wwwroot/你的域名/apizes-bt/backend
$PHP_BIN artisan down --retry=60
# 将更新包中的 backend 代码复制到新的不可变 release；保留现有 .env、storage、vendor
$PHP_BIN artisan migrate --force --no-interaction
$PHP_BIN artisan optimize:clear
$PHP_BIN artisan config:cache
$PHP_BIN artisan route:cache
$PHP_BIN artisan view:cache
$PHP_BIN artisan up
supervisorctl restart apizes-queue
$PHP_BIN artisan apizes:runtime-heartbeat
```

前端必须先上传到 `frontend/releases/<version>`，检查 `index.html` 的每个 hashed asset 都存在，再执行：

```bash
ln -sfn releases/<version> frontend/dist
```

Nginx 根目录保持 `frontend/dist`，不要把网站根目录切到更新包临时目录。不要在用户请求期间原地覆盖当前 `dist`，避免出现 HTML 和 JS chunk 版本不匹配。

## 7. 更新后验收

依次检查：

```bash
curl -fsS https://你的域名/api/health
curl -fsS -I https://你的域名/login
curl -fsS -I https://你的域名/docs
cd /www/wwwroot/你的域名/apizes-bt/backend
$PHP_BIN artisan apizes:check-config --environment=production
supervisorctl status apizes-queue
```

浏览器完成登录、商品市场、在线调试（使用测试商品）、密钥管理、套餐购买/订单查询和调用日志核对。支付、退款、短信、邮件和真实供应商只在已授权的沙箱/小额环境验收，禁止为了测试直接伪造“已支付”。

浏览器强制刷新后检查登录、商品市场、密钥管理、对接说明、在线调试和财务订单。若只更新前端，仍要检查入口 `index.html` 引用的每个 chunk 都返回 200。

## 8. 回滚

发现 5xx、登录失败、迁移错误或账务异常时：

1. 停止发布并保留现场日志；
2. 将 `frontend/dist` 原子切回上一个已验证目录；
3. 将后端目录切回更新前备份，恢复原 `.env`；
4. 重启 PHP-FPM、队列和 Scheduler，执行健康检查；
5. 仅当迁移明确提供安全 `down` 且没有新业务写入时才回退结构；账务表禁止直接删除；
6. 若结构已改变，使用更新前数据库备份恢复到隔离库核对后再决定生产恢复；
7. 保留失败 release、备份、日志和发布记录，形成事故记录。

回滚不等于删除数据，也不等于重新运行完整安装器。`installer/install.sh` 和 `/install` 只用于全新安装或明确的灾备重装。

## 9. 保留与清理规则

- 永久保留：数据库备份、账务/审计流水、支付通知、调用原始响应归档的索引和合规所需记录；
- 至少保留最近 8 个代码 release 和最近 8 个完整/更新包；
- 日志按项目保留策略轮转，不能用无范围 `rm -rf` 清空 `storage`；
- 只有在备份可恢复、观察期结束且没有回滚需求时，才清理过期 release/包；
- 清理前再次执行 `verify-update-package.sh` 和备份完整性检查。

## 10. 开发机工作区清理

本节只适用于开发机上的项目目录，与生产站点的保留策略（第 9 节）无关。

在项目根目录先预览，确认输出只包含预期的临时文件后再执行：

```bash
bash scripts/cleanup-workspace.sh
bash scripts/cleanup-workspace.sh --apply
```

脚本默认是 dry-run。`--apply` 只删除明确的临时文件：Finder 垃圾（含依赖树内同名文件）、依赖树内的 `npm-debug.log*`/`yarn-debug.log*`、超过 24 小时的 Composer 中断下载临时归档 `backend/vendor/composer/tmp-*.zip~`、PHPUnit 结果缓存、前端工具缓存、测试生成目录内容和根目录旧 `integration-guide-release*.tar.gz`，并会重新创建 `backend/storage/framework/testing` 及其 `.gitignore`。

以下内容包含运行数据、密钥或可回滚资产，脚本不会触碰，也不要手工删除：

- `runtime/`：本地 MySQL、Redis 的数据、Socket、PID 和日志；服务运行期间尤其不能删除；
- `backend/.env` 及所有含真实凭证的 `.env*` 变体；无密钥的 `.env.example` 可以保留，生产 `.env` 权限应保持 `600`；
- `backend/storage/logs/`：应用与审计日志，需要轮转时先归档再清理；
- `backend/vendor/`、`frontend/node_modules/`：依赖本体可由锁文件重装，但重装前先停止服务并备份；
- `frontend/dist/`：当前前端生产构建产物；
- `version/`：带版本号的完整安装包、更新包、校验和及发布说明；
- 数据库、用户上传文件、对象存储归档、账务/审计流水和证书文件。

清理后检查：

```bash
bash -n scripts/cleanup-workspace.sh scripts/build-release.sh
test -f backend/.env && test -d backend/vendor && test -d frontend/dist && test -d runtime
```

清理脚本不会删除运行时 Socket、PID、数据库、Redis 或应用日志，本地服务运行中执行也不需要重启。

## 11. 发布记录模板

每次发布保存一份不含密钥的记录：

```text
项目：Apizes
版本：
完整安装包 SHA-256：
更新包 SHA-256：
发布时间：
数据库迁移：无 / 有（迁移名）
配置变更：
备份位置：
发布目录：
回滚目录：
健康检查：
支付验收结果：未验收 / 沙箱 / 正式
短信验收结果：未发送 / 测试号码已验收
供应商验收：未验收 / 沙箱 / 正式
对象存储探针结果：
负责人和复核人：
```

不要在记录、工单或聊天中填写 APP_KEY、数据库密码、支付私钥、短信密钥、供应商 Token、完整 API Key 或身份证信息。
