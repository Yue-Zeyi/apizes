# Apizes API 聚合交易平台

Apizes 是一个可本地运行的 API 聚合与分销平台。下游开发者使用统一 API Key 调用物流、数据验证和 AI 商品；平台在上游路由、钱包/套餐计费、调用日志、佣金与提现之间保持可审计账务。完整的功能、数据模型和业务规则见 [docs/FUNCTIONAL_OVERVIEW.md](docs/FUNCTIONAL_OVERVIEW.md)。

## 技术栈

- 后端：PHP 8.2、Laravel 12、Sanctum、MySQL 8.0、Redis 7.2
- 前端：Vue 3、TypeScript、Arco Design Vue、Pinia、Vue Router、Vite
- 金额：`DECIMAL(20,6)` 与 BCMath，不使用浮点计算
- 数据库：原始结构与初始化数据位于 `database.sql`，所有字段均带中文注释

## 本地启动

首次运行：

```bash
./scripts/init-database.sh
cd backend && /Applications/EServer/childApp/php/php-8.2/bin/php artisan db:seed
cd .. && ./scripts/dev.sh
```

已有数据库时直接执行：

```bash
./scripts/dev.sh
```

访问地址：

- 前端控制台：http://127.0.0.1:5173
- 后端 API：http://127.0.0.1:8000/api
- 健康检查：http://127.0.0.1:8000/api/health
- API 文档：http://127.0.0.1:8000/docs

文档对外分享时请使用站点根域名下的 `/docs`，这是面向用户的中文可视化接口文档；登录控制台后还可以从“对接说明”查看当前商品的调用示例和套餐信息。`/docs/openapi.yaml` 仅供 Swagger、代码生成器等机器读取，浏览器直接打开会自动回到 `/docs`；确需下载原始契约时使用 `/docs/openapi.yaml?download=1`。

## 常用命令

```bash
# 重建开发/测试数据库并重新导入结构（仅限本地）
./scripts/reset-database.sh

# 后端测试
cd backend
/Applications/EServer/childApp/php/php-8.2/bin/php artisan test

# 手工刷新 Scheduler/Queue Worker 运行心跳
/Applications/EServer/childApp/php/php-8.2/bin/php artisan apizes:runtime-heartbeat

# 前端测试、类型检查、Lint 与构建
cd ../frontend
pnpm test
pnpm type:check
pnpm exec eslint 'src/platform/**/*.{ts,vue}'
pnpm build
```

验收时重新执行以上全部命令，并以命令输出的测试数和断言数为准。

## 本地测试数据（严格禁止用于生产）

只有在 `APP_ENV=local` 或测试环境、并显式开启 `APIZES_DEMO_SEED_ENABLED=true` 时，Seeder 才会创建演示用户和测试商品。出于安全原因，生产文档不记录固定密码或完整 API Key；请在本地运行 Seeder 后通过控制台的「密钥管理」创建测试密钥，或将测试密钥放入当前 shell 的 `APIZES_DEMO_API_KEY` 环境变量。生产必须保持 `APIZES_DEMO_SEED_ENABLED=false`，并通过以下命令创建独立的超级管理员：

```bash
php artisan apizes:create-super-admin <username> <email>
```

幂等调用示例（仅本地；密钥从环境变量读取，不要把真实密钥写入脚本或文档）：

```bash
curl -X POST http://127.0.0.1:8000/api/v1/logistics/query \
  -H "Authorization: Bearer ${APIZES_DEMO_API_KEY:?请先设置本地测试密钥}" \
  -H 'Idempotency-Key: demo-logistics-001' \
  -H 'Content-Type: application/json' \
  -d '{"tracking_number":"SF1234567890"}'
```

超级管理员使用独立的 `super_admin` 系统角色，拥有全部后台权限和高权限角色授予权限。登录页不会把固定密码编入前端产物；生产初始密码必须使用安装器或命令行交互输入的随机强密码，并在首次登录后立即修改。

## 计费规则

- `balance_only`：仅余额扣费。
- `package_first`：优先使用最早过期套餐，无可用套餐时扣余额。
- `package_only`：仅使用套餐次数，余额永不兜底。
- 成功调用才确认扣费与佣金；明确业务失败释放预占；结果未知保留预占并等待补偿任务。
- 套餐支持钱包购买和支付宝/微信二维码支付。原生支付通知与主动查单统一结算且幂等，未使用套餐可由财务整单退款。

## 功能速览

- **用户端**：接口市场（`/market`，`/products`、`/packages` 会跳转到该入口）、商品详情与在线调试、密钥管理、套餐与充值、调用记录、推广中心、账户中心。
- **管理端**：商品 / 套餐 / 分类维护、供应渠道可视化配置与路由编辑器、用户与实名审核、调用监控、财务结算与退款、权限管理、详情归档、系统配置中心。
- **权限**：RBAC 由 `resource + operation` 生成稳定编码，可创建自定义权限和角色。后台授权只认启用权限，不依赖固定角色名；角色维护者只能转授自己拥有的权限。超级管理员可编辑系统角色和权限，但编码不可变更，系统对象禁止删除。
- **会话**：控制台浏览器使用 Sanctum SPA HttpOnly 数据库会话和 CSRF Cookie，不在响应、`localStorage` 或 `sessionStorage` 中保存登录 Token；兼容 Bearer Token 仅保留认证能力，不能用于访问管理后台。
- **密码**：注册、密码重置和账户改密统一要求 12–128 位强密码，必须同时包含大小写字母、数字和符号。登录按账号+IP 和独立 IP 两个维度限流，注册、找回与重置也分别限流，并返回中文错误及 `Retry-After`。
- **账户中心**：个人资料、密码修改、实名认证、登录会话、登录与操作记录。实名认证是平台内部资料提交与人工审核流程，未接入权威数据源。
- **上游配置**：供应商的普通 Header 与密钥分开保存，密钥只回显键名。路由编辑器支持请求/响应字段映射、成功与计费判定；“验证并预览”只生成脱敏后的请求，不调用上游接口。
- **在线调试**：支持参数表单/JSON、密钥 scope 过滤、响应与错误展示、最近 20 条历史和 cURL/JavaScript/PHP 示例。调试走真实统一网关并真实计费，`package_only` 没有次数时不会使用余额。

系统配置中心的短信设置支持阿里云短信、腾讯云短信和自定义 HTTPS 网关；「验证短信配置」默认只做干运行校验，不发送真实短信。推荐配置顺序：先建分类，再建商品和套餐，然后创建供应商与加密凭证，最后从商品编辑页进入上游路由完成映射和预览。

## 文档导航

| 文档 | 内容 |
|---|---|
| [docs/FUNCTIONAL_OVERVIEW.md](docs/FUNCTIONAL_OVERVIEW.md) | 完整功能文档：定位、架构、角色权限、各功能域、页面与接口清单、数据模型、业务规则、安全与配置 |
| [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) | 部署手册：环境准备、三种安装方式、Nginx、生产 `.env`、队列与 Scheduler、第三方配置、上线验收、运维、排障 |
| [docs/UPDATE.md](docs/UPDATE.md) | 发布与升级手册：打包、发布、备份、升级、回滚、保留策略、开发机工作区清理 |
| [docs/prd.md](docs/prd.md) / [docs/tdd.md](docs/tdd.md) | 产品需求 / 技术设计（v0.3） |
| [installer/README.md](installer/README.md) | CLI 安装器参数与故障处理 |
| [openapi.yaml](openapi.yaml) | 接口契约（OpenAPI 3.0.3），运行时经 `/docs` 查看 |

`version/` 目录保存已构建的发行物，目录规则见其中的 `README.md`。

## 生产部署与发布

```bash
bash scripts/build-release.sh --version 20260906-160000
```

一次生成完整安装包、更新包、`SHA256SUMS` 和发布说明，写入 `version/<version>/`。新站点使用完整安装包：上传后解压执行 `sudo bash install.sh --domain api.example.com --admin-email admin@example.com`，也支持 `/install` 网页安装。已运行站点只使用更新包，先 dry-run，再按 [docs/UPDATE.md](docs/UPDATE.md) 备份、迁移、原子切换和验收。不要重新导入 `database.sql`，也不要覆盖生产 `.env`、`storage`、账务数据或用户上传文件。

生产环境必须使用 Redis 缓存和队列，常驻 Queue Worker 与 Scheduler，并通过 `php artisan apizes:check-config --environment=production` 配置门禁（强制密码下限不低于 12 位）。`/api/health` 同时检查数据库、Redis、任务调度和队列进程。本地充值和 Mock 上游仅在本地/测试配置开启；真实支付、供应商签名、对象存储和生产合规流程按 [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) 完成。
