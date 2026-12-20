# Apizes API 聚合交易平台 — 完整功能文档

> 本文基于当前工作区源码通读整理（2026-11-06 首版，2026-12-17 随「移除动态验证码 + 全面清理」同步更新），描述**已经实现**的功能，而非设计规划。
> 设计背景见 `docs/PRD.md` / `docs/TDD.md`，接口契约见 `openapi.yaml`，部署手册见 `docs/DEPLOYMENT.md`，发布与升级见 `docs/UPDATE.md`。

---

## 目录

1. [项目定位与总体架构](#1-项目定位与总体架构)
2. [角色、认证与权限体系](#2-角色认证与权限体系)
3. [后端功能模块全景](#3-后端功能模块全景)
4. [前端功能与页面清单](#4-前端功能与页面清单)
5. [后端 API 清单](#5-后端-api-清单)
6. [数据模型](#6-数据模型)
7. [核心业务规则与状态机](#7-核心业务规则与状态机)
8. [安全设计](#8-安全设计)
9. [配置体系](#9-配置体系)
10. [部署、安装、发布与运维](#10-部署安装发布与运维)
11. [测试与文档体系](#11-测试与文档体系)
12. [当前交付边界与待接入事项](#12-当前交付边界与待接入事项)

---

## 1. 项目定位与总体架构

### 1.1 一句话定位

**Apizes 是一个 API 聚合与分销计费平台**：下游开发者使用一个统一 API Key 调用平台上的接口商品（物流查询、数据验证、AI 能力等），平台负责上游供应商路由、钱包/次数套餐计费、调用日志、成本利润核算、推广分佣与提现结算，并保证整条链路账务可审计、可补偿。

### 1.2 业务闭环

```
开发者注册 → 创建 API Key → 充值 / 购买套餐 → 调用 /api/v1/{商品路径}
   → 校验 Key / scope / 方法 / Schema / 限流 / 幂等
   → 按计费模式「预占」余额或套餐次数
   → 按优先级选择上游供应商（熔断 / 重试 / 故障转移）→ 适配器调用
   → 成功：确认扣费、记收入/成本/毛利、确认分佣 → 统一响应
     明确业务失败：释放预占 → 错误响应
     结果未知（超时）：保留预占、标记 pending → 由补偿任务处理
   → 调用日志（热表）→ 到期归档到对象存储 → 日汇总报表
```

推广链路：被推荐用户产生真实 API 消费 → 按毛利生成冻结佣金 → 7 天后转可提现 → 用户申请提现 → 财务审核/打款 → 佣金结算。

资金链路：钱包余额 + 第三方支付（支付宝 / 微信）充值、购买套餐 → 支付单 → 渠道通知 / 主动查单 → 幂等结算 → 原路退款与对账。

### 1.3 技术栈

| 层次 | 技术 |
|---|---|
| 后端 | PHP 8.2、Laravel 12、Sanctum 4、MySQL 8.0、Redis 7 |
| 前端 | Vue 3、TypeScript、Vite 3、Arco Design Vue、Pinia、Vue Router、ECharts、qrcode.vue |
| 支付 SDK | `alipaysdk/easysdk`（支付宝）、`wechatpay/wechatpay`（微信支付 v3） |
| 安全/工具 | `league/flysystem-aws-s3-v3`（对象存储）、BCMath |
| 测试 | PHPUnit 11（后端 Feature/Unit）、Vitest（前端） |
| 金额 | 全链路 `DECIMAL(20,6)` + BCMath / 前端 BigInt 六位定点，**不使用浮点** |
| 时区 | `Asia/Shanghai` |

### 1.4 代码结构

| 路径 | 内容 |
|---|---|
| `backend/app/Http/Controllers/` | 13 个业务控制器（另有基类 `Controller`）：认证、账户、用户工作台、管理后台（总览 / 权限 / 设置 / 归档）、网关、支付通知、健康检查、提现 |
| `backend/app/Services/` | 约 40 个服务，按 Auth / Billing / Gateway / Payments / Commission / Operations / Settings / Audit 分域 |
| `backend/app/Console/Commands/` | 10 个运维命令（补偿、查单、统计、归档、超管创建、配置门禁等） |
| `backend/app/Jobs/` | 4 个队列任务（统计重算、支付/退款对账、心跳） |
| `backend/app/Models/` | 31 个 Eloquent 模型（含基类 `BaseModel`） |
| `backend/routes/api.php` | 全部 API 路由（162 行） |
| `frontend/src/platform/` | **实际运行的平台代码**：router / store / views(24 页) / components / composables / utils / layouts / types |
| `frontend/src/` | 运行入口 `main.ts` / `App.vue` / `env.d.ts` + `assets/` + `components/chart/` + `platform/`（实际业务代码）；Arco 模板脚手架已于 2026-11-06 清理，动态验证码相关代码于 2026-12-17 移除 |
| `database.sql` | 全新建库基线：41 张表、全部字段带中文注释 |
| `openapi.yaml` | OpenAPI 3.0.3 契约：90 个路径、113 个操作 |
| `docs/` | 功能文档、部署手册、发布与升级手册、产品需求与技术设计 |
| `installer/` + `install/` | CLI 一键安装器 + 网页安装向导 |
| `scripts/` | 11 个开发/构建/发布/清理脚本；`scripts/lib/local-env.sh` 是本地脚本共用的环境定位 |
| `version/` | 不可变版本发行物（完整包 + 更新包 + 校验值 + 发布说明） |

### 1.5 全局约定

- **统一响应信封**：`{ request_id, code, message, data, meta }`，异常统一转换为 JSON，并回写 `X-Request-Id` 响应头。
- **三类 API 前缀**：`/api/v1`（下游网关）、`/api/console/v1`（用户控制台）、`/api/admin/v1`（管理后台）。
- **幂等**：所有写操作与网关调用均要求/支持 `Idempotency-Key`（≤96 字节），资金与额度流水以唯一键保证可重入。
- **分页**：列表 `page/page_size ≤ 100`；大日志使用 `(created_at, id)` 游标分页。
- **配置优先级**：数据库 `system_settings` > `.env` > 代码默认值。

---

## 2. 角色、认证与权限体系

### 2.1 系统角色

`users` 单表 + RBAC，基线内置 7 个系统角色：

| 角色编码 | 说明 |
|---|---|
| `user` | 普通开发者（注册默认），使用市场、密钥、钱包、套餐、调用、推广 |
| `distributor` | 推广者，可获得一级分佣 |
| `channel` | 渠道商，享受渠道价（`channel` 定价） |
| `operator` | 运营，商品/供应商/调用监控 |
| `finance` | 财务，钱包调整、退款、结算 |
| `admin` | 管理员，角色/权限管理、实名审核等 |
| `super_admin` | 超级管理员：全部权限 + 高权限角色授予能力（`access.system_role.assign`） |

权限编码由 **`resource + operation`** 生成（如 `api.product.manage`、`wallet.adjust`、`admin.console.access`），支持后台创建/停用/删除自定义权限并组合为自定义角色。

### 2.2 动态 RBAC 的关键规则

- 授权**只认启用权限**，不依赖 `admin`、`operator` 等固定角色名。
- 角色维护者只能转授自己拥有的权限；用户管理员只能授予自己权限范围内的角色；`access.system_role.assign` 显式开放全角色授予。
- 系统角色/权限默认不可改删；已分配用户的角色、已分配角色的权限禁止直接删除（改为停用）。
- 用户管理有**防提权状态机**：不能修改权限高于自己的人、不能冻结/关闭自己、不能授予含自己没有权限的角色、不能移除自己的高权限角色、每个账户至少保留 1 个角色。

### 2.3 三套认证机制

| 机制 | 适用 | 实现 |
|---|---|---|
| **控制台会话** | 浏览器用户/管理员 | Sanctum SPA：HttpOnly 数据库会话 Cookie（`apizes-session`）+ `/sanctum/csrf-cookie` + `X-XSRF-TOKEN`；**不在 JS/localStorage 存 Token**，刷新页面靠 `GET /api/me` 恢复内存用户 |
| **API Key** | 下游网关调用 | Bearer `ak_*`，只存 `key_prefix` + `sha256(key_hash)`；校验状态/过期/用户状态/`scope` 商品白名单；双层限流；`last_used_at` 节流写入 |
| **支付回调** | 第三方渠道 | 支付宝 SDK `verifyNotify` + app_id/seller_id 身份校验；微信 v3 证书序列号 + RSA 验签 + AES-GCM 解密 + mchid/appid 校验；旧版签名桥使用 HMAC-SHA256 + 时间戳容差 |

兼容说明：已签发的 Sanctum Bearer Token 保留认证能力，但**登录/注册不再签发**，且不能用于进入后台。

### 2.4 路由鉴权分层（`backend/routes/api.php`）

| 分组 | 中间件 |
|---|---|
| 公开 | `auth/*`、`site-config`、`health`、支付 `callback/notify`（渠道签名，非会话） |
| 用户态 | `auth:sanctum` + `active`（冻结账号 → `ACCOUNT_FROZEN` 403） |
| 管理态 | `auth:sanctum` + `active` + `permission:admin.console.access` + `admin.session`（后台只接受浏览器登录会话），再按路由叠加细粒度 `permission:*`（逗号为「任一命中」） |
| 网关 | `api.key` → `GatewayController`，支持 `GET/POST/PUT/PATCH/DELETE /api/v1/{path}` |
| 全局 | `RequestId` 中间件：校验/生成 `req_ULID`，贯穿日志与审计 |

---

## 3. 后端功能模块全景

### 3.1 认证与账户安全

| 功能 | 说明 |
|---|---|
| 注册 | 邮箱或手机号 + 6 位验证码（`purpose=register`），用户名 3–64 位唯一、联系方式唯一、可选推广码；验证码在**创建用户事务之外**消费；事务内创建用户（active）、`user` 角色、零余额钱包、推广关系、审计，并建立浏览器会话 |
| 验证码服务 | 明文**不落库**：联系方式与验证码均为 HMAC-SHA256 哈希；先校验投递配置再落库；冷却 60s、新码作废旧码、TTL 600s、最多 5 次尝试、失败/发送失败立即作废；发送与 IP 双限流 |
| 短信 | 阿里云 / 腾讯云 / 自定义 HTTPS 网关三种 Provider；HMAC-SHA1（阿里）/ TC3-HMAC-SHA256（腾讯）签名；变量插值 `{{x}}` / `${x}` / `:x`；生产自定义网关强制 HTTPS + SSRF 校验；敏感凭证加密保存、不回显 |
| 登录 | 账号（用户名/邮箱/手机号）+ 密码；**账号+IP 与独立 IP 双维度限流**（5/60s、20/300s）；失败写审计且不落未知账号 PII；冻结账号拦截 |
| 找回/重置密码 | `POST /auth/forgot-password` 恒返回 accepted（**不枚举账号**）；重置令牌一次性（删除恰好 1 行防重放）、改密后删除全部 Token 与会话 |
| 强密码策略 | 12–128 位，必须含大小写字母+数字+符号、无空白、**不得包含用户名/邮箱（含 local part）/手机号标识**；登录、注册、找回、改密、超管创建统一适用 |
| 登出 | 删除当前 Token + 注销 web 会话并 `invalidate` + `regenerateToken` |

### 3.2 账户中心

- **个人资料**：头像、绑定邮箱/手机（唯一校验，大陆手机号正则）。
- **安全设置**：
  - 改密：校验当前密码、不得与旧密码相同，事务内撤销全部 Token 与会话并登出。
  - **会话管理**：列出浏览器 `sessions` 表 + Sanctum tokens（各 20 条，UA 解析设备名）；对外只暴露 `session_`/`token_` 前缀的 HMAC 公开 ID，不暴露 Cookie 或原 Session ID；单条撤销（禁止撤销当前会话）/ 退出其他设备。
  - 最近 50 条本人审计日志。
- **实名认证**（平台内部资料提交 + 人工审核，**非权威数据源核验**）：姓名/证件号 `Crypt::encryptString` 加密、`id_number_hash` 保证跨用户唯一、`id_number_masked`/`mobile_masked` 脱敏；状态 `pending/approved/rejected`；已通过不可重复提交。

### 3.3 商品中心与接口市场

- **分类**：编码/名称/说明/图标（10 个白名单图标）/品牌色（`#RRGGBB`，前端做 4.5:1 对比度校正）/排序/状态；分类只影响发现与展示，不改变历史订单。
- **商品**：`code + version` 复合唯一、`endpoint` 全局唯一且以 `/` 开头、HTTP 方法、请求格式、默认零售价、三种计费模式、4 个 JSON 文档字段（request/response schema + 示例）、使用教程、标签、推荐开关、状态 `draft/active/inactive`。
- **分时分层定价**：`api_product_prices` 按 `customer_type=retail|channel` + 生效区间；渠道用户无有效渠道价时回退零售价，再回退商品默认价；改价保留历史快照、渠道价区间不允许重叠。
- **套餐**：售价、次数、有效期天数、角标、推荐、状态；市场侧展示折算单价（`packageUnitPrice` 六位定点长除）。
- **市场 API**：分类带 `product_count`；商品支持 `keyword`（含 JSON 标签搜索）、`category_id`、`billing_mode`、`featured` 过滤与可选分页；输出 `pricing_summary`（当前单价 / 最低套餐单价 / 在售套餐数）；非 active 商品不暴露；详情附带文档、示例、全部可售套餐。
- **在线调试**：走**真实统一网关并真实计费**；参数表单/JSON 双模式、按 `scope` 过滤可用密钥、填充示例、响应与错误展示、最近 20 条历史、cURL/JavaScript/PHP/Python 代码示例；`package_only` 无次数时不会用余额兜底。

### 3.4 供应商与上游路由（可视化配置）

- **供应商**：编码/名称/适配器（`mock` / `generic_http`）/ `base_url`（必须 http(s)、无账号密码、经 SSRF 校验）/ 默认 Content-Type / 默认超时（100–60000ms）/ 默认请求头（**禁止 `authorization`、`cookie`、`x-api-key` 等密钥型头**）/ 服务状态 / 健康状态。
- **访问凭证**：`Crypt::encryptString(json)` 存 `credentials_encrypted={ciphertext, keys}`；接口**只返回键名列表，永不回显值**；编辑时可选「替换全部密钥」。
- **商品路由**：`(product_id, provider_id)` 唯一，含凭证、优先级（数值越小越高）、采购成本、超时、重试次数（0–3）、状态、可视化 `config` JSON。
- **可视化路由编辑器**：上游方法/路径、响应模式（`raw`/`mapped`）、请求参数映射（source/target/location=query|body|header/default_value）、凭证注入映射（`credential.*` → target/location，**密钥型 header 只能来源于凭证**）、响应字段映射、成功判定规则（默认 `code=200`）、计费规则、上游订单号/业务码/消息路径、实际成本字段、样例请求。
- **「校验并预览」**：只做规范化 + 递归脱敏后的 method/url/headers/query/body 预览，**不调用上游**。
- **适配器**：
  - `MockProviderAdapter`：本地模拟物流/身份/AI 数据，支持 `scenario=timeout|business_error`；生产禁用。
  - `GenericHttpProviderAdapter`：拼接 URL、解密凭证、按 mapping 构建 query/body/header（json/form/multipart/query）、GET/HEAD 自动转 query、禁重定向、CA bundle 自动探测、超时归为 `unknown`、按成功规则判定、抽取上游错误码与消息、响应映射。
- **熔断与故障转移**：连续失败 3 次（60s 窗口）熔断 60s；半开状态用 5 秒锁只放一个探测请求；按优先级逐条路由重试（每条 `retry_limit+1` 次）。
- **SSRF 防护**：拒绝 localhost / `*.local` / `*.internal` / metadata、内网与保留 IP、URL 内嵌账号密码/query/fragment；DNS A/AAAA 解析后逐个校验，无公网解析 fail-closed；禁重定向。

### 3.5 统一 API 网关（核心状态机）

`GatewayService::call` 的完整流程：

1. `Idempotency-Key` 必填（≤96 字节）；按 `endpoint` 查 active 商品；校验 `apiKey.scope` 含 `product.code`。
2. 计算 `request_fingerprint = sha256(规范化 JSON，递归 ksort)`；命中已有调用记录则**幂等重放**：校验商品与指纹（不符 → `REQUEST_DUPLICATED` 409），返回缓存响应，且**重放跳过限流与计费**。
3. 校验 HTTP 方法与商品定义一致（否则 405）；`RequestSchemaValidator` 校验有界 JSON-Schema 子集 + 全局复杂度限制（默认 64 KiB / 100 字段 / 单数组 100 项 / 8 层嵌套）。
4. 三层限流（key+product / product / user+product）→ 定价 → 过滤熔断中的供应商。
5. **预占**（事务 + 唯一键冲突兜底）：`package_first`/`package_only` 先按最早过期套餐预占；`package_only` 无额度 → 402 `PACKAGE_QUOTA_INSUFFICIENT`；`package_first` 回退余额；余额路径 `frozen_balance` 预占，不足 → 402 `INSUFFICIENT_BALANCE`；创建 `pending` 调用日志（HTTP 102 / `PROCESSING`）+ 请求载荷快照。
6. 调用上游：`success` / `failed` / `unknown`（超时）。
   - `failed`：释放预占，记录错误码/耗时/上游交换。
   - `unknown`：保留预占，标记 `pending/UPSTREAM_TIMEOUT/504`，等待补偿或人工。
7. `success` 结算：成本取实际值或路由成本价；`billable=false` 时置售价/手续费为 0 并释放预占（仍记成本）；确认消费/提交预占；记 `platform_profit = 售价 − 成本 − 手续费`；`billable` 时确认分佣；**上游已成功但本地结算异常时绝不释放预占**，改记 `SETTLEMENT_PENDING/pending`。
8. 载荷保存：请求/响应快照 + 上游请求/响应头/体/传输错误，递归脱敏（key/token/secret/身份证/手机号/authorization/cookie 等），响应体按上限截断并保留原始字节数。
9. 响应 `meta` 带 `billing_source`、`customer_type`、`selling_amount`、`idempotent_replay`；错误码 `UPSTREAM_TIMEOUT` / `UPSTREAM_UNAVAILABLE` / `UPSTREAM_CREDENTIAL_INVALID` 映射为中文提示。

### 3.6 计费：定价、钱包、套餐与额度

| 模块 | 关键规则 |
|---|---|
| **计费模式** | `balance_only`（仅余额）、`package_first`（优先最早过期套餐，无可用则扣余额）、`package_only`（仅套餐次数，余额永不兜底） |
| **API Key** | `ak_` + 48 随机字符，明文仅返回一次；`key_hash` sha256（hidden）、`scope` 商品白名单、过期时间、状态 `active/disabled/revoked`（撤销不可逆） |
| **钱包** | `balance` + `frozen_balance`；`adjust`（幂等、扣款后余额不得低于冻结额）、`reserve` / `commitReserved` / `releaseReserved` / `change`，全部 `lockForUpdate` + 事务（3 次重试）+ 幂等后缀；不可变流水 `wallet_ledger`（`recharge/consume/refund/adjust/reserve/release/commit`，带 before/after 余额） |
| **套餐订单** | 钱包购买：幂等键 `package_buy:{uid}:{key}`，事务内建单 → 扣款 → 发放 `UserPackage`；外部支付购买：建 `pending` 单，支付确认后发放；发放时记 `unit_revenue = 实付/次数`、`unit_payment_fee`、到期时间 |
| **额度服务** | `reserve`（最早过期 active 套餐）/ `consume`（末单位用「实付 − 已分摊」补齐六位小数尾差）/ `release`（未过期退回可用，已过期转 `expired_units` 并记 breakage 收入）/ `adjust` / `refundConsumed`；**恒等式** `total = available + reserved + consumed + expired + refunded`，模型 `assertInvariant` + 数据库 CHECK；全部写不可变 `package_quota_ledger` 流水 |
| **调用退款** | 仅 `success` 且未退可退（幂等）；套餐来源退回 `consumed`，余额来源 `change(+售价)`；冲正分佣；`platform_profit = −成本 − 手续费`；触发历史日期统计重算 |
| **整单退款** | 仅 `paid` 且**套餐未使用、未调整过**；回收全部次数、订单置 `refunded`；钱包单直接退款，外部支付单走原路退款 |

### 3.7 支付：原生支付、通知、退款与对账

- **支付能力矩阵**：`PaymentManager` 输出渠道/产品状态，区分 `available`（开关+实现+启用）与 `orderable`（额外要求所需商户凭证齐全），接口**不返回任何凭证值**，只返回缺失项标签。
  - 已实现：支付宝 `native`（当面付二维码）、支付宝 `page`（电脑网站支付）、微信 `native`。
  - 未实现：`alipay.wap`、`wechat.h5/jsapi/app`。
- **下单**：充值与套餐购买均支持「钱包余额 / 在线支付 / 演示支付（仅本地）」；金额经 `PaymentAmount::toFen` 严格校验（>0、**精确到分**、拒绝小数分/溢出/浮点）；创建业务单 + `PaymentAttempt`，`alipay.page` 返回 HTML 表单，其余返回二维码 URL；订单 10 分钟过期，`next_query_at` 30 秒。
- **结算**：渠道 SDK 解析验签 → 查单 → 严格校验 `out_trade_no` / `channel` / `amount(bccomp 6 位)` / `provider_trade_no` 必填且全局唯一 → 状态机白名单 → 充值入账或发放套餐；重复回调幂等；`notification_id/digest` 防重放。支付宝返回纯文本 `success`，微信返回 JSON。
- **旧版签名桥**：`POST /api/payment/callback/{channel}`，HMAC-SHA256 + 时间戳容差 300s，仅用于迁移，生产建议关闭。
- **主动查单对账**：`apizes:reconcile-payments`（每分钟）认领 `creating/pending/settlement_pending` 且到期的单，查询渠道、过期未支付则关单、再结算；异常指数退避（15s 起，上限 300s）。
- **退款状态机**：`created → processing → succeeded/failed/closed/local_settlement_failed`；充值退款**先冻结钱包余额**（防用户花掉），渠道成功后再提交扣回，失败释放预占；套餐退款要求套餐未使用；渠道成功但本地冲正失败时 5 分钟后重试。
- **退款对账**：`apizes:reconcile-payment-refunds` 每分钟查单并按结果确认/标记失败/指数退避（30·2ⁿ，上限 600s）。

### 3.8 分销佣金与提现

- **一级分销**：`user_referrals` 记录推荐关系（level=1）；佣金仅对 `customer_type=retail` 且 `status=success` 的调用生成，**套餐购买本身不产生分佣**。
- **计佣**：`base = 售价 − 上游成本 − 支付手续费`，需 >0 且达规则 `min_amount`；`amount = base × rate`（默认 0.2）；佣金状态 `frozen`，7 天后由 `apizes:release-commissions` 转 `available`；唯一约束防重复；调用退款时生成**负数冲正流水**（未结算原单置 `cancelled`）。
- **提现申请**：申请金额**必须等于当前全部可提现且未被占用的佣金之和**；创建 `WD...` 单，收款账号脱敏（前 2 \*\*\*\* 后 2），佣金置 `applied`。
- **财务审核**：`approved` / `rejected`（佣金退回 `available` 并删明细）/ `paid`（必填且全局唯一的 `external_trade_no`，佣金置 `settled`）。

### 3.9 调用记录、日志与归档

- **用户侧**：列表支持时间范围/商品/请求 ID/状态过滤 + 游标分页；详情走**白名单字段**，只给平台级请求/响应快照，绝不泄露供应商、成本、凭证、路由。
- **管理侧**：详情额外可见完整上游交换（请求/响应头、体、大小、是否 JSON、传输错误、截断标记）。
- **审计日志**：`AuditService` 记录操作者/动作/对象/`request_id`/IP/before-after 快照；`sanitizeSnapshot` 递归剔除 20+ 类敏感键；支持无登录主体审计（注册失败、CLI 建超管）。审计写失败会导致整个业务事务回滚。
- **冷热分离归档**：`apizes:archive-payloads`（每天 03:15）把超过保留期（默认 30 天）的 `ApiCallPayload` 按日期写成 **gzip level 9 的 NDJSON**，每行带 `archive_checksum`，元数据记入 `PayloadArchiveBatch`（数量、压缩前后字节、校验值、ID 范围、磁盘/路径）；原子写入（临时文件 + `move`，兼容 S3）、失败回滚删除文件；清空热表大字段并置 `details_status='archived'`；详情接口按归档路径补读并校验 checksum；切换存储盘后历史详情仍从原磁盘读取。
- **日汇总**：4 张聚合表（`api_call_daily_stats` / `api_provider_daily_stats` / `api_package_daily_stats` / `api_user_daily_stats`），按半开区间 `[start, end)` 聚合，p95 用窗口函数；退款/套餐退款/pending 补偿后按历史日期重算（分布式锁 + `ShouldBeUnique` 任务）。

### 3.10 运营后台

| 模块 | 功能 |
|---|---|
| **运营概览** | 7/30 天趋势；当日调用/销售额/毛利/成功率、待审提现、异常供应商、套餐售出与消耗、额度失效收入；供应商健康与 p95；近 8 条失败调用；套餐运营表 |
| **商品/分类/套餐管理** | 完整 CRUD、渠道价、发布检查（5 项）、可视化 Schema 编辑器 |
| **供应商/凭证/路由** | 见 §3.4；凭证脱敏、路由校验预览 |
| **用户运营** | 用户列表（关键词/状态/角色过滤 + 统计）、详情（钱包/调用/消费/密钥/套餐 + 权限摘要 + 最近流水与操作时间线）、冻结/启用、调余额（幂等键、扣减不得低于冻结额）、角色分配 |
| **实名审核** | 仅看脱敏信息；待审核行通过/驳回（驳回原因必填） |
| **调用监控** | 含用户 ID/成本/毛利列、上游原始响应、调用退款 |
| **订单与财务操作** | 套餐订单确认支付（**仅 demo 模式**，生产必须走回调）、整单退款、用户套餐额度调整、充值订单退款、佣金流水、提现审核、额度流水、审计日志 |
| **RBAC 管理** | 角色/权限 CRUD、按资源分组、系统对象保护、委托边界、启停 |
| **归档监控** | 热数据/已归档/批次数/实际存储大小、压缩节省比例、最近文件磁盘与路径、条件告警 |

### 3.11 系统配置中心

- 约 75 项运行时配置，分 7 组：**基础设置、存储设置、支付设置、网关设置、推广设置、邮件设置、短信设置**；数据库配置优先、敏感值 `Crypt` 加密且只回显 `configured` 状态、批量更新事务原子、热应用到 Laravel Config。
- **集成探针**：
  - 存储：校验 S3 配置（生产强制 HTTPS、prefix 防路径穿越）→ 真实写/读/清理探测。
  - 支付：校验凭证结构（PEM/Base64、微信 `api_v3_key` 32 字节、平台证书 `openssl_x509_read`），**不创建真实交易**。
  - 短信：默认 `dry_run=true` 只做干运行校验，可选真实发送；审计不记手机号/验证码/凭证/请求体；双限流 3/600s。
- **支付授权矩阵**：三层开关（平台 / 渠道 / 产品），逐产品显示所需凭证与状态（可下单 / 未授权 / 凭证待完善 / 渠道未启用 / 暂未接入）。
- **公开站点配置** `/api/site-config`：站点名、ICP 备案号、logo、客服邮箱/电话（前端品牌区与登录页动态注入）。

### 3.12 运维监控与定时任务

- `GET /api/health`：检查数据库（`SELECT 1`）、Redis（仅在用到时裸 TCP PING）、Scheduler / Queue Worker 心跳（新鲜度默认 180s）；任一非 `ok/disabled` → `HEALTH_DEGRADED` 503。
- **Scheduler**（全部 `withoutOverlapping()`）：

| 频率 | 命令 | 作用 |
|---|---|---|
| 每分钟 | `apizes:runtime-heartbeat` | 写调度器心跳、派发队列 Worker 心跳 |
| 每分钟 | `apizes:reconcile-pending` | 补偿超时 pending 调用（未知结果保留待人工，其余释放预占） |
| 每分钟 | `apizes:reconcile-payments` | 派发支付单查单任务 |
| 每分钟 | `apizes:reconcile-payment-refunds` | 派发退款单查单任务 |
| 每小时 | `apizes:expire-packages` | 到期套餐可用次数转过期、末单位补尾差 |
| 每小时 | `apizes:release-commissions` | 冻结佣金转可提现 |
| 每小时 | `apizes:aggregate-daily` | 当日日汇总重算 |
| 每天 03:15 | `apizes:archive-payloads` | 归档过期调用详情 |

- 手动命令：`apizes:create-super-admin`（交互式随机强密码、不覆盖已有账号）、`apizes:check-config --environment=production`（生产安全门禁，见 §8）。

---

## 4. 前端功能与页面清单

### 4.1 架构说明

`frontend/src/main.ts` 只挂载 **platform** 体系：`createApp(App)` → 全局注册约 65 个按需引入的 Arco 图标 → `app.use(pinia)`（platform/store）→ `app.use(router)`（platform/router）。`App.vue` 仅为写死中文语言包的 `<a-config-provider><router-view/></a-config-provider>`。

历史上本仓库曾包含一整套 Arco Design Pro 模板脚手架（`src/router/*`、`src/store/*`、`src/api/*`、`src/views/*` demo 页、`src/locale/*`、`src/hooks/*`、`src/directive/*`、`src/mock/*` 等），但它从未被 `main.ts` 或 `tsconfig.json` 引用，属于死代码，**已于 2026-11-06 清理删除**。目前 `src/` 下仅保留真实运行所需内容：`main.ts`、`App.vue`、`env.d.ts`、`assets/logo.png`、`components/chart/index.vue`（运营概览 ECharts 封装，内部注册 `platform/utils/chart-runtime.ts`）与 `platform/`。平台全部文案为组件内硬编码简体中文，不使用 vue-i18n。

### 4.2 HTTP 与全局状态

- `platform/api/client.ts`：axios `baseURL = VITE_API_BASE_URL || '/api'`、`withCredentials: true`、`withXSRFToken: true`；非 GET 请求前单例预取 `/sanctum/csrf-cookie`；响应自动解包 `data.data`；**419 CSRF 过期自动重试一次**；401 且不在登录页则整页跳 `/login`。
- `platform/store/index.ts`：Pinia `useAuthStore` 只在内存保存 `user`（无 Token、无 localStorage 持久化）；`restore()` → `GET /me` 幂等恢复；`login` / `logout`。
- 路由守卫 3 层：`public` 放行 → `restore()` → `permission` / `permissionsAny` 校验（所有 `/admin` 额外要求 `admin.console.access`），失败提示并跳 `/dashboard`。

### 4.3 路由与页面

**游客（public）**

| 路径 | 页面 | 功能 |
|---|---|---|
| `/login` | LoginView | 左右分栏品牌登录；账号+密码；找回密码弹窗（防枚举提示）；管理员默认落 `/admin/overview` |
| `/register` | RegisterView | 邮箱/手机号注册切换、发送验证码（60s 倒计时）、强密码校验、推广码（支持 `?ref=` 预填）、短信/邮件未配置专用提示 |
| `/reset-password` | ResetPasswordView | 邮件重置落地页，无 `?token=` 时禁用；强密码校验 |

**普通用户**

| 路径 | 页面 | 功能 |
|---|---|---|
| `/dashboard` | DashboardView | 问候语 + 5 张指标卡（余额/可用额度/今日调用/今日消费/成功率）、智能提示条、近 7 日趋势、调用健康圆环、接入资源、常用操作、最近调用 |
| `/market` | MarketView | 分类导航、关键词/计费模式/推荐筛选、商品卡片（方法+路径、标签、最低单价、套餐数）、在线调试/查看详情入口 |
| `/market/products/:id` | ProductDetailView | 5 Tab：产品介绍 / 在线调试 / 接口文档（Schema 生成参数表）/ 调用示例 / 套餐价格；「购买推荐套餐」 |
| `/my-packages` | MyPackagesView | 套餐额度进度、预占/已消耗/到期/状态，说明「按最早到期扣减、过期不退」 |
| `/api-keys` | ApiKeysView | 创建（一次性明文 + 复制）、商品范围、到期时间、启用/停用/编辑/撤销（二次确认） |
| `/wallet` | WalletView | 余额/冻结余额；钱包流水、套餐订单、充值订单三 Tab；充值弹窗（演示支付 / 在线支付产品）→ 二维码弹窗 |
| `/calls` | CallsView | 调用记录筛选 + 游标分页「加载更多」；详情抽屉（平台请求/响应，归档提示） |
| `/referral` | ReferralView | 推广码与链接复制、5 项佣金指标、佣金明细/直属用户/提现历史、申请提现（金额=全部可提现、方式、账户） |
| `/account` | AccountCenterView | 3 Tab：个人中心 / 安全设置（改密、实名认证、会话列表与撤销）/ 日志记录（最近 50 条） |
| `/developer-docs` | DeveloperDocsView | 8 章图文对接文档（密钥、请求头、响应信封、错误码表、cURL/JS/PHP/Python 示例生成、上线检查、接口明细），左侧目录 + `IntersectionObserver` 高亮 |
| `/products`、`/packages` | — | 兼容重定向到 `/market` |

> `/products`、`/packages` 为兼容重定向到 `/market`；历史上未挂载的 `CatalogView.vue` 已在清理时删除。

**管理员**（需 `admin.console.access` + 页面权限）

| 路径 | 页面 | 功能 |
|---|---|---|
| `/admin/overview` | AdminDashboardView | 7/30 天指标、两张 ECharts 图、供应商状态、最近失败调用、套餐运营 |
| `/admin/products` | ProductManagementView | 商品列表筛选 + 分类管理抽屉（图标/颜色/排序） |
| `/admin/products/new`、`/:id/edit` | ProductEditorView | 6 Tab 编辑工作台：基础商品 / 价格与套餐 / 使用教程 / 平台调用（Schema 可视化）/ 上游路由入口 / 发布检查；离开未保存拦截 |
| `/admin/packages` | AdminResourceView | 套餐定义 / 套餐订单 / 用户套餐 / 额度流水，含确认支付、整单退款、额度调整 |
| `/admin/providers` | ProviderManagementView | 供应商 / 访问凭证 / 商品路由三 Tab；可视化协议配置 + 校验并预览 |
| `/admin/users` | UserManagementView | 用户列表、详情抽屉、调余额（幂等）、权限抽屉（防自冻结/至少一角色） |
| `/admin/identity-verifications` | IdentityReviewView | 脱敏实名审核，通过/驳回（原因必填） |
| `/admin/calls` | AdminCallsView | 调用监控（成本/毛利列）、4 Tab 详情含上游原始响应、调用退款 |
| `/admin/finance` | AdminResourceView | 提现审核（标记已打款）、佣金流水、充值订单及退款 |
| `/admin/access` | AccessManagementView | 角色配置 / 权限资源双 Tab，CRUD + 按分组勾选权限 |
| `/admin/archive` | ArchiveManagementView | 归档只读监控（4 指标 + 描述列表 + 条件告警） |
| `/admin/settings[/:section]`、`/admin/settings/payment/:channel` | SystemSettingsView | 系统配置中心（最大页）：概览、7 分组、逐项控件与单项/批量保存、存储/短信/支付探针、支付授权矩阵 |

**AppShell 布局**：左侧 224px 可折叠菜单（总览 / API 消费 8 项 / 运营管理 11 项，按权限双重过滤）；品牌区动态 logo 与站点名；底部运行时状态点与 ICP 备案链接；顶栏移动端抽屉菜单、标题、服务状态 Popover（数据库/Redis/调度/队列四行）、用户菜单（个人中心/安全设置/日志记录/退出）；主题为 IBM Carbon 风蓝色变量（含暗色覆盖），站点信息由 `/site-config` 注入。

### 4.4 共享组件与工具

| 组件 | 功能 |
|---|---|
| `ApiDebugPanel` | 在线调试控制台：密钥按 scope 过滤、参数表单/JSON 双模式、填充示例、真实调用（明确提示会扣费）、响应与计费结果、调试历史、4 语言代码示例 |
| `JsonCodeEditor` | 带有效性标签与「格式化」的 JSON 对象编辑器 |
| `SchemaFieldEditor` | JSON Schema ↔ 7 列表格可视化编辑（字段名/显示名/类型/必填/示例/说明/删除） |
| `PackagePurchaseModal` | 购买数量 1–100、余额/在线支付方式、BigInt 精确合计；外部支付拉起二维码弹窗 |
| `PaymentQrModal` | 二维码（`qr`）或支付宝收银台 HTML（`html`，`popup.opener=null`）展示；`usePaymentPolling` 每 3 秒查单，终态防重 emit `paid` |

**composables**：`use-site-runtime`（站点配置 + 健康状态）、`use-payment-capabilities`（支付能力→可下单产品）、`use-payment-polling`（3 秒轮询）。

**utils**（各司其职）：`permissions`（守卫判定）、`billing`（六位定点金额、BigInt 乘法）、`labels`（100+ 业务码中文映射与统一列格式化）、`market`（分类对比度校正、套餐折算单价、全量分页拉取）、`provider-config` / `product-config`（可视化配置与 Schema 互转）、`admin-forms` / `admin-operations`（错误码中文、操作 URL）、`auth-contact`、`password-policy`、`payment`、`runtime-status`、`debug-console`（调试表单与 4 语言代码生成）、`chart-runtime`（ECharts 按需注册）。

---

## 5. 后端 API 清单

`openapi.yaml` 为 OpenAPI 3.0.3 契约，90 个路径 / 113 个操作，5 个 tag（Auth 9 / Console 33 / Admin 60 / Gateway 5 / Operations 6），3 种安全方案（`consoleSession` Cookie、`consoleBearer` 兼容、`apiKey` 网关）。`/docs` 提供中文可视化 Swagger UI；`/docs/openapi.yaml` 浏览器自动跳回 `/docs`，`?download=1` 才下载原始契约。

| 分组 | 主要端点 |
|---|---|
| **认证**（公开） | `GET /auth/security-policy`、`POST /auth/verification-codes`、`POST /auth/register`、`POST /auth/login`、`POST /auth/forgot-password`、`POST /auth/reset-password`、`GET /sanctum/csrf-cookie` |
| **会话/账户** | `GET /me`、`POST /auth/logout`、`GET /account`、`GET /account/security`、`PUT /account/profile`、`PUT /account/password`、`POST /account/identity`、`DELETE /account/sessions/{id}`、`POST /account/sessions/revoke-others` |
| **用户控制台** `/console/v1` | `dashboard`、`market/categories`、`payment-capabilities`、`products[/:id]`、`products/:id/debug`、`products/:id/debug-history`、`packages`、`user-packages`、`package-orders[/external]`、`wallet`、`recharges[/external]`、`payments/:id`、`api-keys`、`calls[/:id]`、`referral`、`payout-requests` |
| **管理后台** `/admin/v1` | `dashboard`、`products[/:id]`、`product-options`、`categories`、`packages[/:id]`、`providers`、`provider-credentials[/:id]`、`provider-options`、`routes[/validate]`、`roles`、`users[/:id][/wallet-adjustments]`、`identity-verifications/:id/review`、`calls[/:id][/refund]`、`package-orders/:id/confirm|refund`、`user-packages/:id/adjust`、`quota-ledger`、`commissions`、`payouts[/:id/review]`、`recharge-orders[/:id/refund]`、`audits`、`access/roles`、`access/permissions`、`archive/status`、`settings[/:key]`、`settings/tests/storage|payment/{channel}|sms` |
| **公开/运维** | `GET /site-config`、`GET /health` |
| **支付通知** | `POST /payment/callback/{alipay\|wechat}`（旧桥）、`POST /payment/notify/{channel}`、`POST /payment/notify/{channel}/refund` |
| **下游网关** | `GET/POST/PUT/PATCH/DELETE /v1/{path}` → `api.key` 中间件 → 统一网关 |

---

## 6. 数据模型

`database.sql` 为全新建库基线，共 **41 张 `CREATE TABLE`**（含 `migrations`；全部字段/表带中文注释，MySQL 8.0 / InnoDB / utf8mb4_unicode_ci）。另有 30 余个增量迁移在 `backend/database/migrations/`。`jobs` / `failed_jobs` / `job_batches` 由安装器用 `artisan queue:table` 等补齐。

| 域 | 表 |
|---|---|
| 用户与认证 | `users`、`sessions`、`password_reset_tokens`、`personal_access_tokens`、`auth_verification_codes`、`user_identity_verifications` |
| RBAC 与审计 | `roles`、`permissions`、`user_roles`、`role_permissions`、`audit_logs` |
| 商品与供应商 | `api_categories`、`api_products`、`api_product_prices`、`api_packages`、`providers`、`provider_credentials`、`api_product_providers`、`api_keys` |
| 钱包与订单 | `wallets`、`wallet_ledger`、`recharge_orders`、`package_orders`、`user_packages`、`package_quota_ledger` |
| 支付 | `payment_attempts`、`payment_refunds` |
| 调用与归档 | `api_call_logs`、`api_call_payloads`、`payload_archive_batches` |
| 汇总报表 | `api_call_daily_stats`、`api_provider_daily_stats`、`api_package_daily_stats`、`api_user_daily_stats` |
| 分销 | `user_referrals`、`commission_rules`、`commission_ledger`、`payout_requests`、`payout_request_items` |
| 配置 | `system_settings` |

**关键状态字段**

| 实体 | 状态 |
|---|---|
| 用户 | `active / frozen / closed` |
| 商品 / 套餐 / 分类 | `draft / active / inactive` |
| API Key | `active / disabled / revoked`（撤销不可逆） |
| 调用日志 | `pending / success / failed / refunded`，`details_status: none/hot/archived`，`billing_source: balance/package` |
| 充值/套餐订单 | `pending / paid / closed / refunded` |
| 支付单 | `creating / pending / settlement_pending / paid / closed / failed`（CHECK 约束） |
| 退款单 | `created / processing / local_settlement_failed / succeeded / failed / closed` |
| 用户套餐 | `active / exhausted / expired / refunded`（含 CHECK 恒等式） |
| 佣金 | `frozen / available / applied / settled / cancelled` |
| 提现单 | `pending / approved / rejected / paid / failed` |
| 实名认证 | `pending / approved / rejected` |
| 供应商健康 | `unknown / healthy / unhealthy` |

---

## 7. 核心业务规则与状态机

1. **计费模式**：`balance_only` / `package_first`（最早过期套餐优先，无可用扣余额）/ `package_only`（余额永不兜底）。
2. **预占-提交-释放**：余额用 `frozen_balance`、套餐用 `reserved_units` 先预占；成功才提交扣费与分佣；明确业务失败释放预占；**结果未知（超时）保留预占**并标记 `pending`，等待 `apizes:reconcile-pending` 或人工；`SETTLEMENT_PENDING` 表示上游成功但本地结算失败，绝不误释放。
3. **统一幂等**：网关 `(user_id, api_key_id, idempotency_key)` 唯一 + `request_fingerprint`（递归 ksort 的 SHA-256）防复用；重放跳过限流与计费并回放缓存响应；订单/钱包/额度流水均以唯一 `idempotency_key`（含 `:reserve/:commit/:release` 后缀）保证补偿可重入。
4. **套餐恒等式**：`total = available + reserved + consumed + expired + refunded`；末单位用「实付 − 已分摊」补齐六位小数尾差；到期未用次数记为 breakage 收入，不产生佣金。
5. **退款条件**：调用退款仅 `success` 且未退；套餐整单退款仅未使用未调整；外部支付退款仅 `paid` 且套餐未用；充值原路退款先冻结余额再请求渠道。
6. **金额安全**：一律 `DECIMAL(20,6)` + BCMath，前端 BigInt 六位定点；支付渠道金额 `PaymentAmount::toFen` 精确到分，拒绝小数分、0、溢出、浮点。
7. **支付结算校验链**：`out_trade_no` / `channel` / `amount`(bccomp 6 位) / `provider_trade_no` 必填且全局唯一 / 状态机白名单；重复回调幂等；`notification_id/digest` 防重放。
8. **一致性补偿**：退款、套餐退款、pending 补偿后按历史日期派发 `RebuildDailyStats` 重算聚合；所有资金/额度操作用事务 + `lockForUpdate`（消费 3 次重试）+ 分布式锁。
9. **对外隔离**：用户侧调用详情用白名单字段，管理员才见完整上游交换；`PaymentAttempt` 隐藏 `pay_url`；支付能力接口不返回任何凭证值；上游快照、路由预览、审计快照全部递归脱敏。

---

## 8. 安全设计

| 类别 | 措施 |
|---|---|
| 凭证存储 | API Key 仅存 sha256；供应商凭证、系统敏感配置、实名信息全部 `Crypt` 加密；后台只回显配置状态/键名 |
| 会话 | Sanctum SPA HttpOnly 数据库会话 + CSRF Cookie + Secure/HttpOnly/SameSite；改密撤销全部会话与 Token；会话公开 ID 为 HMAC |
| 后台准入 | 强制 `admin.console.access` 动态权限 + 浏览器登录会话；长期 Bearer Token 无法访问后台 |
| 密码 | 12–128 位强密码；登录/注册/找回/重置/短信测试独立限流并返回中文错误与 `Retry-After` |
| 上游防护 | SSRF（URL 结构 + DNS A/AAAA 公网校验 + 禁重定向 + 内网/元数据拒绝）、凭证头白名单、请求体复杂度上限、限流四层、熔断半开探测 |
| 注入与越权 | RBAC 防委托/防提权/系统对象保护；参数绑定；`StoragePrefix` 防对象存储路径穿越；支付通知身份与签名校验 |
| 审计与脱敏 | 全链路 `request_id`；审计/快照/预览递归脱敏；审计写失败回滚业务事务 |
| 生产门禁 | `php artisan apizes:check-config --environment=production` fail-closed：要求 `APP_DEBUG=false`、HTTPS、禁用 demo/bridge/mock/demo_seed、配置 `callback_secret`、`APP_KEY base64:`、Session secure/database/encrypt/http_only、Redis 缓存与队列、心跳有效、密码 ≥12、显式 HTTPS CORS 与 Sanctum stateful 域名 |

---

## 9. 配置体系

三层：`config/apizes.php`（代码默认值 + env）→ `.env`（部署环境）→ `system_settings` 表（后台运行时，优先级最高，敏感值加密，5 分钟缓存，热写入 Laravel Config）。

`config/apizes.php` 主要分组：

| 分组 | 控制内容（节选） |
|---|---|
| 顶层 | `demo_seed_enabled`（仅 local/testing 允许演示数据）、`api_key_last_used_throttle_seconds` |
| `payments` | 总开关、`bridge_enabled`、连接/请求超时、订单过期 10 分钟、默认渠道、`demo_enabled`、`callback_secret`、时间戳容差、支付产品矩阵、支付宝/微信商户凭证 |
| `referral` | 开关、层级(1)、费率(0.2)、结算天数(7)、最低提现(10) |
| `providers` | `mock_enabled`、`ca_bundle`（TLS CA 自动探测） |
| `sms` | 服务商、endpoint、region、密钥、签名、模板、自定义 HTTP 方法/头/查询/体 |
| `storage` | 对象存储厂商、归档前缀 |
| `health` | 心跳开关、新鲜度 180s、TTL 900s |
| `security` | 注册验证码、验证码 TTL/冷却/尝试次数、密码 12–128 |
| `limits` | 登录/注册/找回/重置/验证码/短信测试 + 网关四层（用户 600、Key 300、商品 1200、供应商 1800 次/分钟） |
| `circuit` | 失败阈值 3、熔断 60s、窗口 60s |
| 运维 | 统计锁、归档保留 30 天 / 批次 500 / 磁盘 |
| `payload_limits` | 请求体 65536 字节、100 字段、100 数组项、8 层嵌套；`response_bytes=0` 表示完整保留上游响应 |

> 已知实现边界：`referral.settlement_days` 与 `referral.min_payout_amount` 虽在配置中定义，但 `CommissionService` 冻结期为硬编码 7 天、`PayoutService` 要求「申请金额 == 全部可提现佣金」，这两项配置当前未被消费。`payments.callback_url` 同样只在系统设置中登记，未被支付流程读取。

---

## 10. 部署、安装、发布与运维

### 10.1 本地开发

```bash
./scripts/init-database.sh                       # 建本地 MySQL/Redis + 导入 database.sql
cd backend && php artisan migrate --force        # 补齐基线之后的增量迁移与队列表（全新克隆必须执行）
php artisan db:seed                              # 初始化配置与（仅 local/testing）演示数据
cd .. && ./scripts/dev.sh                        # 并行起 API/队列/调度/前端
```

| 服务 | 地址 |
|---|---|
| 前端控制台 | `http://127.0.0.1:5173` |
| 后端 API | `http://127.0.0.1:8000/api` |
| 健康检查 | `http://127.0.0.1:8000/api/health` |
| API 文档 | `http://127.0.0.1:8000/docs` |
| 本地 MySQL / Redis | `127.0.0.1:3307` / `6380`（数据在 `runtime/`，清理脚本绝不触碰） |

全新克隆的完整首次步骤（安装依赖、生成 `.env`）见 `README.md`「本地开发」。本地脚本按「环境变量 → EServer 默认安装位置 → PATH」查找 `php` / `mysqld` / `mysql` / `redis-server`（可用 `PHP_BIN`、`MYSQL_BIN` 等指定），`runtime/mysql.cnf`、`runtime/redis.conf` 缺失时自动生成。

演示数据仅在 `APP_ENV=local|testing` 且 `APIZES_DEMO_SEED_ENABLED=true` 时创建；生产用 `php artisan apizes:create-super-admin <username> <email>` 创建独立的随机强密码超管。

### 10.2 生产安装（三种方式）

1. **CLI 一键安装（推荐）**：`sudo bash install.sh --domain <域名> --admin-email <邮箱>`（隐藏输入密码）。自动建库用户、导入基线、补齐队列表、生成 600 权限 `.env`（随机 `APP_KEY` / `callback_secret`）、迁移、Seeder、创建超管、写 Nginx / Supervisor(`apizes-queue`) / cron(`apizes-scheduler`)，最后跑生产门禁；**拒绝覆盖已有 `.env` 或非空数据库**。支持 `--non-interactive` 与 `--skip-*`。
2. **网页安装向导**：临时把站点根目录指向安装包后访问 `/install`，填站点/DB/Redis/管理员（密码 ≥14 位），完成后切换运行目录到 `frontend/dist` 并配置 PHP-FPM 转发；`installer/.installed` 自动锁定入口。
3. **手动部署**：`composer install --no-dev` → `.env` → 导入去掉 `CREATE DATABASE/USE` 的 `database.sql` → `migrate --force` / `db:seed --force` / `storage:link` / 缓存 → `apizes:create-super-admin`。

### 10.3 生产运行基线

- 同域 HTTPS：Nginx `root` 指向 `frontend/dist`，`/api`、`/sanctum/csrf-cookie`、`/docs`、`/up` 转发到 `backend/public/index.php`（PHP 8.2 FPM），SPA `try_files ... /index.html`；显式 `deny` 敏感路径与 `/install`。
- 常驻进程：Supervisor `apizes-queue`（`queue:work redis --tries=3 --timeout=120 --max-time=3600`）+ `apizes-scheduler`（cron 每分钟 `schedule:run` 或 `schedule:work`）。
- 必须：Redis 缓存与队列、数据库会话 + Secure/HttpOnly Cookie、显式 CORS + Sanctum stateful 域名、关闭 demo/bridge/mock、运行心跳常驻。
- 后台首次配置顺序：基础 → 邮件 → 短信 → 存储 → 支付 → 网关 → 推广 → 供应渠道 → 接口市场 → 在线调试验收。

### 10.4 版本发布与升级

```bash
bash scripts/build-release.sh --version 20260906-160000
```

一次构建前端，在同一 `version/<版本>/` 生成**完整安装包** `apizes-bt-installer-<版本>.tar.gz`（仅空库）、**更新包** `apizes-update-<版本>.tar.gz`、`SHA256SUMS`、`RELEASE_NOTES.md`。版本号为可排序 UTC 时间戳，目录不可覆盖，至少保留最近 8 个版本，**不生成 `latest` 别名**。

- 新站点用完整包；已运行站点只用更新包：先 `verify-update-package.sh` 校验（拒绝路径穿越/符号链接/凭据/数据库基线），再 `apply-update-package.sh --apply`（默认 dry-run），按 `docs/UPDATE.md` 备份 → `artisan down` → `migrate --force` → 重建缓存 → 前端写 `frontend/releases/<版本>` 后原子切 `frontend/dist` → `artisan up` → 重启队列 → 记录心跳。
- **红线**：`database.sql` 只用于空库；不覆盖 `.env`、`storage`、vendor、账务数据、用户上传；`APP_KEY` 不随意轮换（会使已加密凭证失效）；禁止用 `reset-database.sh` / `DROP DATABASE` 升级。
- 验收：`curl /api/health`、`/login`、`/docs`、`apizes:check-config --environment=production`、`supervisorctl status apizes-queue`。

### 10.5 脚本清单（11 个 + 1 个共用库）

| 脚本 | 用途 |
|---|---|
| `dev.sh` | 本地一键并行启动 API / 队列 / 调度 / 前端 |
| `init-database.sh` | 初始化本地 MySQL(3307) 并导入 `apizes` 与 `apizes_test` 两库 |
| `start-services.sh` | 启动本地 MySQL / Redis 并探活 |
| `reset-database.sh` | 本地/测试重建数据库（**严禁生产**） |
| `build-bt-package.sh` | 构建宝塔完整安装包 |
| `build-update-package.sh` | 构建版本化更新包 + `UPDATE_MANIFEST` + `SHA256SUMS` |
| `build-release.sh` | 一次生成完整包 + 更新包 + 校验值 + 发布说明（含 smoke check） |
| `verify-update-package.sh` | 更新包路径/清单/哈希安全校验 |
| `publish-update-package.sh` | 发布到服务器版本仓库（默认 dry-run，`--execute` 才写） |
| `apply-update-package.sh` | 在生产应用目录应用更新（默认 dry-run，`--apply` 才执行） |
| `cleanup-workspace.sh` | 工作区垃圾清理（默认 dry-run，白名单保护运行数据） |
| `lib/local-env.sh` | 本地脚本共用：定位 PHP / MySQL / Redis 二进制，缺失时生成 `runtime/` 下的 MySQL(3307)、Redis(6380) 配置；本身不是可执行脚本 |

### 10.6 常用命令

```bash
# 后端测试
cd backend && php artisan test
# 前端测试 / 类型 / lint / 构建
cd frontend && pnpm test && pnpm type:check && pnpm exec eslint 'src/platform/**/*.{ts,vue}' && pnpm build
# 运维
php artisan apizes:runtime-heartbeat
php artisan apizes:reconcile-pending --minutes=10 --limit=200
php artisan apizes:reconcile-payments --limit=200
php artisan apizes:reconcile-payment-refunds --limit=200
php artisan apizes:aggregate-daily
php artisan apizes:archive-payloads --limit=500
php artisan apizes:check-config --environment=production
```

日志：`backend/storage/logs/{laravel,queue-worker,scheduler}.log`。

---

## 11. 测试与文档体系

**后端测试**（`backend/tests/Feature/` 34 个 + `Unit/` 7 个），按域覆盖：认证流程与限流、手机号/邮箱验证码、账户中心与实名、RBAC 委托与防提权、管理后台仅限浏览器会话、市场与目录、网关核心（计费/幂等/熔断/SSRF/Schema/调试/故障转移）、计费服务与额度恒等式、原生支付下单/通知/退款/对账、支付回调签名、提现、系统设置与探针、归档、统计命令、运行心跳、短信 Provider、文档端点、CORS、Seeder 目录等。`PlatformTestCase` 为共用基类。

**前端测试**（Vitest，39 个测试文件，位于 `src/platform/**/*.test.ts` 与 `config/vite-proxy.test.ts`）：布局、导航文案、认证安全、注册验证、市场/仪表盘/账户中心/商品编辑器/供应商表单布局、支付弹窗、Schema/JSON 编辑器、权限/计费/标签/调试控制台/密码策略/运行状态等工具函数。

**仓库文档**：

| 文件 | 内容 |
|---|---|
| `README.md` | 项目总览：技术栈徽章、界面预览、核心功能、API 接入、技术架构、快速开始、配置、开发指南、文档导航 |
| `docs/FUNCTIONAL_OVERVIEW.md` | 本文：基于源码整理的完整功能文档 |
| `docs/PRD.md` / `docs/TDD.md` | 产品需求 v0.3 / 技术设计 v0.3（目标、角色、数据模型、网关流程、账务原则、部署约定） |
| `docs/DEPLOYMENT.md` | 部署手册（17 节）：环境准备、三种安装方式、Nginx、生产 `.env`、队列/Scheduler、安全加固、第三方配置、上线验收、运维、排障 |
| `docs/UPDATE.md` | 发布与升级手册：打包、发布、备份、升级、回滚、保留策略、开发机工作区清理 |
| `openapi.yaml` | 机器可读接口契约（90 路径 / 113 操作） |
| `installer/README.md` | CLI 安装器参数与故障处理（随安装包分发） |
| `version/README.md` | 版本快照与发行物规则 |
| `LICENSE` | 本项目采用的 MIT 许可证全文 |
| `THIRD_PARTY_NOTICES.md` | 第三方来源与许可声明（源自 Arco Design Pro 模板与 Laravel 骨架的文件） |

---

## 12. 当前交付边界与待接入事项

**已完成（PC 桌面端为主）**：统一商品中心、套餐计费、密钥管理、调用监控、供应渠道可视化配置、动态 RBAC、推广结算、充值/调用/套餐退款、详情归档、系统配置中心、原生支付（支付宝 Native/Page、微信 Native）、SPA Cookie 会话、在线调试、SSRF 防护与生产配置门禁。

**按 `docs/DEPLOYMENT.md` 仍需在生产侧完成**：

1. 真实支付渠道的商户沙箱/正式环境验收（真实通知、查单、关单、退款全流程），并关闭演示支付与 HMAC 桥。
2. 真实上游供应商凭证与签名配置，替换 Mock 上游；配合出站防火墙防 DNS rebinding。
3. 对象存储（COS/OSS/S3/MinIO）接入与归档读通验证。
4. 合法实名核验数据源接入（当前实名仅平台内部资料 + 人工审核），并完成告知、授权、留存与删除策略。
5. 邮件 SMTP / 短信服务商真实投递配置（支持干运行校验，不产生真实费用）。
6. 生产合规流程、支付与退款对账例行化、监控告警接入。

**其他说明**：

- `referral.settlement_days`、`referral.min_payout_amount`、`payments.callback_url` 配置项当前未被业务逻辑消费（见 §9）。
- 动态验证码（TOTP 双重验证）已于 2026-12-17 整体移除：后端服务与中间件、路由、数据列、OpenAPI 契约、前端页面与状态、测试和文档均已删除；管理后台现由「登录 + `admin.console.access` 权限 + 仅限浏览器登录会话」保护。
- `frontend/src` 中的 Arco Design Pro 模板脚手架与未挂载的 `CatalogView.vue` 已于 2026-11-06 清理删除；`src/` 现仅保留 `main.ts`、`App.vue`、`env.d.ts`、`assets/`、`components/chart/` 与 `platform/`。
- 源码由 git 管理并公开在 `https://github.com/Yue-Zeyi/apizes`；`runtime/`、`backend/vendor/`、`frontend/node_modules/`、`frontend/dist/` 和 `version/` 下的发行压缩包不纳入版本库（见根目录 `.gitignore`）。

---

*本文档为源码事实整理；如与代码实现不一致，以代码与 `openapi.yaml` 为准。*
