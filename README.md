<div align="center">
  <img src="frontend/src/assets/logo.png" width="120" height="120" alt="Apizes Logo" />
  <h1>Apizes · API 聚合交易平台</h1>
  <p><strong>面向线上运营的 API 聚合、套餐计费与分销平台</strong></p>
  <p>把物流查询、数据验证、AI 能力等上游接口收拢成一个 API Key 对外销售：网关路由、预占计费、支付充值、推广分佣、调用归档，一套系统完成全流程闭环。</p>
  <p>
    <img src="https://img.shields.io/badge/PHP-%E2%89%A5%208.2-777BB4?logo=php&logoColor=white" alt="PHP >= 8.2" />
    <img src="https://img.shields.io/badge/Laravel-12.x-FF2D20?logo=laravel&logoColor=white" alt="Laravel 12" />
    <img src="https://img.shields.io/badge/MySQL-8.0-4479A1?logo=mysql&logoColor=white" alt="MySQL 8.0" />
    <img src="https://img.shields.io/badge/Redis-7.x-DC382D?logo=redis&logoColor=white" alt="Redis 7" />
    <img src="https://img.shields.io/badge/Vue-3.x-42B883?logo=vue.js&logoColor=white" alt="Vue 3" />
    <img src="https://img.shields.io/badge/Arco%20Design-2.x-165DFF" alt="Arco Design Vue 2" />
    <img src="https://img.shields.io/badge/TypeScript-4.x-3178C6?logo=typescript&logoColor=white" alt="TypeScript 4" />
    <img src="https://img.shields.io/badge/Vite-3.x-646CFF?logo=vite&logoColor=white" alt="Vite 3" />
    <img src="https://img.shields.io/badge/License-MIT-yellow.svg" alt="License: MIT" />
    <img src="https://img.shields.io/badge/Version-v1.0.0-blue" alt="Version v1.0.0" />
  </p>
  <p>
    <a href="docs/FUNCTIONAL_OVERVIEW.md">功能文档</a> ·
    <a href="docs/DEPLOYMENT.md">部署手册</a> ·
    <a href="docs/UPDATE.md">发布与升级</a> ·
    <a href="openapi.yaml">接口契约</a> ·
    <a href="LICENSE">开源许可</a> ·
    <a href="THIRD_PARTY_NOTICES.md">第三方声明</a>
  </p>
</div>

## 项目简介

**Apizes** 是一套面向线上运营的 API 聚合与分销计费平台。平台把来自不同上游供应商的接口（物流查询、身份核验、数据验证、AI 能力等）包装成统一的「接口商品」对外销售：下游开发者用一个 API Key 就能调用；平台负责上游路由、钱包与套餐计费、调用日志、成本毛利核算、推广分佣与提现结算，并保证整条链路的账务可审计、可补偿。

| 端 | 入口 | 主要使用者 |
|---|---|---|
| 用户控制台 | `/login`、`/dashboard`、`/market` 等 | 开发者、推广者、渠道商 |
| 管理后台 | `/admin/*` | 运营、财务、管理员 |
| 统一 API 网关 | `{方法} /api/v1/{商品路径}` | 下游业务系统（API Key 调用） |
| 在线接口文档 | `/docs` | 所有接入方（中文可视化 Swagger UI） |

核心特点：

- **一个密钥调用全部接口**：API Key 可按商品限定范围；所有接口共用同一套请求方式、响应信封与错误码。
- **先预占、成功才扣费**：调用前预占余额或套餐次数，成功才结算并确认分佣；明确失败自动释放，结果未知保留待补偿，不多扣也不漏扣。
- **上游不写代码接入**：供应商、加密凭证、字段映射、成功与计费判定全部在后台可视化配置，自带熔断、重试与故障转移。
- **计费与资金闭环**：钱包、套餐、充值、支付宝 / 微信原生支付、退款与每分钟对账在同一套账务里完成。
- **分销与提现**：一级推广分佣，佣金先冻结后释放，提现经财务审核并登记打款流水。
- **可运营、可审计**：动态权限、操作审计、调用归档、日汇总报表、健康检查与生产配置门禁内置。

## 界面预览

### 用户控制台

<p align="center">
  <img src="docs/screenshots/console-login.jpg" width="49%" alt="登录页" />
  <img src="docs/screenshots/console-dashboard.jpg" width="49%" alt="工作台" />
</p>
<p align="center">
  <img src="docs/screenshots/console-market.jpg" width="49%" alt="接口市场" />
  <img src="docs/screenshots/console-product.jpg" width="49%" alt="商品详情" />
</p>
<p align="center"><sub>登录 · 工作台 · 接口市场 · 商品详情</sub></p>

<details>
<summary>展开查看更多用户控制台截图</summary>
<br />
<p align="center">
  <img src="docs/screenshots/console-debug.jpg" width="49%" alt="在线调试" />
  <img src="docs/screenshots/console-developer-docs.jpg" width="49%" alt="对接说明" />
</p>
<p align="center"><sub>在线调试 · 对接说明</sub></p>
</details>

### 管理后台

<p align="center">
  <img src="docs/screenshots/admin-overview.jpg" width="49%" alt="运营概览" />
  <img src="docs/screenshots/admin-product-editor.jpg" width="49%" alt="商品编辑工作台" />
</p>
<p align="center">
  <img src="docs/screenshots/admin-route-editor.jpg" width="49%" alt="可视化路由编辑器" />
  <img src="docs/screenshots/admin-settings.jpg" width="49%" alt="系统配置中心" />
</p>
<p align="center"><sub>运营概览 · 商品编辑工作台 · 可视化路由编辑器 · 系统配置中心</sub></p>

<details>
<summary>展开查看更多管理后台截图</summary>
<br />
<p align="center">
  <img src="docs/screenshots/admin-settings-payment.jpg" width="49%" alt="支付设置" />
  <img src="docs/screenshots/admin-access.jpg" width="49%" alt="权限管理" />
</p>
<p align="center"><sub>支付设置 · 权限管理</sub></p>
</details>

> 截图均为本地演示环境的实际运行画面。

## 核心功能

### 1. 接口市场与商品中心

- **分类 → 商品 → 套餐** 三级结构：商品带请求 / 响应 Schema、示例、使用教程和标签，支持推荐位、分类导航与关键词搜索。
- **三种计费模式**按商品配置：`balance_only`（仅余额）、`package_first`（优先套餐、余额兜底）、`package_only`（仅套餐次数）。
- **分时分层定价**：零售价与渠道价按生效区间维护，改价保留历史快照；渠道用户没有有效渠道价时回退零售价。
- **套餐**定义次数、有效期与售价，市场侧展示折算单价与在售套餐数。
- **商品详情**分 5 个标签页：产品介绍 / 在线调试 / 接口文档 / 调用示例 / 套餐价格。

### 2. 统一 API 网关

- 所有商品同一种调用方式：`{方法} /api/v1/{商品路径}`，支持 `GET` / `POST` / `PUT` / `PATCH` / `DELETE`。
- 请求依次通过幂等检查、Key 状态与商品范围校验、HTTP 方法校验、请求体 Schema 与复杂度上限（默认 64 KiB / 100 字段 / 单数组 100 项 / 8 层嵌套）、多维度限流。
- **幂等重放**：同一个 `Idempotency-Key` 重试会返回首次的同一结果，不再限流、不再计费；同键不同参数返回 `409 REQUEST_DUPLICATED`。
- **三种结果三种处理**：成功 → 结算并确认分佣；明确失败 → 释放预占；超时或结果未知 → 保留预占并标记待补偿。
- 调用日志保存平台请求 / 响应与完整的上游交换（仅管理员可见），敏感字段递归脱敏。

### 3. 供应渠道与可视化路由

- **供应商**：适配器（`mock` 本地模拟 / `generic_http` 配置型 HTTP）、基础 URL、默认超时与请求头；基础 URL 必须通过 SSRF 校验。
- **访问凭证**加密保存，接口只返回键名、永不回显明文；密钥型请求头只能来源于凭证，不能手填。
- **商品路由**绑定「商品 × 供应商」，配置优先级、采购成本、超时与重试次数。
- **可视化路由编辑器**：上游方法与路径、请求参数映射、凭证注入位置、响应字段映射、成功判定、计费规则、上游单号路径；「验证并预览」只生成脱敏后的请求，不调用上游。
- **熔断与故障转移**：60 秒窗口内连续失败 3 次即熔断 60 秒，半开状态只放行一个探测请求；失败后按优先级切换到下一条路由。

### 4. 密钥、钱包与套餐

- **API Key**：`ak_` 前缀的随机串，明文只在创建时显示一次，数据库只存 SHA-256 哈希；可限定商品范围与有效期，支持停用和不可逆的撤销。
- **钱包**：余额与冻结余额分离，所有变动写入不可变流水；行锁 + 事务 + 幂等键保证并发与重试安全。
- **套餐额度**：按最早到期顺序扣减；恒等式「总次数 = 可用 + 预占 + 已消耗 + 已过期 + 已退款」由代码断言和数据库 CHECK 约束双重保证。
- **金额**全程 `DECIMAL(20,6)` + BCMath，前端用 BigInt 六位定点，不使用浮点数。

### 5. 支付、退款与对账

- **原生支付**：支付宝当面付（扫码）、支付宝电脑网站支付、微信 Native 扫码。
- **双通道结算**：渠道回调验签与主动查单互补，幂等入账；重复回调、重放通知不会重复入账。
- **自动对账**：每分钟处理超时未支付（关单）、处理中和结算异常的支付单，退款单同样有独立的查单对账。
- **退款**：调用退款、套餐整单退款、充值原路退款；充值退款先冻结余额再请求渠道，防止余额已被花掉。
- **支付授权矩阵**：平台 / 渠道 / 产品三层开关，逐项显示还缺哪些凭证，配置校验不创建真实交易。

### 6. 推广分佣与提现

- **一级推广关系**：被推荐人的真实消费按毛利计佣（默认 20%），套餐购买本身不计佣。
- 佣金**先冻结、7 天后转可提现**；调用退款自动生成负数冲正流水。
- 提现申请 → 财务审核 → 登记打款流水号，全程留痕。

### 7. 调用记录、归档与统计

- 用户查看自己的调用记录与平台级请求 / 响应；管理员额外可见成本、毛利与上游原始响应。
- **冷热分离**：默认 30 天后的调用详情按日期压缩成 gzip NDJSON 归档，批次、校验值与大小单独登记。
- **日汇总报表**：调用、供应商、套餐、用户四张汇总表，仪表盘读汇总不扫明细；退款与补偿后自动重算对应日期。

### 8. 运营后台

| 模块 | 功能 |
|---|---|
| 运营概览 | 7 / 30 天调用量、成功率、销售额与毛利趋势，供应商健康，待审提现 |
| 商品管理 | 分类、商品、套餐的完整维护，渠道价，发布检查，Schema 可视化编辑 |
| 供应渠道 | 供应商、加密凭证、商品路由与可视化协议配置 |
| 用户管理 | 用户详情、冻结 / 启用、调整余额、分配角色 |
| 实名审核 | 仅可见脱敏信息，通过或驳回 |
| 调用监控 | 含成本 / 毛利列，上游原始响应，调用退款 |
| 财务结算 | 充值订单退款、套餐整单退款、额度调整、佣金流水、提现审核、审计日志 |
| 权限管理 | 角色与权限 CRUD，系统对象保护，委托边界 |
| 详情归档 | 热数据 / 已归档量、压缩节省比例、批次明细 |
| 系统配置 | 运行参数、集成探针、支付授权矩阵 |

### 9. 系统配置中心

- 80 余项运行时配置，分 **基础设置、存储设置、支付设置、推广设置、短信设置、网关设置、邮件设置** 7 个分组，保存后立即生效。
- **集成探针**：对象存储做真实的写入 / 读取 / 清理探测；支付做凭证结构校验；短信默认干运行校验，不产生真实费用。
- **公开站点配置**：站点名称、ICP 备案号、Logo、客服联系方式，登录页与控制台品牌区动态读取。

### 10. 权限、账户与安全

- **动态 RBAC**：权限由「资源 + 操作」生成，内置 7 个系统角色，可自定义权限与角色；授权只认启用的权限，不依赖固定角色名。
- **防提权**：不能修改权限高于自己的账号，不能授予自己没有的权限，每个账号至少保留一个角色。
- **控制台会话**：Sanctum SPA 的 HttpOnly Cookie + CSRF，不在 `localStorage` 存 Token；管理后台只接受浏览器登录会话。
- **强密码与限流**：12–128 位强密码；登录按账号 + IP 双维度限流；找回密码不暴露账号是否存在。
- **注册验证**：邮箱（SMTP）或短信（阿里云 / 腾讯云 / 自定义 HTTPS 网关），验证码只存哈希、单次消费。
- **实名认证**：姓名与证件号加密保存、脱敏展示，人工审核。
- **审计**：操作审计贯穿全链路，`request_id` 把日志、调用记录与审计串在一起。

### 11. 运维与可观测性

- **健康检查** `GET /api/health`：同时检查数据库、Redis、调度器与队列进程的心跳，任一异常返回 503。
- **定时任务**：8 个任务统一由 Laravel Scheduler 调度并防止重叠。
- **生产配置门禁** `php artisan apizes:check-config --environment=production`：不满足生产基线直接失败。
- **版本化发布**：完整安装包 + 更新包 + 校验值 + 发布说明；更新脚本默认 dry-run，执行时自带备份与前端原子切换。

## API 接入

下游系统只需要三样东西：API Key、商品路径和幂等键。

| 请求头 | 必填 | 说明 |
|---|:-:|---|
| `Authorization` | 是 | `Bearer ak_xxx`，在控制台「密钥管理」创建 |
| `Idempotency-Key` | 是 | 每次业务请求一个唯一编号（≤ 96 字节）；同一次请求重试时保持不变 |
| `Content-Type` | 视商品 | 以商品详情为准 |
| `X-Request-Id` | 否 | 自定义追踪编号 |

```bash
curl -X POST 'https://你的域名/api/v1/logistics/query' \
  -H 'Authorization: Bearer ak_xxx' \
  -H 'Idempotency-Key: order_query_20260905_001' \
  -H 'Content-Type: application/json' \
  -d '{"tracking_number":"SF1234567890","carrier_code":"SF"}'
```

所有接口返回同一个响应信封：

```json
{
  "request_id": "req_01EXAMPLE",
  "code": "OK",
  "message": "success",
  "data": { "result": "接口业务数据" },
  "meta": {
    "billing_source": "balance",
    "customer_type": "retail",
    "selling_amount": "0.020000",
    "idempotent_replay": false
  }
}
```

常见错误码（完整列表见 `/docs` 与控制台「对接说明」）：

| HTTP | 错误码 | 含义 | 处理建议 |
|---|---|---|---|
| 401 | `AUTH_INVALID_KEY` | 密钥不对或已过期 | 重新复制密钥并检查是否已启用 |
| 403 | `AUTH_FORBIDDEN` | 这个密钥不能用该接口 | 给密钥勾选该接口，或换一把有权限的密钥 |
| 402 | `INSUFFICIENT_BALANCE` | 余额不够 | 充值后用原来的参数重新调用 |
| 402 | `PACKAGE_QUOTA_INSUFFICIENT` | 套餐次数用完了 | 购买该接口的套餐后再调用 |
| 404 | `PRODUCT_NOT_FOUND` | 接口不存在或已下架 | 回到接口市场重新打开接口地址 |
| 405 / 422 | `REQUEST_INVALID` | 请求方式或参数不对 | 对照接口文档检查方法、参数名和取值 |
| 409 | `REQUEST_DUPLICATED` | 幂等键被复用在不同的请求上 | 新业务换一个编号；原请求重试时沿用原编号 |
| 429 | `RATE_LIMITED` | 请求太快 | 稍后重试，降低并发 |
| 503 | `UPSTREAM_UNAVAILABLE` | 服务暂时不可用 | 稍后用同一个幂等键重试 |
| 504 | `UPSTREAM_TIMEOUT` | 暂时没有拿到结果 | 不要换参数，用同一个幂等键再次查询结果 |

接入要点：

- **调试会真实计费**：商品详情里的「在线调试」走的是正式网关，会按规则扣减套餐次数或余额。
- **`package_only` 商品不会用余额兜底**，没有套餐次数时直接返回 `PACKAGE_QUOTA_INSUFFICIENT`。
- 登录控制台后可在「对接说明」查看 8 章图文教程，商品详情页可生成 cURL / JavaScript / PHP / Python 四种语言的示例代码。

## 技术架构

### 技术栈

| 层次 | 技术 | 版本 |
|---|---|---|
| 后端框架 | PHP、Laravel、Composer | PHP ≥ 8.2、Laravel 12.x |
| 认证与会话 | Laravel Sanctum（控制台 Cookie 会话、API Key 校验） | 4.x |
| 数据库 | MySQL（InnoDB、utf8mb4） | 8.0+ |
| 缓存与队列 | Redis（phpredis 扩展） | 7.x |
| 控制台前端 | Vue、TypeScript、Vite、Arco Design Vue、Pinia、Vue Router | Vue 3.x、TypeScript 4.x、Vite 3.x、Arco Design Vue 2.x |
| 图表与二维码 | ECharts、vue-echarts、qrcode.vue | — |
| 支付 SDK | `alipaysdk/easysdk`、`wechatpay/wechatpay`（API v3） | — |
| 对象存储 | `league/flysystem-aws-s3-v3`（AWS S3 / 腾讯云 COS / 阿里云 OSS / MinIO） | — |
| 测试 | PHPUnit、Vitest | PHPUnit 11、Vitest 0.34 |

### 系统架构

```mermaid
flowchart LR
    subgraph Client["接入方"]
        D["开发者<br/>控制台<br/>API Key"]
        S["运营 · 财务<br/>管理员<br/>管理后台"]
    end

    subgraph App["Apizes"]
        direction TB
        NGINX["Nginx +<br/>PHP-FPM"]
        API["Laravel 12<br/>认证<br/>控制台 API<br/>管理端 API"]
        GW["统一网关<br/>校验 · 预占<br/>路由 · 结算"]
        BILL["计费与账务<br/>钱包 · 套餐<br/>分佣"]
        WORKER["Queue Worker<br/>+ Scheduler<br/>对账 · 补偿<br/>归档 · 汇总"]
    end

    subgraph Ext["外部服务"]
        direction TB
        UP["上游供应商"]
        PAY["支付宝<br/>微信支付"]
        STORE["对象存储<br/>调用归档"]
    end

    DB[("MySQL 8.0")]
    REDIS[("Redis 7<br/>缓存 · 队列<br/>限流")]

    S -->|浏览器会话| NGINX
    D -->|浏览器会话| NGINX
    D -->|Bearer API Key| NGINX
    NGINX --> API
    API --> GW
    API --> BILL
    WORKER --> BILL
    GW --> UP
    BILL --> PAY
    API --> STORE
    API --> DB
    API --> REDIS
    WORKER --> DB
```

### 一次 API 调用的处理流程

```mermaid
sequenceDiagram
    participant C as 调用方
    participant G as 统一网关
    participant B as 钱包 / 套餐
    participant U as 上游供应商

    C->>G: POST /api/v1/{path}（API Key + Idempotency-Key）
    G->>G: 幂等检查、鉴权、方法与 Schema 校验、限流
    G->>B: 预占余额或套餐次数
    G->>U: 按路由优先级调用上游
    alt 成功
        B-->>G: 确认扣费
        G->>G: 记录收入、成本、毛利，确认分佣
        G-->>C: 200 统一响应
    else 明确失败
        B-->>G: 释放预占
        G-->>C: 错误响应，不扣费
    else 超时或结果未知
        G->>G: 保留预占，标记为待补偿
        G-->>C: 504 UPSTREAM_TIMEOUT
    end
```

### 定时任务

| 频率 | 命令 | 作用 |
|---|---|---|
| 每分钟 | `apizes:runtime-heartbeat` | 写入调度器心跳，并派发队列进程心跳 |
| 每分钟 | `apizes:reconcile-pending` | 补偿超时的待处理调用 |
| 每分钟 | `apizes:reconcile-payments` | 支付单主动查单 |
| 每分钟 | `apizes:reconcile-payment-refunds` | 退款单主动查单 |
| 每小时 | `apizes:expire-packages` | 到期套餐的可用次数转过期 |
| 每小时 | `apizes:release-commissions` | 冻结佣金转为可提现 |
| 每小时 | `apizes:aggregate-daily` | 重算当日汇总 |
| 每天 03:15 | `apizes:archive-payloads` | 归档过期的调用详情 |

### 目录结构

```text
.
├── backend/                        # Laravel 12 后端
│   ├── app/
│   │   ├── Console/Commands/       # 10 个运维命令
│   │   ├── Http/                   # 控制器与中间件
│   │   ├── Jobs/                   # 队列任务
│   │   ├── Models/
│   │   ├── Rules/ · Support/ · Notifications/ · Providers/ · Exceptions/
│   │   └── Services/               # 业务服务
│   │       ├── Gateway/            # 统一网关、路由、Schema 校验、上游适配器
│   │       ├── Billing/ · Payments/ · Commission/   # 计费、支付、分佣
│   │       ├── Auth/ · Settings/ · Operations/ · Audit/
│   ├── config/apizes.php           # 平台配置默认值与环境变量映射
│   ├── database/
│   │   ├── migrations/             # 建库基线之后的增量迁移
│   │   └── seeders/                # 基础配置与演示数据
│   ├── routes/api.php              # 全部 API 路由（115 条）
│   ├── routes/console.php          # 定时任务
│   ├── resources/views/            # 欢迎页与 Swagger UI
│   └── tests/                      # PHPUnit Feature / Unit
├── frontend/                       # Vue 3 控制台
│   ├── config/                     # Vite 配置与构建插件
│   ├── src/components/chart/       # ECharts 封装
│   ├── src/platform/               # 业务代码：router · store · views · components · composables · utils
│   └── package.json
├── docs/                           # 功能文档、部署手册、发布与升级手册、PRD / TDD
│   └── screenshots/                # README 截图
├── scripts/                        # 本地启动、打包、发布、更新、清理脚本
│   └── lib/local-env.sh            # 本地脚本共用的环境定位
├── installer/                      # CLI 一键安装器
├── install/                        # 网页安装向导
├── database.sql                    # 全新建库基线：41 张表，字段带中文注释
├── openapi.yaml                    # OpenAPI 3.0.3 接口契约：90 个路径、113 个操作
├── LICENSE                         # MIT 许可证
├── THIRD_PARTY_NOTICES.md          # 第三方来源与许可声明
├── install.sh                      # 安装包内的便捷入口
└── README.md
```

## 快速开始

### 环境要求

| 组件 | 要求 |
|---|---|
| PHP | ≥ 8.2；扩展 `pdo_mysql`、`mbstring`、`openssl`、`curl`、`fileinfo`、`bcmath`、`redis`（phpredis） |
| Composer | 2.x |
| MySQL | 8.0+（InnoDB、utf8mb4） |
| Redis | 7.x（缓存、队列、限流、熔断） |
| Node.js / pnpm | Node.js ≥ 18.12、pnpm ≥ 9（只在构建控制台前端时需要） |
| Web 服务器 | Nginx + PHP-FPM（生产环境） |
| 进程守护 | Supervisor（生产环境的队列与调度进程） |

### 本地开发

以下步骤只用于在本机开发和测试，线上服务请按下一节部署。

```bash
# 1. 安装依赖
cd backend && composer install && cd ../frontend && pnpm install --frozen-lockfile && cd ..

# 2. 生成环境文件（默认连接 127.0.0.1:3307 的 MySQL 与 6380 的 Redis）
cd backend && cp .env.example .env && php artisan key:generate && cd ..

# 3. 启动本项目专用的本地 MySQL / Redis，建库并导入基线
./scripts/init-database.sh

# 4. 执行增量迁移并写入初始数据
cd backend && php artisan migrate --force && php artisan db:seed && cd ..

# 5. 一键启动 API、队列、调度与前端
./scripts/dev.sh
```

本地脚本通过 `PHP_BIN`、`MYSQL_BIN`、`MYSQLD_BIN`、`REDIS_SERVER_BIN` 环境变量指定二进制；未指定时先查找 EServer 面板的默认安装位置，再回退到 `PATH`。MySQL 与 Redis 的配置文件和全部数据都落在 `runtime/` 下，不进入版本库。演示用户、演示支付与 Mock 上游只在 `APP_ENV=local|testing` 且显式开启时生效。

再次启动时直接执行 `./scripts/dev.sh`。

| 服务 | 地址 |
|---|---|
| 前端控制台 | http://127.0.0.1:5173 |
| 后端 API | http://127.0.0.1:8000/api |
| 健康检查 | http://127.0.0.1:8000/api/health |
| API 文档 | http://127.0.0.1:8000/docs |
| 本地 MySQL / Redis | `127.0.0.1:3307` / `127.0.0.1:6380` |

### 生产部署

| 方式 | 适用场景 | 入口 |
|---|---|---|
| CLI 一键安装（推荐） | 新站点，可 SSH 登录 | `sudo bash install.sh --domain <域名> --admin-email <邮箱>` |
| 网页安装向导 | 新站点，不方便用命令行 | 解压完整包后访问 `/install` |
| 手动部署 | 两种安装器都不可用 | 见部署手册第 5 节 |

```bash
# 1. 生成发行物：完整安装包 + 更新包 + SHA256SUMS + RELEASE_NOTES，写入 version/<版本>/
bash scripts/build-release.sh --version 20261220-120000

# 2. 新站点：上传完整安装包，解压后安装（交互式隐藏输入密码）
tar -xzf apizes-bt-installer-<版本>.tar.gz
cd apizes-bt
sudo bash install.sh --domain api.example.com --admin-email admin@example.com

# 3. 已运行站点：先校验更新包，再 dry-run，确认无误后加 --apply 执行
bash scripts/verify-update-package.sh apizes-update-<版本>.tar.gz
sudo bash scripts/apply-update-package.sh apizes-update-<版本>.tar.gz \
  --app-dir /www/wwwroot/你的域名/apizes-bt --php /www/server/php/82/bin/php
```

安装器会创建数据库用户、导入基线、补齐队列表、生成生产 `.env`、执行迁移、创建超级管理员，并尝试写入 Nginx、Supervisor 与定时任务；检测到已有 `.env` 或非空数据库时拒绝执行。安装完成后：

1. 通过 `php artisan apizes:check-config --environment=production` 做一次生产配置门禁检查；
2. 用安装时创建的超级管理员登录，立即修改初始密码；
3. 在后台「系统配置」依次填写邮件、短信、对象存储、支付，再配置供应渠道与商品。

生产环境必须使用 HTTPS，并保持队列与调度进程常驻。完整步骤、Nginx 配置、生产 `.env` 基线与排障见 [部署手册](docs/DEPLOYMENT.md)；备份、原子切换与回滚见 [发布与升级手册](docs/UPDATE.md)。

### 发布与升级红线

- `database.sql` 只用于全新空库，任何时候都不能作为升级脚本重新导入。
- 更新包不覆盖 `.env`、`storage`、账务数据和用户上传文件；升级前先备份数据库。
- `APP_KEY` 不能随意更换，否则已加密的供应商凭证、支付密钥等全部失效。
- 禁止用 `reset-database.sh` 或 `DROP DATABASE` 升级。

## 配置说明

配置分三层，优先级从高到低：**后台「系统配置」（`system_settings` 表）> `.env` > `config/apizes.php` 默认值**。后台保存后立即生效；敏感值用 `APP_KEY` 加密，只回显「已配置」状态。

| 分组 | 内容 |
|---|---|
| 基础设置 | 站点名称、Logo、ICP 备案号、客服联系方式、运行时区域设置 |
| 存储设置 | 默认存储磁盘、S3 兼容对象存储的服务商 / Endpoint / Bucket / 密钥 |
| 支付设置 | 在线支付总开关、支付宝与微信支付的商户凭证、回调地址 |
| 推广设置 | 分销开关、层级、佣金比例、结算等待期、最低提现额 |
| 短信设置 | 阿里云短信、腾讯云短信、自定义 HTTPS 网关 |
| 网关设置 | 请求体限制、限流阈值、上游响应保留上限 |
| 邮件设置 | SMTP 发信与发件人 |

`.env` 里必须由部署环境决定、不能在后台修改的主要配置：

| 配置 | 说明 |
|---|---|
| `APP_ENV` / `APP_DEBUG` / `APP_URL` | 生产环境必须 `APP_ENV=production`、`APP_DEBUG=false`，地址为 HTTPS |
| `DB_*` | 数据库连接 |
| `REDIS_*`、`CACHE_STORE`、`QUEUE_CONNECTION` | 生产必须使用 Redis 作为缓存与队列 |
| `SESSION_DRIVER` / `SESSION_COOKIE` / `SESSION_SECURE_COOKIE` / `SESSION_ENCRYPT` | 控制台会话；生产要求数据库会话、Secure 与 HttpOnly Cookie |
| `FRONTEND_URL` / `SANCTUM_STATEFUL_DOMAINS` / `APIZES_CORS_ALLOWED_ORIGINS` | 控制台域名、可信域名与允许的跨域来源，生产必须显式写 HTTPS 地址 |
| `APIZES_DEMO_SEED_ENABLED` / `APIZES_DEMO_PAYMENTS_ENABLED` / `APIZES_MOCK_PROVIDERS_ENABLED` | 三个演示开关，生产必须全部为 `false` |
| `APIZES_PASSWORD_MIN_LENGTH` / `APIZES_PASSWORD_MAX_LENGTH` | 密码长度范围，生产下限不低于 12 |
| `APIZES_REGISTRATION_VERIFICATION_REQUIRED` | 注册是否必须验证邮箱或手机号 |
| `APIZES_PAYLOAD_MAX_BYTES` 等四项 | 网关请求体的字节 / 字段 / 数组项 / 嵌套深度上限 |
| `APIZES_UPSTREAM_RESPONSE_MAX_BYTES` | 调用详情里保留的上游原始响应上限，`0` 表示完整保留 |

完整清单见 [`backend/.env.example`](backend/.env.example)，每项都带说明。

## 开发指南

### 常用命令

```bash
# 后端
cd backend
php artisan test                                             # PHPUnit
php artisan route:list                                       # 查看全部路由
php artisan schedule:list                                    # 查看定时任务
php artisan apizes:create-super-admin <用户名> <邮箱>         # 创建超级管理员
php artisan apizes:check-config --environment=production     # 生产配置门禁

# 前端
cd frontend
pnpm dev                 # 启动开发服务器（已代理 /api 与 /sanctum 到 8000 端口）
pnpm test                # Vitest
pnpm type:check          # vue-tsc 类型检查
pnpm lint                # ESLint
pnpm lint:style          # Stylelint
pnpm build               # 类型检查 + 生产构建，输出到 frontend/dist

# 本地环境
./scripts/reset-database.sh          # 重建本地 apizes 与 apizes_test 两个库（会清空数据，仅限本地）
bash scripts/cleanup-workspace.sh    # 清理工作区垃圾文件，默认 dry-run，加 --apply 才执行
```

### 测试

```bash
cd backend && php artisan test
cd ../frontend && pnpm test
```

后端测试按业务域覆盖认证与限流、验证码、账户与实名、RBAC 委托与防提权、网关核心（计费 / 幂等 / 熔断 / SSRF / Schema / 故障转移）、额度恒等式、原生支付的下单 / 通知 / 退款 / 对账、提现、系统设置与探针、归档、运行心跳等；前端测试覆盖布局、主要页面的关键结构与各类工具函数。测试跑在独立的 `apizes_test` 库上，使用同步队列与内存缓存，不依赖队列进程。

### 项目约定

- **统一响应信封**：`{ request_id, code, message, data, meta }`，异常一律转换为 JSON，`X-Request-Id` 响应头回写请求编号。
- **幂等**：所有写操作与网关调用都支持 `Idempotency-Key`，资金与额度流水以唯一键保证可重入。
- **金额**：后端 `DECIMAL(20,6)` + BCMath，前端 BigInt 六位定点，禁止浮点运算。
- **结构变更**：同时更新 `database.sql` 基线与增量迁移；全新安装的流程是「先导入基线、再跑全部迁移」，所以迁移必须能在基线上重复执行。
- **接口契约**：新增公开接口必须同步写进 `openapi.yaml`，有测试守卫检查路由与契约是否一致。
- **权限**：管理端接口按路由叠加 `permission:*` 中间件，授权只认启用的权限。
- **前端**：只使用 Arco Design Vue 一套组件库，文案在组件内硬编码为简体中文。

### 提交规范

提交说明遵循 [Conventional Commits](https://www.conventionalcommits.org/zh-hans/)（如 `feat:`、`fix:`、`docs:`）。在 `frontend/` 执行 `pnpm install` 会自动启用提交钩子：提交前对暂存文件运行 Prettier / ESLint / Stylelint，提交说明不符合规范会被拒绝。

## 使用文档

| 文档 | 内容 |
|---|---|
| [功能文档](docs/FUNCTIONAL_OVERVIEW.md) | 基于源码整理的完整功能说明：角色权限、各功能域、页面与接口清单、数据模型、业务规则、安全设计 |
| [部署手册](docs/DEPLOYMENT.md) | 环境准备、三种安装方式、Nginx、生产 `.env`、队列与调度、第三方配置、上线验收、运维与排障 |
| [发布与升级手册](docs/UPDATE.md) | 打包、发布、备份、升级、回滚、保留策略、开发机工作区清理 |
| [产品需求](docs/PRD.md) / [技术设计](docs/TDD.md) | 产品需求文档与技术设计文档 |
| [接口契约](openapi.yaml) | OpenAPI 3.0.3，运行时访问 `/docs` 查看可视化文档 |
| [安装器说明](installer/README.md) | CLI 安装器参数与故障处理 |
| [开源许可](LICENSE) | 本项目采用的 MIT 许可证全文 |
| [第三方声明](THIRD_PARTY_NOTICES.md) | 源自 Arco Design Pro 模板与 Laravel 骨架的文件及其许可 |

## 安全说明

- 请勿提交或公开 `backend/.env`、`runtime/`、`backend/storage/logs/` 与任何真实凭证。
- 生产环境必须使用 HTTPS；安装完成后 `/install` 入口会自动锁定，Nginx 还应显式拒绝访问 `.env`、`database.sql`、`backend`、`vendor`、`storage` 与 `runtime`。
- 演示数据、演示支付、Mock 上游和旧版签名桥只用于本地与测试，生产必须全部关闭；部署后执行生产配置门禁确认。
- 管理后台目前的保护是「强密码 + 动态权限 + 仅限浏览器登录会话」，没有第二重验证因子，请为管理员使用独立的强密码并定期更换。
- 应用层的 SSRF 校验不能替代网络层防护：请用防火墙或出站代理禁止 PHP 进程访问内网与云元数据地址。
- 对接上游供应商与支付渠道前，请确认已取得合法授权；涉及个人信息（实名、短信、调用内容）的业务需自行完成合规评估。

## 许可与来源

本项目基于 [MIT 许可证](LICENSE) 开源：可自由使用、修改、分发与商用，条件是在软件副本或实质部分中保留版权声明与许可声明；软件按「原样」提供，不附带任何形式的担保。

前端最初基于 [Arco Design Pro Vue](https://github.com/arco-design/arco-design-pro-vue) 搭建，后端由 Laravel 官方骨架初始化；源自这两个项目的文件及其 MIT 许可声明见 [THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md)。通过 Composer、npm 引入的第三方依赖沿用其各自的许可证。完整安装包与更新包均随包附带 `LICENSE` 与 `THIRD_PARTY_NOTICES.md`。

## 支持与反馈

- 问题反馈与功能建议请提交 [GitHub Issues](https://github.com/Yue-Zeyi/apizes/issues)。
- 安全问题请勿公开披露细节：可在 Issue 中简要说明并留下联系方式，由维护者私下跟进。
