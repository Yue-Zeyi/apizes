# API 聚合交易平台 TDD

版本：0.3（MVP 完整实现基线）  
日期：2026-08-28

## 1. 技术目标

- 在当前 EServer/PHPStudy 环境快速交付可运行 MVP。
- 统一下游接口，隔离供应商差异。
- 保证低金额、高频调用下的账务精度、幂等和可追溯性。
- 先采用模块化单体，保留后续拆分调用网关和异步任务的边界。

## 2. 技术栈

| 层 | 选型 |
|---|---|
| Web | Nginx 1.25 |
| 后端 | PHP 8.2 + Laravel 12 |
| 数据库 | MySQL 8.0，InnoDB，utf8mb4 |
| 缓存/队列 | Redis 7.2 |
| 前端 | Vue 3 + TypeScript + Vite |
| UI | Arco Design Vue Pro |
| HTTP 客户端 | Laravel HTTP Client（底层 Guzzle） |
| 文档 | OpenAPI 3 + Swagger UI |
| 定时任务 | Laravel Scheduler |
| 进程管理 | EServer 进程管理；生产建议 Supervisor |

当前站点 `apizes.cc` 已由 Nginx 指向 `/Applications/EServer/www/apizes.cc`，并使用 PHP 8.2 FPM。命令行默认 PHP 7.4，初始化前应统一 CLI、Composer 和 FPM 的 PHP 版本。

## 3. 架构

采用 Laravel 模块化单体：

```text
Vue/Arco Pro 控制台
        |
Laravel HTTP API
  |  Auth / RBAC
  |  Product / Provider
  |  Gateway / Billing
  |  Commission / Admin
        |
MySQL 8.0 + Redis 7.2
        |
上游供应商 API
```

建议代码边界：

```text
app/Domain/Auth
app/Domain/Product
app/Domain/Provider
app/Domain/Gateway
app/Domain/Billing
app/Domain/Commission
app/Domain/Admin
app/Http/Controllers/Api
app/Jobs
app/Console/Commands
```

MVP 不拆微服务。调用网关、账务和佣金之间使用明确的服务类和事务边界，未来可以按边界迁移。

## 4. 用户、认证与权限

### 4.1 用户模型

只使用一张 `users` 表。普通用户、推广者、渠道商、运营和管理员均通过角色关联，不使用 `users.role` 单字段。

角色和权限关系：

```text
users -> user_roles -> roles -> role_permissions -> permissions
```

当前实现采用与上述关系一致的内部 RBAC（`users -> user_roles -> roles -> role_permissions -> permissions`），不引入额外权限包。权限记录由 `resource + operation` 形成唯一稳定编码，同时保存系统标识和启停状态；角色和权限均通过后台可视化配置，后端中间件只读取启用权限，不按固定角色名授权。

系统角色和系统权限的编码及删除操作不可由运行时接口修改；具备 `access.system_role.assign` 的操作者可维护系统项名称、说明、授权关系和启停状态。自定义权限被角色引用时只能先停用或解除关联；自定义角色被用户引用时不能删除。角色维护者只能组合自己已有的启用权限，用户角色授予同样校验目标角色的权限集合；只有具备 `access.system_role.assign` 的操作者可以显式越过该转授权范围。

### 4.2 登录方式

- 控制台浏览器使用 Laravel Sanctum SPA HttpOnly Session Cookie；首次写请求前访问 `/sanctum/csrf-cookie`，Axios 发送凭证与 `X-XSRF-TOKEN`，419 只刷新并重试一次。
- 登录和注册调用 Web Guard 并轮换 Session ID，响应仅返回用户资料；Pinia 只保存内存用户，刷新页面通过 `/api/me` 恢复，不使用 `localStorage` 或 `sessionStorage` 保存凭证。
- 已签发 Sanctum Bearer Token 仅保留迁移期兼容认证，登录与注册不再签发；下游 API 使用独立 API Key，不复用控制台凭证。
- 管理后台访问控制基于 `admin.console.access` 动态权限而非角色名：后台接口只接受浏览器登录会话，兼容 Bearer Token 不能用于访问管理端。
- 登录限流同时使用账号+IP和 IP 聚合键，注册、忘记密码、重置密码使用独立键；失败审计不得记录密码等凭据。
- API Key 使用随机高熵明文生成，数据库只保存 `key_prefix` 和 SHA-256 哈希。
- 所有后台写接口使用 Laravel Middleware、Policy 或 Gate 做后端校验。

### 4.3 Arco Pro 权限接入

Arco Pro 支持路由 `meta.roles` 和 `v-permission`。模板默认示例偏向单角色，项目中改为多角色和权限编码：

- 登录后调用 `/api/me` 获取 `roles` 和 `permissions` 数组。
- Pinia 保存当前用户和权限集合。
- 路由按角色或权限过滤。
- 按钮按权限使用 `v-permission`。
- 前端隐藏仅改善体验，不能代替后端授权。

### 4.4 账户中心与实名安全

- 资料修改至少保留邮箱或手机号之一，并执行唯一性和格式校验。
- 密码修改校验当前密码和确认字段，成功后事务内撤销全部数据库 Session 与兼容 Sanctum Token；密码重置执行相同的会话失效策略。
- 所有新密码入口复用 `StrongPassword`：最少 12 位、最多 128 位，必须包含大小写字母、数字和符号，禁止空格以及用户名、邮箱、手机号等账号标识。
- 实名姓名和证件号使用 `APP_KEY` 加密保存，证件号另存不可逆哈希用于重复检测；接口、模型序列化和审计快照不返回原文或密文。
- 当前实名流程是平台内部提交与人工审核状态机，不等于外部权威身份核验。生产外部核验通过独立适配器接入，不把供应商原始敏感响应写入普通调用日志。
- 安全中心最多返回 20 个登录会话和 50 条当前用户操作记录，标记当前浏览器会话或兼容 Token；浏览器会话 ID 使用 `session_` + HMAC，兼容 Token 使用 `token_` 前缀，不返回原 Session ID、Cookie 或 payload。撤销接口只能操作本人非当前会话。

## 5. 统一 API 网关

### 5.1 请求流程

```text
接收请求
 -> 解析 API Key
 -> 校验用户/Key/商品状态
 -> 校验幂等键和限流
 -> 根据 billing_mode 选择套餐或余额
 -> 预占套餐次数或校验余额
 -> 选择供应商
 -> 适配器转换请求
 -> 调用上游
 -> 统一响应
 -> 确认套餐消耗/释放或余额扣费
 -> 事务记录调用、成本、收入和佣金
```

余额和套餐次数不能只在 Redis 中判断。最终扣费必须在 MySQL 事务中完成：余额计费锁定用户钱包行，套餐计费锁定用户套餐行（`SELECT ... FOR UPDATE`）。

计费来源选择规则：

```text
balance_only  -> 仅钱包余额
package_first -> 最早过期的有效套餐；无套餐时钱包余额兜底
package_only  -> 最早过期的有效套餐；无套餐时直接拒绝
```

### 5.2 统一响应格式

```json
{
  "request_id": "req_01...",
  "code": "OK",
  "message": "success",
  "data": {},
  "meta": {}
}
```

HTTP 状态码表示协议层结果；业务结果通过 `code` 表示。内部供应商错误不得直接暴露给下游。

### 5.3 错误码

建议最少包含：

```text
AUTH_INVALID_KEY
AUTH_FORBIDDEN
PRODUCT_NOT_FOUND
RATE_LIMITED
INSUFFICIENT_BALANCE
PACKAGE_NOT_FOUND
PACKAGE_INACTIVE
PACKAGE_QUOTA_INSUFFICIENT
PACKAGE_EXPIRED
PACKAGE_RESERVATION_PENDING
PACKAGE_REFUND_NOT_ALLOWED
UPSTREAM_TIMEOUT
UPSTREAM_UNAVAILABLE
UPSTREAM_BUSINESS_ERROR
REQUEST_INVALID
REQUEST_DUPLICATED
INTERNAL_ERROR
```

## 6. 供应商适配器

每个供应商实现统一接口，业务层只依赖接口，不依赖具体供应商 SDK：

```php
interface ProviderAdapterInterface
{
    public function supports(string $productCode): bool;
    public function call(ProviderRequest $request): ProviderResponse;
    public function normalizeError(Throwable $exception): ProviderError;
}
```

适配器职责：

- 组装 URL、请求头、签名和请求体。
- 转换平台标准参数到供应商参数。
- 将供应商响应转换成平台标准结构。
- 返回供应商请求 ID、实际成本（若能获取）和可重试标识。

供应商密钥只存储密文或加密 JSON，后台展示时脱敏。请求超时、连接错误和明确可重试的 5xx 才允许有限重试。

## 7. 账务与分销

### 7.1 金额精度

- PHP 禁止使用浮点数计算金额。
- 金额使用字符串或 `Brick\\Math`/整数微单位计算。
- MySQL 使用 `DECIMAL(20,6)`。
- 账本流水不可更新，冲正通过新增反向流水完成。

### 7.2 余额调用扣费事务

调用成功后开启数据库事务：

1. 锁定用户钱包。
2. 校验可用余额。
3. 插入调用记录。
4. 插入负向钱包流水并更新余额。
5. 计算并插入佣金流水。
6. 提交事务。

如果确认没有有效结果，使用同一请求 ID 生成退款流水，并将调用记录标记为 `refunded`。供应商超时但结果不确定时进入补偿队列，不立即退款。

### 7.3 套餐调用额度状态机

套餐发放和调用使用独立额度账本：

```text
grant   -> available
reserve -> available - 1, reserved + 1
consume -> reserved - 1, consumed + 1
release -> reserved - 1, available + 1
expire  -> available 转入 expired
refund  -> available 转入 refunded
adjust  -> 后台人工调整并记录操作人和原因
```

用户套餐必须始终满足：

```text
total_units = available_units + reserved_units + consumed_units
            + expired_units + refunded_units
```

预占事务按 `expires_at ASC, id ASC` 查找最早过期套餐并锁定行。锁定后再次检查生效时间、过期时间、状态和可用次数；并发竞争失败时尝试下一个套餐。`package_first` 全部套餐不足后进入余额计费，`package_only` 返回 `PACKAGE_QUOTA_INSUFFICIENT`。

有效上游结果将预占转为消耗；明确业务失败或平台错误释放预占。上游超时且结果未知时保留预占，由补偿任务查询后执行一次且仅一次的消耗或释放。

到期任务只把可用次数转为已过期。到期前已预占的调用仍可确认消耗；如果调用在套餐过期后释放，次数直接进入 `expired_units`，不恢复为可用。

### 7.4 套餐购买与退款

- `api_packages` 是可销售模板，修改模板不影响已售套餐。
- `package_orders` 保存价格、次数、有效期和名称快照，每张订单只购买一种套餐，可购买多份。
- 钱包购买时，钱包扣款、订单支付、用户套餐发放和额度 `grant` 流水在同一事务完成。
- 第三方支付回调按订单号和第三方交易号幂等处理，只允许发放一次。
- 第三方支付使用 `payment_attempts` 记录平台支付单，支付宝当面付和微信 Native 返回二维码；支付成功后由渠道通知或主动查单进入统一结算服务，浏览器不直接确认到账。
- 充值原路退款提交后先在钱包冻结可退金额；渠道明确失败时释放冻结，渠道成功后使用唯一账务键扣回余额。渠道处理中、未知结果和本地冲正失败均进入退款对账队列。
- 套餐未发生预占、消耗、过期或人工调整时允许人工整单退款；退款次数转入 `refunded_units`。
- 套餐开始使用或到期后不退款，到期未使用次数自动失效。

### 7.5 幂等

- 调用请求使用 `Idempotency-Key`。
- 数据库对用户、API Key 和幂等键建立唯一约束或等价的业务检查。
- 钱包流水使用唯一 `idempotency_key`。
- 套餐订单支付、额度发放、预占、消耗、释放、过期和退款分别使用唯一幂等键。
- 队列任务必须可重复执行，重复执行只能读取已完成结果。

### 7.6 套餐收入与佣金

```text
commission_base = paid_amount - provider_cost - payment_fee - refund_amount
commission = max(commission_base, 0) * rate
```

MVP 默认一级佣金，佣金先冻结，调用确认且过退款观察期后转为可提现。渠道价用户不重复进入普通分销佣金计算。

套餐调用使用以下分摊口径：

```text
unit_revenue = package_paid_amount / granted_units
commission_base = max(unit_revenue - provider_cost - unit_payment_fee, 0)
```

套餐购买时不产生佣金，只有额度确认消耗时才确认分摊收入、毛利和佣金。金额除不尽时日常使用固定 6 位单价；套餐全部消耗完时，最后一次补齐尾差。未全部消耗即到期时，未使用部分单独确认为失效收入（breakage revenue），不计入调用毛利且不产生佣金。

## 8. Redis、队列与定时任务

Redis 用途：

- API Key、用户、商品短期缓存。
- 用户/API Key/商品/供应商维度限流。
- 供应商熔断状态。
- Laravel Queue 后台任务。

队列任务建议：

- 超时调用补偿和供应商结果查询。
- 佣金解冻和退款冲正。
- 充值订单状态同步、原生支付主动查单和过期关单。
- 套餐支付回调、未知调用结果补偿和预占释放。
- 支付退款通知、退款主动查询及本地冲正补偿。
- 套餐到期批处理和失效收入确认。
- 统计汇总和异常通知。

Scheduler 建议任务：

- 每分钟：执行 `apizes:runtime-heartbeat`，记录 Scheduler 心跳并向 Redis 队列派发 Queue Worker 心跳；生产健康接口在心跳缺失、过期或非法时返回 503。
- 每分钟：处理超时补偿和熔断恢复探测。
- 每小时：汇总调用、成本和毛利统计。
- 调用退款、套餐退款和超时补偿若改变历史日期数据，提交后向 Redis 队列派发该日期的幂等重建任务；测试环境使用同步队列即时校验。
- 每日：佣金状态检查、余额预警和数据备份检查。
- 每日：分批处理套餐到期、长时间预占告警和套餐日汇总。
- 每周/月：生成结算批次。

## 9. 数据库设计原则

- 业务主键使用 `BIGINT UNSIGNED`，对外请求 ID 使用不可猜测字符串。
- 所有业务表包含 `created_at`、`updated_at`；流水表保留创建时间，不做物理删除。
- 金额统一 `DECIMAL(20,6)`。
- 商品 `endpoint` 使用全局唯一约束，避免网关按统一路径解析时产生商品歧义。
- 状态使用可迁移的字符串，不把供应商业务状态直接写成数据库枚举。
- `api_call_logs` 只保存轻量事实、计费和审计字段；请求/响应 JSON 放在 `api_call_payloads`，避免明细查询扫描大字段。
- 敏感请求字段只保存脱敏 JSON 或摘要，且详情表可独立归档。
- `api_call_payloads` 额外保存 `upstream_request_snapshot`（脱敏）、`upstream_http_status`、`upstream_response_headers`、`upstream_response_body`、`upstream_response_size_bytes`、`upstream_response_is_json` 和 `upstream_transport_error`。原始响应体按原文保存，不在展示层二次改写；供应商凭证值不进入请求摘要。
- 上游原始响应默认完整写入详情表；可通过 `APIZES_UPSTREAM_RESPONSE_MAX_BYTES` 显式设置热库存储上限。启用上限时保留原始字节数并返回 `upstream_response_truncated=true`，归档任务仍按归档文件保存可追溯详情。
- `api_call_daily_stats` 保存按日汇总，后台报表禁止直接扫描调用明细表做全量聚合。
- `api_provider_daily_stats` 保存供应商成功率、延迟和成本汇总，运营看板不直接扫描调用明细表；客户侧退款不改变上游已成功返回的事实，因此 `success` 和 `refunded` 都计入供应商成功数。
- `package_quota_ledger` 保存不可变额度流水，`api_package_daily_stats` 保存套餐销量、消耗、过期、退款和失效收入汇总。
- 汇总读取统一使用 `[start_of_day, next_day)` 半开时间范围，禁止对索引时间列使用 `DATE()`；套餐支付、退款和额度流水分别使用匹配的复合索引。
- 超时补偿使用 `api_call_logs(status, created_at, id)` 复合索引，并按 `created_at, id` 升序稳定分批，优先处理最早的未知调用。
- 原始日志聚合查询在事务外完成，事务内只替换目标日期的汇总行，避免百万级扫描形成长事务。
- 详见 `database.sql`。

### 9.1 数据量增长策略

调用日志是增长最快的表，按以下阶段治理：

| 数据规模 | 策略 |
|---|---|
| 0～500 万条 | 保持 MySQL 明细表，使用复合索引、按时间范围查询、游标分页；报表读取日汇总表 |
| 500 万～5000 万条 | 按月归档 `api_call_payloads`，明细主表保留账务事实；归档任务分批执行，避免长事务 |
| 5000 万条以上 | 将调用明细按月拆表或迁移到专用日志/分析库；在线库只保留近期明细和不可变账务事实 |

实现要求：

- 所有调用记录查询必须带时间范围或用户/Key 条件，禁止无条件 `SELECT *`。
- 列表使用 `(created_at, id)` 游标分页，避免深分页 `OFFSET` 越来越慢。
- 报表通过队列增量更新 `api_call_daily_stats` 和 `api_provider_daily_stats`，不要在请求链路实时扫描明细表。
- 详情 JSON 设置短保留期（例如 7～30 天），到期压缩后迁移对象存储或删除；删除前需确认合规和审计要求。
- 主调用表保留与钱包、佣金关联所需的最小事实字段，不直接物理删除被账务引用的记录。
- 归档、汇总和清理任务按 ID/时间分批提交，每批控制在可接受的锁定时间内，并记录断点以支持重跑。
- 归档任务在同一事务中对候选详情行加 `FOR UPDATE` 锁，再执行状态迁移，避免多节点调度重复归档；每个 gzip 文件同步写入 `payload_archive_batches`，保存数量、压缩前后大小、SHA-256、详情 ID 范围和所属磁盘。状态统计只聚合批次表并使用短 TTL 缓存，成功归档后主动失效；详情读取按批次原磁盘定位，避免运行时切换对象存储后旧文件失联。
- 为慢查询、锁等待、表空间、索引命中率和归档延迟配置监控告警。

当前不直接对 `api_call_logs` 使用 MySQL 原生分区：该表被佣金流水外键引用，且分区表会增加外键和唯一键约束限制。未来拆分前先解除跨表外键依赖、补齐包含分区键的唯一约束，并在备份和回滚方案验证后执行。

## 10. API 约定

- 公共接口前缀：`/api/v1`。
- 控制台接口：`/api/console/v1`。
- 管理后台接口：`/api/admin/v1`。
- 请求 ID 由平台生成并通过响应头 `X-Request-Id` 返回。
- 时间统一使用 ISO 8601，数据库保存 UTC 或统一时区；当前业务时区为 `Asia/Shanghai`。
- 普通后台列表统一使用 `page`、`page_size`，最大页大小 100；大日志列表使用基于 `(created_at, id)` 的 `cursor` 游标分页。
- 商品分类接口：`GET /api/console/v1/market/categories`，只返回包含上架商品的启用分类。
- 支付能力接口：`GET /api/console/v1/payment-capabilities`，返回平台总开关、渠道开关、产品授权矩阵和渠道凭证状态；`available=true` 表示产品已接入且已授权，`orderable=true` 还要求该产品声明的商户凭证完整。每个产品可通过 `credential_keys` 声明自己的凭证依赖，避免 Native、手机网站、H5、JSAPI、APP 产品共用错误的权限边界。用户端充值与套餐购买仅展示 `orderable=true` 的产品，不返回商户凭证。
- 商品中心接口：`GET /api/console/v1/products`，支持 `keyword`、`category_id`、`billing_mode` 和 `featured` 筛选，并聚合当前价格与可售套餐摘要。
- 商品详情接口：`GET /api/console/v1/products/{product}`，聚合分类、请求/响应文档、当前价格和全部可售套餐；非上架商品对普通用户返回 404。
- 在线调试接口：`POST /api/console/v1/products/{product}/debug`，选择本人启用且 scope 允许商品的密钥，通过真实网关执行 Schema、鉴权、路由和计费；调试幂等键使用 `debug_` 前缀，`package_only` 永不余额兜底。
- 调试历史接口：`GET /api/console/v1/products/{product}/debug-history`，只查询当前用户和当前商品最近 20 条调试摘要，使用 `(user_id, product_id, created_at, id)` 复合索引，不返回请求/响应正文。
- 网关入口由 `RequestSchemaValidator` 统一执行请求体字节数、字段数、数组项数和嵌套深度限制，超限返回 `REQUEST_INVALID`；限制值通过 `config/apizes.php` 和环境变量配置。
- 通用 HTTP 上游超时结果保持 `pending`，没有供应商查询能力时禁止自动补偿释放；供应商已成功但本地钱包、套餐或佣金结算失败时记录 `SETTLEMENT_PENDING`，保留响应快照供幂等重试或人工对账。
- 账户中心接口：`GET /api/account`、`PUT /api/account/profile`、`PUT /api/account/password`、`POST /api/account/identity`、`GET /api/account/security` 及会话撤销接口。
- 权限资源接口：`GET|POST /api/admin/v1/access/permissions`、`PUT|DELETE /api/admin/v1/access/permissions/{permission}`；角色接口支持列表、创建、更新和安全删除。
- 系统配置接口：`GET /api/admin/v1/settings`、`PUT /api/admin/v1/settings/{key}`、`PUT /api/admin/v1/settings`；配置中心首页与 `/admin/settings/{basic|storage|payment|gateway|referral|mail}` 模块路由分别展示配置，按分组返回，类型由服务端校验，敏感值只返回是否已配置。支付配置按“平台总开关 -> 支付渠道 -> 支付产品 -> 商户凭证”分层：`alipay.native`、`alipay.page`、`wechat.native` 当前可接入；`alipay.wap`、`wechat.h5`、`wechat.jsapi`、`wechat.app` 在产品未实现时只读展示且服务端拒绝下单。`alipay.page` 调用支付宝 `alipay.trade.page.pay` 返回隔离收银台表单，并要求 `payment.return_url`；Native 产品继续返回二维码。`PaymentManager` 在创建支付前检查全局开关、渠道开关、产品启用状态和实现状态；支付请求可选 `payment_product`，未传时按 `{payment_method}.native` 兼容旧客户端。`payment_attempts.product_code` 持久化产品编码，历史记录迁移为各渠道 Native 产品。对象存储配置覆盖 AWS S3、腾讯 COS、阿里 OSS、MinIO、自定义 S3 的 Endpoint、地域、Bucket、密钥、访问 URL、Path Style 和归档前缀。数据库配置写入后即时覆盖 Laravel runtime config，并清理已解析的 S3 磁盘实例；公开站点信息通过 `GET /api/site-config` 返回。
- 原套餐商城接口 `GET /api/console/v1/packages` 保留为兼容接口，新的购买入口位于商品详情页。
- 我的套餐接口：`GET /api/console/v1/user-packages`。
- 套餐购买接口：`POST /api/console/v1/package-orders`，请求必须携带幂等键。
- 分类管理接口：`GET|POST /api/admin/v1/categories`、`PUT /api/admin/v1/categories/{category}`。
- 商品配置详情接口：`GET /api/admin/v1/products/{product}`，一次返回商品、套餐、价格与上游路由的编辑上下文。
- 路由验证接口：`POST /api/admin/v1/routes/validate`，校验结构化路由并生成递归脱敏的请求预览，禁止返回供应商密钥明文。
- 原生支付通知：`POST /api/payment/notify/{channel}`；退款通知：`POST /api/payment/notify/{channel}/refund`。支付宝通知由 SDK 验签并返回纯文本 `success`，微信通知使用平台证书验签、API v3 AES-GCM 解密并返回 `SUCCESS`。平台再次校验商户身份、订单号、渠道、金额和交易号后调用统一结算服务，重复通知只产生一次账务流水。
- 旧兼容回调：`POST /api/payment/callback/{channel}` 仅在 `APIZES_PAYMENT_BRIDGE_ENABLED=true` 且明确用于迁移/测试时启用；生产原生支付启用时配置门禁要求关闭该桥。
- 支付查单与补偿由 `apizes:reconcile-payments` 执行，退款补偿由 `apizes:reconcile-payment-refunds` 执行；两者均要求 Queue Worker 和 Scheduler 常驻。
- 运行时配置门禁：生产发布前执行 `php artisan apizes:check-config --environment=production`，强制关闭演示支付和 Mock 供应商、启用 HTTPS、配置 `APP_KEY` 与支付回调密钥。

### 10.1 商品文档结构

- `request_schema` 和 `response_schema` 使用 JSON Schema 的 `properties`、`required` 和嵌套对象表达字段定义；前端表格编辑器与高级 JSON 编辑器必须读写同一份结构。
- 请求/响应示例保存为 JSON，单字段最大 64 KiB；使用教程保存为纯文本 Markdown，渲染时禁止原始 HTML 和脚本。
- 平台方法只允许 `GET/POST/PUT/PATCH/DELETE`；内容类型只允许 JSON、表单、multipart 和 query 约定值。
- 商品列表查询以 `status + category_id + sort_order + id` 为主要排序和索引方向，避免商品量增长后全表排序。

### 10.2 可视化供应商路由配置

- `providers` 只保存非敏感协议默认值；Authorization、Cookie、API-Key 等密钥型请求头不允许写入默认请求头。
- `provider_credentials` 继续保存加密凭证，读取接口仅返回凭证名称和密钥字段名。
 - `api_product_providers.config` 的稳定键为 `upstream_method`、`upstream_path`、`content_type`、`response_mode`、`request_mappings`、`credential_mappings`、`response_mappings`、`success_rule`、`billable_rule`、`provider_order_path`、`business_code_path` 和 `message_path`。`content_type` 可选，用于覆盖供应商默认传输类型；留空时继承供应商配置。
- 请求映射项包含 `source`、`target`、`location` 和可选默认值；凭证注入项包含 `credential_key`、`target`、`location`，可分别写入 Query/Body/Header；响应映射项包含 `source_path` 和 `target`。未知键在高级 JSON 模式中保留，但不得覆盖受保护的凭证字段。
- 路由验证服务是创建、更新和预览共用的唯一规范化入口，避免前端表格与网关配置产生不同解释。
 - 网关运行时必须执行同一份规范化配置：请求映射写入 Query/Body/Header，凭证注入项从解密凭证读取，响应映射生成平台数据；`success_rule`、`billable_rule`、业务码/消息/上游单号路径均参与结果归一化。供应商默认 Header 和 Content-Type 继承到真实请求，路由 `content_type=query` 或 GET/HEAD 会把 Body 映射合并到 URL Query，避免字段静默丢失；路由 `retry_limit` 仅对可重试错误生效。
- 幂等查询优先于限流、供应商健康和计费检查；同一用户、Key、幂等键复用不同商品或请求指纹时返回 `REQUEST_DUPLICATED`。商品 HTTP 方法和 `request_schema` 在预占前校验。

## 11. 安全要求

- 全站 HTTPS，生产关闭 PHP `display_errors`。
- 密码使用 Laravel Hash；API Key 只保存哈希。
- 供应商密钥、支付密钥使用应用级加密密钥加密。
- 强密码策略、登录 Session 强度和后台权限中间件形成闭环。
- 记录登录、权限变更、价格变更、退款和提现审核审计日志。
- 记录套餐上下架、计费模式变更、人工额度调整和套餐退款审计日志。
- 审计快照写入和读取均递归移除密码、令牌、密钥哈希及供应商加密凭证字段，历史凭证审计快照执行幂等清理。
- 对敏感字段做脱敏、最小化保存和访问控制。
- 生产数据库不开放公网，Redis 只监听内网。

## 12. 测试策略

- Unit：价格、成本、毛利、佣金、套餐收入分摊、尾差、退款和额度状态机。
- Feature：登录、强密码、认证限流、RBAC、API Key、三种计费模式、套餐购买和调用扣费接口。
- Integration：每个供应商适配器使用固定响应样例和沙箱。
- Concurrency：套餐最后一次并发预占、并发余额扣费、重复支付回调、重复幂等键和队列重试。
- Contract：统一 API 响应与 OpenAPI 文档一致。
- E2E：Arco Pro 登录、创建 Key、充值、购买套餐、调用、查看套餐/账单和申请提现。
- Market Feature：分类/关键词/计费模式筛选、商品详情聚合、下架隔离、套餐最低折算单价和稳定排序。
- Admin Feature：分类 CRUD、完整商品文档、供应商协议默认值、密钥型请求头拒绝、结构化路由和脱敏预览。
- Frontend Unit/E2E：商品中心筛选、详情文档、套餐购买、Schema 表格转换、在线调试、账户安全、动态权限和商品配置工作台；本次交付以 PC 桌面端布局为验收目标。

## 13. 部署与运维

开发环境沿用当前 EServer：Nginx -> PHP 8.2 FPM -> Laravel，MySQL 8.0 和 Redis 7.2 使用本机服务。前端开发服务器使用 Vite 3，生产构建输出 `frontend/dist`。

生产环境至少需要：HTTPS、独立数据库账号、定期备份、Redis 缓存与队列、常驻 Queue Worker 与 Scheduler、日志轮转、错误监控和健康检查接口。Nginx 必须同时转发 `/api` 与 `/sanctum/csrf-cookie`；控制台要求数据库 Session、Secure/HttpOnly Cookie、可信 Sanctum Domain 和显式 HTTPS 凭证 CORS。上线前统一 PHP CLI 与 FPM 版本并安装 Composer 依赖。`apizes:check-config` 强制校验生产 Redis 缓存/队列、运行心跳和至少 12 位密码下限，`/api/health` 使用语义状态检查数据库、Redis、Scheduler 和 Queue Worker，不返回连接信息或内部异常。新归档批次的“实际存储大小”取 gzip 文件写入时的字节数并持久化，不使用原始 JSON 大小代替；升级回填的历史批次允许标记为大小未测量。运行时 API 文档通过 `/docs` 提供 Swagger UI、`/docs/openapi.yaml` 提供原始契约；生产启动前必须通过配置门禁。

## 14. 迁移路线

当调用量或团队规模达到拆分条件时，优先拆出：

1. API 调用网关（保持统一接口）。
2. 异步任务和供应商补偿服务。
3. 统计与报表读库。

账务服务暂不拆分，除非已经具备独立账务团队和完善的分布式事务、对账与审计能力。
