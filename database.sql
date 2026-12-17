-- Apizes API 聚合交易平台
-- MySQL 8.0 / InnoDB / utf8mb4
-- 本文件只创建结构和基础 RBAC 数据，不包含 DROP 操作。

CREATE DATABASE IF NOT EXISTS `apizes`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `apizes`;

CREATE TABLE IF NOT EXISTS `migrations` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Laravel 迁移记录主键 ID',
  `migration` VARCHAR(255) NOT NULL COMMENT '已执行的迁移文件名',
  `batch` INT NOT NULL COMMENT '迁移执行批次号',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Laravel 数据库迁移历史表';

ALTER TABLE `migrations`
  MODIFY `id` INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Laravel 迁移记录主键 ID',
  MODIFY `migration` VARCHAR(255) NOT NULL COMMENT '已执行的迁移文件名',
  MODIFY `batch` INT NOT NULL COMMENT '迁移执行批次号',
  COMMENT = 'Laravel 数据库迁移历史表';

CREATE TABLE IF NOT EXISTS `users` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '用户主键 ID',
  `username` VARCHAR(64) NOT NULL COMMENT '登录用户名',
  `phone` VARCHAR(32) NULL COMMENT '手机号',
  `email` VARCHAR(128) NULL COMMENT '邮箱地址',
  `password` VARCHAR(255) NOT NULL COMMENT '密码哈希，不保存明文',
  `status` VARCHAR(20) NOT NULL DEFAULT 'active' COMMENT '用户状态：active/frozen/closed',
  `avatar` VARCHAR(500) NULL COMMENT '头像 URL',
  `referral_code` VARCHAR(32) NOT NULL COMMENT '用户推广码',
  `last_login_at` DATETIME NULL COMMENT '最近登录时间',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '最后更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_users_username` (`username`),
  UNIQUE KEY `uk_users_phone` (`phone`),
  UNIQUE KEY `uk_users_email` (`email`),
  UNIQUE KEY `uk_users_referral_code` (`referral_code`),
  KEY `idx_users_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='统一用户表';

SET @apizes_column_exists := (SELECT COUNT(*) FROM `information_schema`.`columns` WHERE `table_schema` = DATABASE() AND `table_name` = 'users' AND `column_name` = 'email_verified_at');
SET @apizes_column_sql := IF(@apizes_column_exists = 0, 'ALTER TABLE `users` ADD COLUMN `email_verified_at` DATETIME NULL COMMENT ''邮箱完成验证码验证的时间'' AFTER `email`', 'SELECT 1');
PREPARE apizes_column_statement FROM @apizes_column_sql;
EXECUTE apizes_column_statement;
DEALLOCATE PREPARE apizes_column_statement;

SET @apizes_column_exists := (SELECT COUNT(*) FROM `information_schema`.`columns` WHERE `table_schema` = DATABASE() AND `table_name` = 'users' AND `column_name` = 'phone_verified_at');
SET @apizes_column_sql := IF(@apizes_column_exists = 0, 'ALTER TABLE `users` ADD COLUMN `phone_verified_at` DATETIME NULL COMMENT ''手机号完成验证码验证的时间'' AFTER `phone`', 'SELECT 1');
PREPARE apizes_column_statement FROM @apizes_column_sql;
EXECUTE apizes_column_statement;
DEALLOCATE PREPARE apizes_column_statement;

CREATE TABLE IF NOT EXISTS `system_settings` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '系统配置主键 ID',
  `key` VARCHAR(128) NOT NULL COMMENT '配置唯一键，例如 site.name',
  `group` VARCHAR(64) NOT NULL COMMENT '配置分组编码',
  `label` VARCHAR(128) NOT NULL COMMENT '配置项中文名称',
  `type` VARCHAR(20) NOT NULL DEFAULT 'string' COMMENT '配置值类型：string/int/decimal/bool/json/password/url/enum',
  `value` LONGTEXT NULL COMMENT '配置值，敏感配置保存为 Laravel 加密密文',
  `options` JSON NULL COMMENT '枚举配置可选值 JSON 数组',
  `description` TEXT NULL COMMENT '配置项使用说明',
  `is_sensitive` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '是否敏感配置，敏感值不回显且加密保存',
  `is_public` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '是否允许通过公开站点配置接口读取',
  `is_system` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '是否系统内置配置，系统配置不可删除',
  `editable` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '是否允许在后台修改，部署安全配置可设为 0',
  `status` VARCHAR(20) NOT NULL DEFAULT 'active' COMMENT '配置状态：active/inactive',
  `updated_by` BIGINT UNSIGNED NULL COMMENT '最后修改配置的用户 ID',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '最后更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_system_settings_key` (`key`),
  KEY `idx_system_settings_group` (`group`),
  KEY `idx_system_settings_status_group` (`status`, `group`, `id`),
  CONSTRAINT `fk_system_settings_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='系统运行配置表，数据库配置优先于环境变量和代码默认值';

CREATE TABLE IF NOT EXISTS `password_reset_tokens` (
  `email` VARCHAR(128) NOT NULL COMMENT '申请重置密码的用户邮箱地址',
  `token` VARCHAR(255) NOT NULL COMMENT '经过哈希保存的一次性密码重置令牌',
  `created_at` DATETIME NULL COMMENT '令牌创建时间，超过密码代理配置有效期后失效',
  PRIMARY KEY (`email`),
  KEY `idx_password_reset_tokens_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='一次性密码重置令牌表';

ALTER TABLE `password_reset_tokens`
  MODIFY COLUMN `email` VARCHAR(128) NOT NULL COMMENT '申请重置密码的用户邮箱地址',
  MODIFY COLUMN `token` VARCHAR(255) NOT NULL COMMENT '经过哈希保存的一次性密码重置令牌',
  MODIFY COLUMN `created_at` DATETIME NULL COMMENT '令牌创建时间，超过密码代理配置有效期后失效',
COMMENT='一次性密码重置令牌表';

CREATE TABLE IF NOT EXISTS `auth_verification_codes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '验证码记录主键 ID',
  `channel` VARCHAR(16) NOT NULL COMMENT '验证渠道：email 邮箱，phone 手机号',
  `purpose` VARCHAR(32) NOT NULL COMMENT '验证码用途：register 注册等',
  `target_hash` CHAR(64) NOT NULL COMMENT '目标地址哈希，不保存邮箱或手机号明文',
  `target_masked` VARCHAR(128) NOT NULL COMMENT '脱敏后的目标地址，仅用于审计和状态展示',
  `code_hash` CHAR(64) NOT NULL COMMENT '验证码 HMAC 哈希，不保存验证码明文',
  `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '已失败校验次数，达到上限后作废',
  `expires_at` DATETIME NOT NULL COMMENT '验证码失效时间',
  `consumed_at` DATETIME NULL COMMENT '消费或主动作废时间',
  `request_ip` VARCHAR(45) NULL COMMENT '发送请求 IP 地址',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '最后更新时间',
  PRIMARY KEY (`id`),
  KEY `idx_auth_verification_target_created` (`channel`, `purpose`, `target_hash`, `created_at`),
  KEY `idx_auth_verification_expiry` (`expires_at`, `consumed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='注册邮箱/手机号一次性验证码记录表';

CREATE TABLE IF NOT EXISTS `sessions` (
  `id` VARCHAR(255) NOT NULL COMMENT 'Laravel 浏览器会话 ID，仅服务端保存',
  `user_id` BIGINT UNSIGNED NULL COMMENT '登录用户 ID，未登录会话为空',
  `ip_address` VARCHAR(45) NULL COMMENT '会话最近请求 IP 地址',
  `user_agent` TEXT NULL COMMENT '会话最近请求 User-Agent',
  `payload` LONGTEXT NOT NULL COMMENT 'Laravel 加密或序列化会话数据',
  `last_activity` INT UNSIGNED NOT NULL COMMENT '最近活动 Unix 时间戳',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '会话首次创建时间',
  PRIMARY KEY (`id`),
  KEY `idx_sessions_last_activity` (`last_activity`),
  KEY `idx_sessions_user_activity` (`user_id`, `last_activity`),
  CONSTRAINT `fk_sessions_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='控制台 HttpOnly 浏览器登录会话表';

CREATE TABLE IF NOT EXISTS `roles` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '角色主键 ID',
  `code` VARCHAR(64) NOT NULL COMMENT '角色编码',
  `name` VARCHAR(64) NOT NULL COMMENT '角色名称',
  `description` VARCHAR(255) NULL COMMENT '角色说明',
  `is_system` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '是否系统内置角色',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '最后更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_roles_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='角色定义表';

CREATE TABLE IF NOT EXISTS `permissions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '权限主键 ID',
  `code` VARCHAR(128) NOT NULL COMMENT '权限编码',
  `name` VARCHAR(128) NOT NULL COMMENT '权限名称',
  `description` VARCHAR(255) NULL COMMENT '权限说明',
  `resource` VARCHAR(96) NOT NULL DEFAULT '' COMMENT '受控资源编码，例如 api.product',
  `operation` VARCHAR(32) NOT NULL DEFAULT '' COMMENT '资源操作编码，例如 view 或 manage',
  `is_system` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '是否系统内置权限，系统权限不可修改或删除',
  `status` VARCHAR(20) NOT NULL DEFAULT 'active' COMMENT '权限状态：active/inactive',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '最后更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_permissions_code` (`code`),
  UNIQUE KEY `uk_permissions_resource_operation` (`resource`, `operation`),
  KEY `idx_permissions_status_resource` (`status`, `resource`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='权限定义表';

CREATE TABLE IF NOT EXISTS `user_roles` (
  `user_id` BIGINT UNSIGNED NOT NULL COMMENT '用户 ID',
  `role_id` BIGINT UNSIGNED NOT NULL COMMENT '角色 ID',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '关联创建时间',
  PRIMARY KEY (`user_id`, `role_id`),
  CONSTRAINT `fk_user_roles_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_user_roles_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='用户角色关联表';

CREATE TABLE IF NOT EXISTS `role_permissions` (
  `role_id` BIGINT UNSIGNED NOT NULL COMMENT '角色 ID',
  `permission_id` BIGINT UNSIGNED NOT NULL COMMENT '权限 ID',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '关联创建时间',
  PRIMARY KEY (`role_id`, `permission_id`),
  CONSTRAINT `fk_role_permissions_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_role_permissions_permission` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='角色权限关联表';

CREATE TABLE IF NOT EXISTS `user_referrals` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '推广关系主键 ID',
  `referrer_user_id` BIGINT UNSIGNED NOT NULL COMMENT '推广者用户 ID',
  `referred_user_id` BIGINT UNSIGNED NOT NULL COMMENT '被推广用户 ID',
  `level` TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT '关系层级，MVP 为 1',
  `status` VARCHAR(20) NOT NULL DEFAULT 'active' COMMENT '关系状态',
  `bound_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '关系绑定时间',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '最后更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_user_referrals_referred` (`referred_user_id`),
  KEY `idx_user_referrals_referrer` (`referrer_user_id`, `level`, `status`),
  CONSTRAINT `fk_user_referrals_referrer` FOREIGN KEY (`referrer_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_user_referrals_referred` FOREIGN KEY (`referred_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='用户推广关系表';

CREATE TABLE IF NOT EXISTS `api_categories` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '分类主键 ID',
  `code` VARCHAR(64) NOT NULL COMMENT '分类编码',
  `name` VARCHAR(128) NOT NULL COMMENT '分类名称',
  `description` TEXT NULL COMMENT '分类面向用户的说明',
  `icon` VARCHAR(64) NOT NULL DEFAULT 'icon-apps' COMMENT '前端内置图标标识',
  `color` CHAR(7) NOT NULL DEFAULT '#087E8B' COMMENT '分类展示色，格式为 #RRGGBB',
  `sort_order` INT NOT NULL DEFAULT 0 COMMENT '排序值，越小越靠前',
  `status` VARCHAR(20) NOT NULL DEFAULT 'active' COMMENT '分类状态',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '最后更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_api_categories_code` (`code`),
  KEY `idx_api_categories_active_sort` (`status`, `sort_order`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='API 商品分类表';

CREATE TABLE IF NOT EXISTS `api_products` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'API 商品主键 ID',
  `category_id` BIGINT UNSIGNED NULL COMMENT '所属分类 ID',
  `code` VARCHAR(96) NOT NULL COMMENT '商品编码',
  `name` VARCHAR(128) NOT NULL COMMENT '商品名称',
  `version` VARCHAR(32) NOT NULL DEFAULT 'v1' COMMENT '接口版本',
  `endpoint` VARCHAR(255) NOT NULL COMMENT '对外接口路径',
  `http_method` VARCHAR(10) NOT NULL DEFAULT 'POST' COMMENT '平台接口 HTTP 方法',
  `request_content_type` VARCHAR(100) NOT NULL DEFAULT 'application/json' COMMENT '平台接口请求内容类型',
  `short_description` VARCHAR(255) NULL COMMENT '商品列表使用的简短说明',
  `description` TEXT NULL COMMENT '商品说明',
  `tags` JSON NULL COMMENT '商品展示标签数组',
  `usage_guide` TEXT NULL COMMENT '纯文本 Markdown 使用教程',
  `request_schema` JSON NULL COMMENT '请求参数 JSON Schema',
  `response_schema` JSON NULL COMMENT '响应参数 JSON Schema',
  `request_example` JSON NULL COMMENT '平台请求 JSON 示例',
  `response_example` JSON NULL COMMENT '平台响应 JSON 示例',
  `default_retail_price` DECIMAL(20,6) NOT NULL DEFAULT 0.000000 COMMENT '默认零售价',
  `billing_mode` VARCHAR(32) NOT NULL DEFAULT 'balance_only' COMMENT '计费模式：balance_only/package_first/package_only',
  `is_featured` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '是否在商品中心重点推荐',
  `sort_order` INT NOT NULL DEFAULT 0 COMMENT '商品展示顺序，数值越小越靠前',
  `status` VARCHAR(20) NOT NULL DEFAULT 'draft' COMMENT '商品状态：draft/active/inactive',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '最后更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_api_products_code_version` (`code`, `version`),
  UNIQUE KEY `uk_api_products_endpoint` (`endpoint`),
  KEY `idx_api_products_status` (`status`),
  KEY `idx_api_products_billing_status` (`billing_mode`, `status`),
  KEY `idx_api_products_market_category` (`status`, `category_id`, `sort_order`, `id`),
  KEY `idx_api_products_market_featured` (`status`, `is_featured`, `sort_order`, `id`),
  CONSTRAINT `fk_api_products_category` FOREIGN KEY (`category_id`) REFERENCES `api_categories` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='API 商品表';

CREATE TABLE IF NOT EXISTS `api_product_prices` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '价格主键 ID',
  `product_id` BIGINT UNSIGNED NOT NULL COMMENT 'API 商品 ID',
  `customer_type` VARCHAR(32) NOT NULL DEFAULT 'retail' COMMENT '客户类型：retail/channel 等',
  `unit_price` DECIMAL(20,6) NOT NULL COMMENT '单次调用售价',
  `effective_from` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '价格生效时间',
  `effective_to` DATETIME NULL COMMENT '价格失效时间',
  `status` VARCHAR(20) NOT NULL DEFAULT 'active' COMMENT '价格状态',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '最后更新时间',
  PRIMARY KEY (`id`),
  KEY `idx_api_product_prices_lookup` (`product_id`, `customer_type`, `status`, `effective_from`),
  CONSTRAINT `fk_api_product_prices_product` FOREIGN KEY (`product_id`) REFERENCES `api_products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='API 商品价格历史表';

CREATE TABLE IF NOT EXISTS `api_packages` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '套餐主键 ID',
  `code` VARCHAR(64) NOT NULL COMMENT '套餐唯一编码',
  `product_id` BIGINT UNSIGNED NOT NULL COMMENT '套餐适用的 API 商品 ID',
  `name` VARCHAR(128) NOT NULL COMMENT '套餐名称',
  `description` TEXT NULL COMMENT '套餐说明',
  `sale_price` DECIMAL(20,6) NOT NULL COMMENT '套餐销售价格',
  `total_units` BIGINT UNSIGNED NOT NULL COMMENT '每份套餐包含的调用次数',
  `validity_days` INT UNSIGNED NOT NULL COMMENT '购买后有效天数',
  `badge` VARCHAR(32) NULL COMMENT '套餐展示角标文案',
  `is_recommended` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '是否为商品详情推荐套餐',
  `sort_order` INT NOT NULL DEFAULT 0 COMMENT '展示排序，数值越小越靠前',
  `status` VARCHAR(20) NOT NULL DEFAULT 'draft' COMMENT '套餐状态：draft/active/inactive',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '最后更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_api_packages_code` (`code`),
  KEY `idx_api_packages_product_status_sort` (`product_id`, `status`, `sort_order`),
  CONSTRAINT `chk_api_packages_sale_price` CHECK (`sale_price` >= 0),
  CONSTRAINT `chk_api_packages_total_units` CHECK (`total_units` > 0),
  CONSTRAINT `chk_api_packages_validity_days` CHECK (`validity_days` > 0),
  CONSTRAINT `fk_api_packages_product` FOREIGN KEY (`product_id`) REFERENCES `api_products` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='指定 API 次数套餐定义表';

CREATE TABLE IF NOT EXISTS `providers` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '供应商主键 ID',
  `code` VARCHAR(64) NOT NULL COMMENT '供应商编码',
  `name` VARCHAR(128) NOT NULL COMMENT '供应商名称',
  `description` TEXT NULL COMMENT '供应商通道用途说明',
  `adapter` VARCHAR(64) NOT NULL DEFAULT 'generic_http' COMMENT '供应商适配器标识',
  `base_url` VARCHAR(500) NULL COMMENT '供应商 API 基础地址',
  `default_content_type` VARCHAR(100) NOT NULL DEFAULT 'application/json' COMMENT '供应商默认请求内容类型',
  `default_headers` JSON NULL COMMENT '供应商非敏感默认请求头',
  `timeout_ms` INT UNSIGNED NOT NULL DEFAULT 5000 COMMENT '供应商默认请求超时毫秒数',
  `status` VARCHAR(20) NOT NULL DEFAULT 'active' COMMENT '供应商状态',
  `health_status` VARCHAR(20) NOT NULL DEFAULT 'unknown' COMMENT '健康状态：unknown/healthy/unhealthy',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '最后更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_providers_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='上游供应商表';

CREATE TABLE IF NOT EXISTS `provider_credentials` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '供应商凭证主键 ID',
  `provider_id` BIGINT UNSIGNED NOT NULL COMMENT '供应商 ID',
  `name` VARCHAR(128) NOT NULL COMMENT '凭证名称',
  `credentials_encrypted` JSON NOT NULL COMMENT '加密后的供应商密钥配置',
  `status` VARCHAR(20) NOT NULL DEFAULT 'active' COMMENT '凭证状态',
  `last_checked_at` DATETIME NULL COMMENT '最近连通性检查时间',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '最后更新时间',
  PRIMARY KEY (`id`),
  KEY `idx_provider_credentials_provider` (`provider_id`, `status`),
  CONSTRAINT `fk_provider_credentials_provider` FOREIGN KEY (`provider_id`) REFERENCES `providers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='供应商凭证表';

CREATE TABLE IF NOT EXISTS `api_product_providers` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '商品供应商路由主键 ID',
  `product_id` BIGINT UNSIGNED NOT NULL COMMENT 'API 商品 ID',
  `provider_id` BIGINT UNSIGNED NOT NULL COMMENT '供应商 ID',
  `credential_id` BIGINT UNSIGNED NULL COMMENT '使用的供应商凭证 ID',
  `priority` INT NOT NULL DEFAULT 100 COMMENT '路由优先级，数值越小越优先',
  `cost_price` DECIMAL(20,6) NOT NULL DEFAULT 0.000000 COMMENT '单次调用采购成本',
  `timeout_ms` INT UNSIGNED NOT NULL DEFAULT 5000 COMMENT '上游超时时间（毫秒）',
  `retry_limit` TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '上游最大重试次数',
  `config` JSON NULL COMMENT '供应商路由扩展配置',
  `status` VARCHAR(20) NOT NULL DEFAULT 'active' COMMENT '路由状态',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '最后更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_api_product_providers` (`product_id`, `provider_id`),
  KEY `idx_api_product_providers_route` (`product_id`, `status`, `priority`),
  CONSTRAINT `fk_api_product_providers_product` FOREIGN KEY (`product_id`) REFERENCES `api_products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_api_product_providers_provider` FOREIGN KEY (`provider_id`) REFERENCES `providers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_api_product_providers_credential` FOREIGN KEY (`credential_id`) REFERENCES `provider_credentials` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='API 商品供应商路由表';

CREATE TABLE IF NOT EXISTS `api_keys` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'API Key 主键 ID',
  `user_id` BIGINT UNSIGNED NOT NULL COMMENT '所属用户 ID',
  `name` VARCHAR(128) NOT NULL COMMENT 'Key 名称',
  `key_prefix` VARCHAR(24) NOT NULL COMMENT 'Key 展示前缀',
  `key_hash` CHAR(64) NOT NULL COMMENT '完整 Key 的 SHA-256 哈希',
  `scope` JSON NULL COMMENT '允许访问的商品或权限范围',
  `expires_at` DATETIME NULL COMMENT 'Key 过期时间',
  `last_used_at` DATETIME NULL COMMENT '最近使用时间',
  `status` VARCHAR(20) NOT NULL DEFAULT 'active' COMMENT 'Key 状态',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '最后更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_api_keys_hash` (`key_hash`),
  KEY `idx_api_keys_user_status` (`user_id`, `status`),
  CONSTRAINT `fk_api_keys_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='下游 API 密钥表';

CREATE TABLE IF NOT EXISTS `package_orders` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '套餐订单主键 ID',
  `order_no` VARCHAR(40) NOT NULL COMMENT '平台套餐订单号',
  `user_id` BIGINT UNSIGNED NOT NULL COMMENT '购买用户 ID',
  `idempotency_key` VARCHAR(128) NULL COMMENT '第三方套餐订单创建幂等键，同一用户不可重复创建',
  `package_id` BIGINT UNSIGNED NOT NULL COMMENT '套餐定义 ID',
  `product_id` BIGINT UNSIGNED NOT NULL COMMENT '适用的 API 商品 ID',
  `package_code_snapshot` VARCHAR(64) NOT NULL COMMENT '购买时套餐编码快照',
  `package_name_snapshot` VARCHAR(128) NOT NULL COMMENT '购买时套餐名称快照',
  `unit_price` DECIMAL(20,6) NOT NULL COMMENT '购买时每份套餐价格',
  `quantity` INT UNSIGNED NOT NULL DEFAULT 1 COMMENT '购买份数',
  `total_units` BIGINT UNSIGNED NOT NULL COMMENT '本订单发放总次数',
  `validity_days` INT UNSIGNED NOT NULL COMMENT '购买时套餐有效天数快照',
  `total_amount` DECIMAL(20,6) NOT NULL COMMENT '订单实付金额',
  `payment_fee` DECIMAL(20,6) NOT NULL DEFAULT 0.000000 COMMENT '支付渠道手续费',
  `payment_method` VARCHAR(32) NOT NULL COMMENT '支付方式：wallet/wechat/alipay 等',
  `status` VARCHAR(20) NOT NULL DEFAULT 'pending' COMMENT '订单状态：pending/paid/closed/refunded',
  `external_trade_no` VARCHAR(128) NULL COMMENT '第三方支付交易号',
  `paid_at` DATETIME NULL COMMENT '支付完成时间',
  `refunded_at` DATETIME NULL COMMENT '退款完成时间',
  `closed_at` DATETIME NULL COMMENT '订单关闭时间',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '最后更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_package_orders_no` (`order_no`),
  UNIQUE KEY `uk_package_orders_user_idempotency` (`user_id`, `idempotency_key`),
  UNIQUE KEY `uk_package_orders_external_trade` (`external_trade_no`),
  KEY `idx_package_orders_user_status_created` (`user_id`, `status`, `created_at`),
  KEY `idx_package_orders_package_created` (`package_id`, `created_at`),
  KEY `idx_package_orders_status_paid` (`status`, `paid_at`, `package_id`, `product_id`),
  KEY `idx_package_orders_status_refunded` (`status`, `refunded_at`, `package_id`, `product_id`),
  CONSTRAINT `chk_package_orders_unit_price` CHECK (`unit_price` >= 0),
  CONSTRAINT `chk_package_orders_quantity` CHECK (`quantity` > 0),
  CONSTRAINT `chk_package_orders_total_units` CHECK (`total_units` > 0),
  CONSTRAINT `chk_package_orders_validity_days` CHECK (`validity_days` > 0),
  CONSTRAINT `chk_package_orders_total_amount` CHECK (`total_amount` >= 0),
  CONSTRAINT `chk_package_orders_payment_fee` CHECK (`payment_fee` >= 0),
  CONSTRAINT `fk_package_orders_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_package_orders_package` FOREIGN KEY (`package_id`) REFERENCES `api_packages` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_package_orders_product` FOREIGN KEY (`product_id`) REFERENCES `api_products` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='API 套餐购买订单表';

CREATE TABLE IF NOT EXISTS `user_packages` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '用户套餐实例主键 ID',
  `entitlement_no` VARCHAR(40) NOT NULL COMMENT '用户套餐实例编号',
  `order_id` BIGINT UNSIGNED NOT NULL COMMENT '来源套餐订单 ID',
  `user_id` BIGINT UNSIGNED NOT NULL COMMENT '所属用户 ID',
  `package_id` BIGINT UNSIGNED NOT NULL COMMENT '来源套餐定义 ID',
  `product_id` BIGINT UNSIGNED NOT NULL COMMENT '适用的 API 商品 ID',
  `package_name_snapshot` VARCHAR(128) NOT NULL COMMENT '购买时套餐名称快照',
  `paid_amount` DECIMAL(20,6) NOT NULL COMMENT '本套餐实例实付金额',
  `payment_fee` DECIMAL(20,6) NOT NULL DEFAULT 0.000000 COMMENT '本套餐实例支付手续费',
  `total_units` BIGINT UNSIGNED NOT NULL COMMENT '发放总次数',
  `available_units` BIGINT UNSIGNED NOT NULL COMMENT '当前可用次数',
  `reserved_units` BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '已预占待确认次数',
  `consumed_units` BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '已确认消耗次数',
  `expired_units` BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '到期失效次数',
  `refunded_units` BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '退款回收次数',
  `unit_revenue` DECIMAL(20,6) NOT NULL COMMENT '单次调用分摊收入',
  `unit_payment_fee` DECIMAL(20,6) NOT NULL DEFAULT 0.000000 COMMENT '单次调用分摊支付手续费',
  `effective_at` DATETIME NOT NULL COMMENT '套餐生效时间',
  `expires_at` DATETIME NOT NULL COMMENT '套餐过期时间',
  `status` VARCHAR(20) NOT NULL DEFAULT 'active' COMMENT '套餐状态：active/exhausted/expired/refunded',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '最后更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_user_packages_entitlement_no` (`entitlement_no`),
  UNIQUE KEY `uk_user_packages_order` (`order_id`),
  KEY `idx_user_packages_select` (`user_id`, `product_id`, `status`, `expires_at`, `id`),
  KEY `idx_user_packages_package_created` (`package_id`, `created_at`),
  CONSTRAINT `chk_user_packages_paid_amount` CHECK (`paid_amount` >= 0),
  CONSTRAINT `chk_user_packages_payment_fee` CHECK (`payment_fee` >= 0),
  CONSTRAINT `chk_user_packages_total_units` CHECK (`total_units` > 0),
  CONSTRAINT `chk_user_packages_unit_revenue` CHECK (`unit_revenue` >= 0),
  CONSTRAINT `chk_user_packages_unit_payment_fee` CHECK (`unit_payment_fee` >= 0),
  CONSTRAINT `chk_user_packages_unit_balance` CHECK (
    `total_units` = `available_units` + `reserved_units` + `consumed_units` + `expired_units` + `refunded_units`
  ),
  CONSTRAINT `chk_user_packages_expiry` CHECK (`expires_at` > `effective_at`),
  CONSTRAINT `fk_user_packages_order` FOREIGN KEY (`order_id`) REFERENCES `package_orders` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_user_packages_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_user_packages_package` FOREIGN KEY (`package_id`) REFERENCES `api_packages` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_user_packages_product` FOREIGN KEY (`product_id`) REFERENCES `api_products` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='用户已购买 API 套餐实例表';

CREATE TABLE IF NOT EXISTS `wallets` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '钱包主键 ID',
  `user_id` BIGINT UNSIGNED NOT NULL COMMENT '所属用户 ID',
  `balance` DECIMAL(20,6) NOT NULL DEFAULT 0.000000 COMMENT '可用余额',
  `frozen_balance` DECIMAL(20,6) NOT NULL DEFAULT 0.000000 COMMENT '冻结余额',
  `currency` CHAR(3) NOT NULL DEFAULT 'CNY' COMMENT '币种代码',
  `status` VARCHAR(20) NOT NULL DEFAULT 'active' COMMENT '钱包状态',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '最后更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_wallets_user` (`user_id`),
  CONSTRAINT `fk_wallets_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='用户钱包表';

CREATE TABLE IF NOT EXISTS `recharge_orders` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '充值订单主键 ID',
  `order_no` VARCHAR(40) NOT NULL COMMENT '平台充值订单号',
  `user_id` BIGINT UNSIGNED NOT NULL COMMENT '充值用户 ID',
  `idempotency_key` VARCHAR(128) NULL COMMENT '充值请求幂等键，同一用户不可重复处理',
  `amount` DECIMAL(20,6) NOT NULL COMMENT '充值金额',
  `payment_fee` DECIMAL(20,6) NOT NULL DEFAULT 0.000000 COMMENT '支付渠道手续费',
  `payment_method` VARCHAR(32) NULL COMMENT '支付方式',
  `status` VARCHAR(20) NOT NULL DEFAULT 'pending' COMMENT '订单状态：pending/paid/closed/refunded',
  `external_trade_no` VARCHAR(128) NULL COMMENT '第三方支付交易号',
  `paid_at` DATETIME NULL COMMENT '支付完成时间',
  `refunded_at` DATETIME NULL COMMENT '充值原路退款完成时间',
  `closed_at` DATETIME NULL COMMENT '订单关闭时间',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '最后更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_recharge_orders_no` (`order_no`),
  UNIQUE KEY `uk_recharge_orders_user_idempotency` (`user_id`, `idempotency_key`),
  UNIQUE KEY `uk_recharge_orders_external_trade` (`external_trade_no`),
  KEY `idx_recharge_orders_user_status` (`user_id`, `status`, `created_at`),
  CONSTRAINT `fk_recharge_orders_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='余额充值订单表';

CREATE TABLE IF NOT EXISTS `payment_attempts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '支付尝试主键 ID',
  `payment_no` VARCHAR(40) NOT NULL COMMENT '平台支付单号',
  `business_type` VARCHAR(20) NOT NULL COMMENT '业务类型：recharge/package',
  `business_order_id` BIGINT UNSIGNED NOT NULL COMMENT '业务订单主键 ID',
  `business_order_no` VARCHAR(40) NOT NULL COMMENT '业务订单号快照',
  `user_id` BIGINT UNSIGNED NOT NULL COMMENT '付款用户 ID',
  `channel` VARCHAR(20) NOT NULL COMMENT '支付渠道：alipay/wechat',
  `product_code` VARCHAR(40) NULL COMMENT '支付产品编码：alipay.native/alipay.page/alipay.wap/wechat.native/wechat.h5/wechat.jsapi/wechat.app',
  `amount` DECIMAL(20,6) NOT NULL COMMENT '应付金额',
  `currency` CHAR(3) NOT NULL DEFAULT 'CNY' COMMENT '支付币种代码',
  `status` VARCHAR(32) NOT NULL DEFAULT 'creating' COMMENT '支付状态：creating/pending/settlement_pending/paid/closed/failed',
  `provider_prepay_id` VARCHAR(128) NULL COMMENT '渠道预支付标识',
  `provider_trade_no` VARCHAR(128) NULL COMMENT '渠道支付交易号',
  `pay_url` TEXT NULL COMMENT '渠道支付跳转内容：Native 为二维码 URL，电脑网站支付为收银台 HTML',
  `notification_id` VARCHAR(128) NULL COMMENT '最近渠道通知唯一标识',
  `notification_digest` CHAR(64) NULL COMMENT '最近渠道通知 SHA-256 摘要',
  `provider_summary` JSON NULL COMMENT '递归脱敏后的渠道响应摘要',
  `last_error_code` VARCHAR(64) NULL COMMENT '最后稳定错误码',
  `last_error_message` VARCHAR(500) NULL COMMENT '最后中文错误说明',
  `query_attempts` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '主动查单累计次数',
  `expires_at` DATETIME NULL COMMENT '渠道支付过期时间',
  `paid_at` DATETIME NULL COMMENT '渠道支付确认时间',
  `closed_at` DATETIME NULL COMMENT '支付关闭时间',
  `last_queried_at` DATETIME NULL COMMENT '最近主动查单时间',
  `next_query_at` DATETIME NULL COMMENT '下次允许主动查单时间',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '最后更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_payment_attempts_no` (`payment_no`),
  UNIQUE KEY `uk_payment_attempts_business_order` (`business_type`, `business_order_id`),
  UNIQUE KEY `uk_payment_attempts_provider_trade` (`provider_trade_no`),
  KEY `idx_payment_attempts_reconcile` (`status`, `next_query_at`, `id`),
  KEY `idx_payment_attempts_user_created` (`user_id`, `created_at`, `id`),
  KEY `idx_payment_attempts_product_status` (`product_code`, `status`, `created_at`),
  CONSTRAINT `chk_payment_attempts_amount` CHECK (`amount` > 0),
  CONSTRAINT `chk_payment_attempts_business_type` CHECK (`business_type` IN ('recharge', 'package')),
  CONSTRAINT `chk_payment_attempts_channel` CHECK (`channel` IN ('alipay', 'wechat')),
  CONSTRAINT `chk_payment_attempts_status` CHECK (`status` IN ('creating', 'pending', 'settlement_pending', 'paid', 'closed', 'failed')),
  CONSTRAINT `fk_payment_attempts_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='第三方支付尝试表';

CREATE TABLE IF NOT EXISTS `payment_refunds` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '支付退款主键 ID',
  `refund_no` VARCHAR(40) NOT NULL COMMENT '平台退款单号',
  `payment_attempt_id` BIGINT UNSIGNED NOT NULL COMMENT '原支付尝试 ID',
  `business_type` VARCHAR(20) NOT NULL COMMENT '业务类型：recharge/package',
  `business_order_id` BIGINT UNSIGNED NOT NULL COMMENT '业务订单主键 ID',
  `business_order_no` VARCHAR(40) NOT NULL COMMENT '业务订单号快照',
  `user_id` BIGINT UNSIGNED NOT NULL COMMENT '退款所属用户 ID',
  `operator_user_id` BIGINT UNSIGNED NULL COMMENT '发起退款的后台用户 ID',
  `amount` DECIMAL(20,6) NOT NULL COMMENT '申请原路退款金额',
  `currency` CHAR(3) NOT NULL DEFAULT 'CNY' COMMENT '退款币种代码',
  `reason` VARCHAR(500) NOT NULL COMMENT '退款原因',
  `status` VARCHAR(32) NOT NULL DEFAULT 'created' COMMENT '退款状态：created/processing/local_settlement_failed/succeeded/failed/closed',
  `wallet_reserved` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '充值退款金额是否已在用户钱包中预占',
  `provider_refund_no` VARCHAR(128) NULL COMMENT '渠道退款单号',
  `notification_id` VARCHAR(128) NULL COMMENT '最近退款通知唯一标识',
  `notification_digest` CHAR(64) NULL COMMENT '最近退款通知 SHA-256 摘要',
  `provider_summary` JSON NULL COMMENT '递归脱敏后的渠道退款摘要',
  `last_error_code` VARCHAR(64) NULL COMMENT '最后稳定错误码',
  `last_error_message` VARCHAR(500) NULL COMMENT '最后中文错误说明',
  `query_attempts` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '退款主动查询累计次数',
  `requested_at` DATETIME NULL COMMENT '向渠道提交退款时间',
  `succeeded_at` DATETIME NULL COMMENT '渠道退款及本地冲正确认时间',
  `failed_at` DATETIME NULL COMMENT '退款明确失败时间',
  `last_queried_at` DATETIME NULL COMMENT '最近退款主动查询时间',
  `next_query_at` DATETIME NULL COMMENT '下次允许退款查询时间',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '最后更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_payment_refunds_no` (`refund_no`),
  UNIQUE KEY `uk_payment_refunds_attempt` (`payment_attempt_id`),
  UNIQUE KEY `uk_payment_refunds_provider_refund` (`provider_refund_no`),
  KEY `idx_payment_refunds_reconcile` (`status`, `next_query_at`, `id`),
  KEY `idx_payment_refunds_user_created` (`user_id`, `created_at`, `id`),
  CONSTRAINT `chk_payment_refunds_amount` CHECK (`amount` > 0),
  CONSTRAINT `chk_payment_refunds_business_type` CHECK (`business_type` IN ('recharge', 'package')),
  CONSTRAINT `chk_payment_refunds_status` CHECK (`status` IN ('created', 'processing', 'local_settlement_failed', 'succeeded', 'failed', 'closed')),
  CONSTRAINT `fk_payment_refunds_attempt` FOREIGN KEY (`payment_attempt_id`) REFERENCES `payment_attempts` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_payment_refunds_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_payment_refunds_operator` FOREIGN KEY (`operator_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='第三方原路退款记录表';

CREATE TABLE IF NOT EXISTS `wallet_ledger` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '钱包流水主键 ID',
  `wallet_id` BIGINT UNSIGNED NOT NULL COMMENT '钱包 ID',
  `user_id` BIGINT UNSIGNED NOT NULL COMMENT '用户 ID',
  `entry_type` VARCHAR(32) NOT NULL COMMENT '流水类型：recharge/consume/refund/adjust',
  `amount` DECIMAL(20,6) NOT NULL COMMENT '本次变动金额，收入为正、支出为负',
  `balance_before` DECIMAL(20,6) NOT NULL COMMENT '变动前余额',
  `balance_after` DECIMAL(20,6) NOT NULL COMMENT '变动后余额',
  `reference_type` VARCHAR(32) NULL COMMENT '关联业务类型',
  `reference_id` BIGINT UNSIGNED NULL COMMENT '关联业务 ID',
  `idempotency_key` VARCHAR(128) NULL COMMENT '账务幂等键',
  `remark` VARCHAR(255) NULL COMMENT '流水备注',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '流水创建时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_wallet_ledger_idempotency` (`idempotency_key`),
  KEY `idx_wallet_ledger_user_created` (`user_id`, `created_at`),
  KEY `idx_wallet_ledger_reference` (`reference_type`, `reference_id`),
  CONSTRAINT `fk_wallet_ledger_wallet` FOREIGN KEY (`wallet_id`) REFERENCES `wallets` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_wallet_ledger_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='钱包不可变流水表';

CREATE TABLE IF NOT EXISTS `api_call_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '调用记录主键 ID',
  `request_id` VARCHAR(64) NOT NULL COMMENT '平台请求 ID',
  `idempotency_key` VARCHAR(128) NULL COMMENT '下游幂等键',
  `request_fingerprint` CHAR(64) NULL COMMENT '规范化请求体 SHA-256 指纹，用于幂等键复用校验',
  `user_id` BIGINT UNSIGNED NOT NULL COMMENT '调用用户 ID',
  `api_key_id` BIGINT UNSIGNED NULL COMMENT '使用的 API Key ID',
  `product_id` BIGINT UNSIGNED NOT NULL COMMENT 'API 商品 ID',
  `customer_type` VARCHAR(32) NOT NULL DEFAULT 'retail' COMMENT '计价客户类型：retail/channel',
  `billing_source` VARCHAR(20) NOT NULL DEFAULT 'balance' COMMENT '计费来源：balance/package',
  `user_package_id` BIGINT UNSIGNED NULL COMMENT '实际扣减的用户套餐实例 ID',
  `provider_id` BIGINT UNSIGNED NULL COMMENT '实际调用的供应商 ID',
  `http_status` SMALLINT UNSIGNED NULL COMMENT '对外 HTTP 状态码',
  `result_code` VARCHAR(64) NOT NULL COMMENT '平台统一业务结果码',
  `status` VARCHAR(20) NOT NULL DEFAULT 'pending' COMMENT '调用状态：pending/success/failed/refunded',
  `selling_amount` DECIMAL(20,6) NOT NULL DEFAULT 0.000000 COMMENT '向用户收取的金额',
  `provider_cost` DECIMAL(20,6) NOT NULL DEFAULT 0.000000 COMMENT '上游实际成本',
  `payment_fee` DECIMAL(20,6) NOT NULL DEFAULT 0.000000 COMMENT '本次支付分摊手续费',
  `platform_profit` DECIMAL(20,6) NOT NULL DEFAULT 0.000000 COMMENT '平台毛利',
  `refund_amount` DECIMAL(20,6) NOT NULL DEFAULT 0.000000 COMMENT '已退款金额',
  `latency_ms` INT UNSIGNED NULL COMMENT '调用耗时（毫秒）',
  `provider_request_id` VARCHAR(128) NULL COMMENT '上游请求 ID',
  `details_status` VARCHAR(20) NOT NULL DEFAULT 'none' COMMENT '请求响应详情状态：none/hot/archived',
  `error_message` VARCHAR(500) NULL COMMENT '内部错误摘要',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '调用开始时间',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '最后更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_api_call_logs_request_id` (`request_id`),
  UNIQUE KEY `uk_api_call_logs_user_key_idempotency` (`user_id`, `api_key_id`, `idempotency_key`),
  KEY `idx_api_call_logs_user_created` (`user_id`, `created_at`, `id`),
  KEY `idx_api_call_logs_user_product_created` (`user_id`, `product_id`, `created_at`, `id`),
  KEY `idx_api_call_logs_status_created` (`status`, `created_at`, `id`),
  KEY `idx_api_call_logs_product_status` (`product_id`, `status`, `created_at`, `id`),
  KEY `idx_api_call_logs_provider_created` (`provider_id`, `created_at`, `id`),
  KEY `idx_api_call_logs_user_package_created` (`user_package_id`, `created_at`, `id`),
  KEY `idx_api_call_logs_created_id` (`created_at`, `id`),
  CONSTRAINT `fk_api_call_logs_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_api_call_logs_key` FOREIGN KEY (`api_key_id`) REFERENCES `api_keys` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_api_call_logs_product` FOREIGN KEY (`product_id`) REFERENCES `api_products` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_api_call_logs_user_package` FOREIGN KEY (`user_package_id`) REFERENCES `user_packages` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_api_call_logs_provider` FOREIGN KEY (`provider_id`) REFERENCES `providers` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='API 调用与成本日志表';

CREATE TABLE IF NOT EXISTS `api_call_payloads` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '调用详情主键 ID',
  `call_id` BIGINT UNSIGNED NOT NULL COMMENT 'API 调用记录 ID',
  `request_snapshot` JSON NULL COMMENT '用户提交给平台的原始请求快照',
  `response_snapshot` JSON NULL COMMENT '平台最终返回给用户的原始响应快照',
  `upstream_request_snapshot` JSON NULL COMMENT '发往上游的请求摘要，凭证和值已脱敏',
  `upstream_http_status` SMALLINT UNSIGNED NULL COMMENT '上游原始 HTTP 状态码',
  `upstream_response_headers` JSON NULL COMMENT '上游原始响应头',
  `upstream_response_body` LONGTEXT NULL COMMENT '上游原始响应体，按原始字节内容保存',
  `upstream_response_size_bytes` INT UNSIGNED NULL COMMENT '上游原始响应体大小（字节）',
  `upstream_response_is_json` TINYINT(1) NULL COMMENT '上游响应是否可解析为 JSON',
  `upstream_transport_error` VARCHAR(500) NULL COMMENT '上游连接或传输错误摘要',
  `payload_size_bytes` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '详情 JSON 大小（字节）',
  `archived_at` DATETIME NULL COMMENT '详情归档时间，归档后可迁移到对象存储',
  `archive_path` VARCHAR(500) NULL COMMENT '归档文件相对路径',
  `archive_line` INT UNSIGNED NULL COMMENT '归档文件中的 NDJSON 行号',
  `archive_checksum` CHAR(64) NULL COMMENT '归档 NDJSON 行 SHA-256 校验值',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '最后更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_api_call_payloads_call` (`call_id`),
  KEY `idx_api_call_payloads_archived` (`archived_at`, `created_at`),
  CONSTRAINT `fk_api_call_payloads_call` FOREIGN KEY (`call_id`) REFERENCES `api_call_logs` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='API 调用请求响应详情表';

CREATE TABLE IF NOT EXISTS `payload_archive_batches` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '归档批次主键 ID',
  `batch_no` VARCHAR(64) NOT NULL COMMENT '归档批次唯一编号',
  `disk` VARCHAR(64) NOT NULL COMMENT '归档文件所在 Laravel 存储磁盘',
  `archive_path` VARCHAR(500) NOT NULL COMMENT '归档文件相对路径',
  `payload_count` BIGINT UNSIGNED NOT NULL COMMENT '批次包含的调用详情数量',
  `original_size_bytes` BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '归档文件压缩前字节数',
  `storage_size_bytes` BIGINT UNSIGNED NULL COMMENT '归档文件实际存储字节数，历史回填可能为空',
  `content_checksum` CHAR(64) NULL COMMENT '归档压缩文件 SHA-256 校验值',
  `first_payload_id` BIGINT UNSIGNED NULL COMMENT '批次首个调用详情 ID',
  `last_payload_id` BIGINT UNSIGNED NULL COMMENT '批次末个调用详情 ID',
  `status` VARCHAR(20) NOT NULL DEFAULT 'completed' COMMENT '批次状态：completed/failed',
  `completed_at` DATETIME NULL COMMENT '归档批次完成时间',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '最后更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_payload_archive_batches_no` (`batch_no`),
  UNIQUE KEY `uk_payload_archive_batches_disk_path` (`disk`, `archive_path`),
  KEY `idx_payload_archive_batches_path_status` (`archive_path`, `status`, `completed_at`),
  KEY `idx_payload_archive_batches_status_time` (`status`, `completed_at`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='调用详情归档批次元数据表，避免状态页扫描百万级详情记录';

CREATE TABLE IF NOT EXISTS `package_quota_ledger` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '套餐额度流水主键 ID',
  `user_package_id` BIGINT UNSIGNED NOT NULL COMMENT '用户套餐实例 ID',
  `user_id` BIGINT UNSIGNED NOT NULL COMMENT '额度所属用户 ID',
  `product_id` BIGINT UNSIGNED NOT NULL COMMENT '适用的 API 商品 ID',
  `call_id` BIGINT UNSIGNED NULL COMMENT '关联 API 调用记录 ID',
  `order_id` BIGINT UNSIGNED NULL COMMENT '关联套餐订单 ID',
  `entry_type` VARCHAR(32) NOT NULL COMMENT '流水类型：grant/reserve/consume/release/expire/adjust/refund',
  `units` BIGINT NOT NULL COMMENT '本次操作次数，人工调整时允许负数',
  `available_before` BIGINT UNSIGNED NOT NULL COMMENT '操作前可用次数',
  `available_after` BIGINT UNSIGNED NOT NULL COMMENT '操作后可用次数',
  `reserved_before` BIGINT UNSIGNED NOT NULL COMMENT '操作前预占次数',
  `reserved_after` BIGINT UNSIGNED NOT NULL COMMENT '操作后预占次数',
  `consumed_before` BIGINT UNSIGNED NOT NULL COMMENT '操作前已消费次数',
  `consumed_after` BIGINT UNSIGNED NOT NULL COMMENT '操作后已消费次数',
  `expired_before` BIGINT UNSIGNED NOT NULL COMMENT '操作前已过期次数',
  `expired_after` BIGINT UNSIGNED NOT NULL COMMENT '操作后已过期次数',
  `refunded_before` BIGINT UNSIGNED NOT NULL COMMENT '操作前已退款次数',
  `refunded_after` BIGINT UNSIGNED NOT NULL COMMENT '操作后已退款次数',
  `allocated_revenue` DECIMAL(20,6) NOT NULL DEFAULT 0.000000 COMMENT '本次消耗或过期确认的分摊收入',
  `allocated_payment_fee` DECIMAL(20,6) NOT NULL DEFAULT 0.000000 COMMENT '本次分摊的支付手续费',
  `idempotency_key` VARCHAR(128) NOT NULL COMMENT '额度操作幂等键',
  `operator_user_id` BIGINT UNSIGNED NULL COMMENT '后台人工操作人用户 ID',
  `reason` VARCHAR(500) NULL COMMENT '操作原因或备注',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '流水创建时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_package_quota_ledger_idempotency` (`idempotency_key`),
  KEY `idx_package_quota_ledger_package_created` (`user_package_id`, `created_at`, `id`),
  KEY `idx_package_quota_ledger_user_created` (`user_id`, `created_at`, `id`),
  KEY `idx_package_quota_ledger_product_created` (`product_id`, `created_at`, `id`),
  KEY `idx_package_quota_ledger_call_type` (`call_id`, `entry_type`),
  KEY `idx_package_quota_ledger_type_created` (`entry_type`, `created_at`, `user_package_id`, `product_id`),
  CONSTRAINT `chk_package_quota_ledger_allocated_revenue` CHECK (`allocated_revenue` >= 0),
  CONSTRAINT `chk_package_quota_ledger_allocated_payment_fee` CHECK (`allocated_payment_fee` >= 0),
  CONSTRAINT `fk_package_quota_ledger_package` FOREIGN KEY (`user_package_id`) REFERENCES `user_packages` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_package_quota_ledger_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_package_quota_ledger_product` FOREIGN KEY (`product_id`) REFERENCES `api_products` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_package_quota_ledger_call` FOREIGN KEY (`call_id`) REFERENCES `api_call_logs` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_package_quota_ledger_order` FOREIGN KEY (`order_id`) REFERENCES `package_orders` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_package_quota_ledger_operator` FOREIGN KEY (`operator_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='套餐次数不可变额度流水表';

CREATE TABLE IF NOT EXISTS `api_call_daily_stats` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '日统计主键 ID',
  `stat_date` DATE NOT NULL COMMENT '统计日期',
  `product_id` BIGINT UNSIGNED NOT NULL COMMENT 'API 商品 ID',
  `customer_type` VARCHAR(32) NOT NULL DEFAULT 'retail' COMMENT '客户类型',
  `total_calls` BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '调用总次数',
  `success_calls` BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '成功调用次数',
  `failed_calls` BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '失败调用次数',
  `refunded_calls` BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '退款调用次数',
  `selling_amount` DECIMAL(20,6) NOT NULL DEFAULT 0.000000 COMMENT '销售金额汇总',
  `provider_cost` DECIMAL(20,6) NOT NULL DEFAULT 0.000000 COMMENT '上游成本汇总',
  `payment_fee` DECIMAL(20,6) NOT NULL DEFAULT 0.000000 COMMENT '支付手续费汇总',
  `platform_profit` DECIMAL(20,6) NOT NULL DEFAULT 0.000000 COMMENT '平台毛利汇总',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '最后汇总时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_api_call_daily_stats_dimension` (`stat_date`, `product_id`, `customer_type`),
  KEY `idx_api_call_daily_stats_product_date` (`product_id`, `stat_date`),
  KEY `idx_api_call_daily_stats_date` (`stat_date`),
  CONSTRAINT `fk_api_call_daily_stats_product` FOREIGN KEY (`product_id`) REFERENCES `api_products` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='API 调用按日汇总表';

CREATE TABLE IF NOT EXISTS `api_provider_daily_stats` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '供应商日统计主键 ID',
  `stat_date` DATE NOT NULL COMMENT '统计日期',
  `product_id` BIGINT UNSIGNED NOT NULL COMMENT 'API 商品 ID',
  `provider_id` BIGINT UNSIGNED NOT NULL COMMENT '供应商 ID',
  `customer_type` VARCHAR(32) NOT NULL DEFAULT 'retail' COMMENT '客户类型',
  `total_calls` BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '调用总次数',
  `success_calls` BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '成功调用次数',
  `failed_calls` BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '失败调用次数',
  `latency_total_ms` BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '总耗时（毫秒）',
  `latency_max_ms` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '最大耗时（毫秒）',
  `provider_cost` DECIMAL(20,6) NOT NULL DEFAULT 0.000000 COMMENT '上游成本汇总',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '最后汇总时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_api_provider_daily_stats_dimension` (`stat_date`, `product_id`, `provider_id`, `customer_type`),
  KEY `idx_api_provider_daily_stats_provider_date` (`provider_id`, `stat_date`),
  KEY `idx_api_provider_daily_stats_product_date` (`product_id`, `stat_date`),
  CONSTRAINT `fk_api_provider_daily_stats_product` FOREIGN KEY (`product_id`) REFERENCES `api_products` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_api_provider_daily_stats_provider` FOREIGN KEY (`provider_id`) REFERENCES `providers` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='供应商 API 调用按日汇总表';

CREATE TABLE IF NOT EXISTS `api_package_daily_stats` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '套餐日统计主键 ID',
  `stat_date` DATE NOT NULL COMMENT '统计日期',
  `package_id` BIGINT UNSIGNED NOT NULL COMMENT '套餐定义 ID',
  `product_id` BIGINT UNSIGNED NOT NULL COMMENT 'API 商品 ID',
  `sold_orders` BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '支付成功订单数',
  `sold_units` BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '售出调用次数',
  `paid_amount` DECIMAL(20,6) NOT NULL DEFAULT 0.000000 COMMENT '套餐实付金额汇总',
  `consumed_units` BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '确认消耗次数',
  `expired_units` BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '到期失效次数',
  `refunded_orders` BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '退款订单数',
  `allocated_revenue` DECIMAL(20,6) NOT NULL DEFAULT 0.000000 COMMENT '实际消耗分摊收入',
  `breakage_revenue` DECIMAL(20,6) NOT NULL DEFAULT 0.000000 COMMENT '到期未使用额度失效收入',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '最后汇总时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_api_package_daily_stats_dimension` (`stat_date`, `package_id`, `product_id`),
  KEY `idx_api_package_daily_stats_package_date` (`package_id`, `stat_date`),
  KEY `idx_api_package_daily_stats_product_date` (`product_id`, `stat_date`),
  CONSTRAINT `fk_api_package_daily_stats_package` FOREIGN KEY (`package_id`) REFERENCES `api_packages` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_api_package_daily_stats_product` FOREIGN KEY (`product_id`) REFERENCES `api_products` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='API 套餐销售与消耗按日汇总表';

CREATE TABLE IF NOT EXISTS `api_user_daily_stats` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '用户日统计主键 ID',
  `stat_date` DATE NOT NULL COMMENT '统计日期',
  `user_id` BIGINT UNSIGNED NOT NULL COMMENT '用户 ID',
  `customer_type` VARCHAR(32) NOT NULL DEFAULT 'retail' COMMENT '客户类型：retail/channel',
  `total_calls` BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '调用总次数',
  `success_calls` BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '成功调用次数',
  `spend_amount` DECIMAL(20,6) NOT NULL DEFAULT 0.000000 COMMENT '成功调用消费金额',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '最后汇总时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_api_user_daily_stats_dimension` (`stat_date`, `user_id`, `customer_type`),
  KEY `idx_api_user_daily_stats_user_date` (`user_id`, `stat_date`),
  KEY `idx_api_user_daily_stats_date_user` (`stat_date`, `user_id`),
  CONSTRAINT `fk_api_user_daily_stats_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='用户 API 调用按日汇总表';

CREATE TABLE IF NOT EXISTS `commission_rules` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '佣金规则主键 ID',
  `level` TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT '分销层级',
  `customer_type` VARCHAR(32) NOT NULL DEFAULT 'retail' COMMENT '适用客户类型',
  `base_type` VARCHAR(20) NOT NULL DEFAULT 'profit' COMMENT '计算基数类型：profit 等',
  `rate` DECIMAL(10,6) NOT NULL DEFAULT 0.000000 COMMENT '佣金比例，例如 0.2 表示 20%',
  `min_amount` DECIMAL(20,6) NOT NULL DEFAULT 0.000000 COMMENT '参与分润的最低基数金额',
  `status` VARCHAR(20) NOT NULL DEFAULT 'active' COMMENT '规则状态',
  `effective_from` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '规则生效时间',
  `effective_to` DATETIME NULL COMMENT '规则失效时间',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '最后更新时间',
  PRIMARY KEY (`id`),
  KEY `idx_commission_rules_lookup` (`level`, `customer_type`, `status`, `effective_from`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='分销佣金规则表';

CREATE TABLE IF NOT EXISTS `commission_ledger` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '佣金流水主键 ID',
  `beneficiary_user_id` BIGINT UNSIGNED NOT NULL COMMENT '获得佣金的推广者 ID',
  `source_user_id` BIGINT UNSIGNED NOT NULL COMMENT '产生消费的用户 ID',
  `source_call_id` BIGINT UNSIGNED NOT NULL COMMENT '来源 API 调用记录 ID',
  `rule_id` BIGINT UNSIGNED NULL COMMENT '使用的佣金规则 ID',
  `level` TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT '佣金分销层级',
  `base_amount` DECIMAL(20,6) NOT NULL DEFAULT 0.000000 COMMENT '佣金计算基数',
  `rate` DECIMAL(10,6) NOT NULL DEFAULT 0.000000 COMMENT '实际应用的佣金比例',
  `amount` DECIMAL(20,6) NOT NULL DEFAULT 0.000000 COMMENT '佣金金额',
  `status` VARCHAR(20) NOT NULL DEFAULT 'frozen' COMMENT '佣金状态：frozen/available/settled/cancelled',
  `available_at` DATETIME NULL COMMENT '佣金转为可提现时间',
  `settled_at` DATETIME NULL COMMENT '佣金结算时间',
  `reversal_of_id` BIGINT UNSIGNED NULL COMMENT '被冲正的原佣金流水 ID',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '最后更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_commission_source_level_beneficiary` (`source_call_id`, `level`, `beneficiary_user_id`, `reversal_of_id`),
  KEY `idx_commission_beneficiary_status` (`beneficiary_user_id`, `status`, `created_at`),
  CONSTRAINT `fk_commission_beneficiary` FOREIGN KEY (`beneficiary_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_commission_source_user` FOREIGN KEY (`source_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_commission_source_call` FOREIGN KEY (`source_call_id`) REFERENCES `api_call_logs` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_commission_rule` FOREIGN KEY (`rule_id`) REFERENCES `commission_rules` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_commission_reversal` FOREIGN KEY (`reversal_of_id`) REFERENCES `commission_ledger` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='推广佣金不可变流水表';

CREATE TABLE IF NOT EXISTS `payout_requests` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '提现申请主键 ID',
  `request_no` VARCHAR(40) NOT NULL COMMENT '平台提现申请单号',
  `user_id` BIGINT UNSIGNED NOT NULL COMMENT '申请提现的用户 ID',
  `amount` DECIMAL(20,6) NOT NULL COMMENT '申请提现金额',
  `fee` DECIMAL(20,6) NOT NULL DEFAULT 0.000000 COMMENT '提现手续费',
  `payout_method` VARCHAR(32) NOT NULL COMMENT '提现方式',
  `payout_account_masked` VARCHAR(255) NULL COMMENT '脱敏后的收款账户',
  `status` VARCHAR(20) NOT NULL DEFAULT 'pending' COMMENT '状态：pending/approved/rejected/paid/failed',
  `reviewer_user_id` BIGINT UNSIGNED NULL COMMENT '审核人用户 ID',
  `reviewed_at` DATETIME NULL COMMENT '审核时间',
  `paid_at` DATETIME NULL COMMENT '打款完成时间',
  `external_trade_no` VARCHAR(128) NULL COMMENT '第三方打款交易号',
  `remark` VARCHAR(500) NULL COMMENT '审核或打款备注',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '申请时间',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '最后更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_payout_requests_no` (`request_no`),
  UNIQUE KEY `uk_payout_requests_external_trade` (`external_trade_no`),
  KEY `idx_payout_requests_user_status` (`user_id`, `status`, `created_at`),
  CONSTRAINT `fk_payout_requests_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_payout_requests_reviewer` FOREIGN KEY (`reviewer_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='推广佣金提现申请表';

CREATE TABLE IF NOT EXISTS `payout_request_items` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '提现明细主键 ID',
  `payout_request_id` BIGINT UNSIGNED NOT NULL COMMENT '提现申请 ID',
  `commission_ledger_id` BIGINT UNSIGNED NOT NULL COMMENT '关联佣金流水 ID',
  `amount` DECIMAL(20,6) NOT NULL COMMENT '本次提现对应的佣金金额',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_payout_request_items_pair` (`payout_request_id`, `commission_ledger_id`),
  UNIQUE KEY `uk_payout_request_items_commission` (`commission_ledger_id`),
  CONSTRAINT `fk_payout_request_items_request` FOREIGN KEY (`payout_request_id`) REFERENCES `payout_requests` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_payout_request_items_commission` FOREIGN KEY (`commission_ledger_id`) REFERENCES `commission_ledger` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='提现申请与佣金流水关联表';

CREATE TABLE IF NOT EXISTS `personal_access_tokens` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '登录令牌主键 ID',
  `tokenable_type` VARCHAR(255) NOT NULL COMMENT '令牌所属模型类型',
  `tokenable_id` BIGINT UNSIGNED NOT NULL COMMENT '令牌所属用户 ID',
  `name` TEXT NOT NULL COMMENT '令牌用途名称',
  `token` CHAR(64) NOT NULL COMMENT 'Sanctum 令牌 SHA-256 哈希',
  `abilities` TEXT NULL COMMENT '令牌权限能力 JSON',
  `last_used_at` TIMESTAMP NULL COMMENT '最近使用时间',
  `expires_at` TIMESTAMP NULL COMMENT '令牌过期时间',
  `created_at` TIMESTAMP NULL COMMENT '创建时间',
  `updated_at` TIMESTAMP NULL COMMENT '最后更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_personal_access_tokens_token` (`token`),
  KEY `idx_personal_access_tokens_owner` (`tokenable_type`, `tokenable_id`),
  KEY `idx_personal_access_tokens_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='控制台短期访问令牌表';

CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '审计日志主键 ID',
  `operator_user_id` BIGINT UNSIGNED NULL COMMENT '操作用户 ID，系统任务时为空',
  `action` VARCHAR(128) NOT NULL COMMENT '操作动作编码',
  `target_type` VARCHAR(64) NOT NULL COMMENT '操作对象类型',
  `target_id` BIGINT UNSIGNED NULL COMMENT '操作对象主键 ID',
  `request_id` VARCHAR(64) NULL COMMENT '关联请求 ID',
  `ip_address` VARCHAR(45) NULL COMMENT '操作来源 IP 地址',
  `before_snapshot` JSON NULL COMMENT '变更前脱敏快照',
  `after_snapshot` JSON NULL COMMENT '变更后脱敏快照',
  `remark` VARCHAR(500) NULL COMMENT '操作说明',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  PRIMARY KEY (`id`),
  KEY `idx_audit_logs_operator_created` (`operator_user_id`, `created_at`),
  KEY `idx_audit_logs_target` (`target_type`, `target_id`, `created_at`),
  KEY `idx_audit_logs_request` (`request_id`),
  CONSTRAINT `fk_audit_logs_operator` FOREIGN KEY (`operator_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='后台关键操作审计日志表';

CREATE TABLE IF NOT EXISTS `user_identity_verifications` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '实名认证记录主键 ID',
  `user_id` BIGINT UNSIGNED NOT NULL COMMENT '用户 ID',
  `real_name_ciphertext` TEXT NOT NULL COMMENT '真实姓名加密密文，不保存明文',
  `id_number_ciphertext` TEXT NOT NULL COMMENT '证件号码加密密文，不保存明文',
  `id_number_hash` CHAR(64) NOT NULL COMMENT '证件号码标准化后的 SHA-256 摘要，用于跨用户重复检测',
  `id_number_masked` VARCHAR(32) NOT NULL COMMENT '证件号码脱敏展示值',
  `mobile_masked` VARCHAR(32) NULL COMMENT '实名认证手机号脱敏展示值',
  `status` VARCHAR(20) NOT NULL DEFAULT 'pending' COMMENT '审核状态：pending/approved/rejected',
  `reject_reason` VARCHAR(500) NULL COMMENT '驳回原因',
  `submitted_at` DATETIME NULL COMMENT '提交时间',
  `reviewed_at` DATETIME NULL COMMENT '审核时间',
  `reviewer_user_id` BIGINT UNSIGNED NULL COMMENT '审核人用户 ID',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '最后更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_identity_verifications_user` (`user_id`),
  KEY `idx_identity_verifications_status_submitted` (`status`, `submitted_at`),
  UNIQUE KEY `uk_identity_verifications_id_hash` (`id_number_hash`),
  CONSTRAINT `fk_identity_verifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_identity_verifications_reviewer` FOREIGN KEY (`reviewer_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='用户实名认证资料与审核状态表';

DELIMITER $$
DROP PROCEDURE IF EXISTS `apizes_add_column_if_missing`$$
CREATE PROCEDURE `apizes_add_column_if_missing`(
  IN table_name_value VARCHAR(64),
  IN column_name_value VARCHAR(64),
  IN column_definition_value TEXT
)
BEGIN
  IF NOT EXISTS (
    SELECT 1
    FROM `information_schema`.`columns`
    WHERE `table_schema` = DATABASE()
      AND `table_name` = table_name_value
      AND `column_name` = column_name_value
  ) THEN
    SET @apizes_column_sql = CONCAT(
      'ALTER TABLE `', REPLACE(table_name_value, '`', '``'),
      '` ADD COLUMN `', REPLACE(column_name_value, '`', '``'), '` ',
      column_definition_value
    );
    PREPARE apizes_column_statement FROM @apizes_column_sql;
    EXECUTE apizes_column_statement;
    DEALLOCATE PREPARE apizes_column_statement;
  END IF;
END$$

CALL `apizes_add_column_if_missing`('api_categories', 'description', 'TEXT NULL COMMENT ''分类面向用户的说明'' AFTER `name`')$$
CALL `apizes_add_column_if_missing`('api_categories', 'icon', 'VARCHAR(64) NOT NULL DEFAULT ''icon-apps'' COMMENT ''前端内置图标标识'' AFTER `description`')$$
CALL `apizes_add_column_if_missing`('api_categories', 'color', 'CHAR(7) NOT NULL DEFAULT ''#087E8B'' COMMENT ''分类展示色，格式为 #RRGGBB'' AFTER `icon`')$$

CALL `apizes_add_column_if_missing`('api_products', 'http_method', 'VARCHAR(10) NOT NULL DEFAULT ''POST'' COMMENT ''平台接口 HTTP 方法'' AFTER `endpoint`')$$
CALL `apizes_add_column_if_missing`('api_products', 'request_content_type', 'VARCHAR(100) NOT NULL DEFAULT ''application/json'' COMMENT ''平台接口请求内容类型'' AFTER `http_method`')$$
CALL `apizes_add_column_if_missing`('api_products', 'short_description', 'VARCHAR(255) NULL COMMENT ''商品列表使用的简短说明'' AFTER `request_content_type`')$$
CALL `apizes_add_column_if_missing`('api_products', 'tags', 'JSON NULL COMMENT ''商品展示标签数组'' AFTER `description`')$$
CALL `apizes_add_column_if_missing`('api_products', 'usage_guide', 'TEXT NULL COMMENT ''纯文本 Markdown 使用教程'' AFTER `tags`')$$
CALL `apizes_add_column_if_missing`('api_products', 'request_example', 'JSON NULL COMMENT ''平台请求 JSON 示例'' AFTER `response_schema`')$$
CALL `apizes_add_column_if_missing`('api_products', 'response_example', 'JSON NULL COMMENT ''平台响应 JSON 示例'' AFTER `request_example`')$$
CALL `apizes_add_column_if_missing`('api_products', 'is_featured', 'TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''是否在商品中心重点推荐'' AFTER `billing_mode`')$$
CALL `apizes_add_column_if_missing`('api_products', 'sort_order', 'INT NOT NULL DEFAULT 0 COMMENT ''商品展示顺序，数值越小越靠前'' AFTER `is_featured`')$$

CALL `apizes_add_column_if_missing`('api_packages', 'badge', 'VARCHAR(32) NULL COMMENT ''套餐展示角标文案'' AFTER `validity_days`')$$
CALL `apizes_add_column_if_missing`('api_packages', 'is_recommended', 'TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''是否为商品详情推荐套餐'' AFTER `badge`')$$

CALL `apizes_add_column_if_missing`('providers', 'description', 'TEXT NULL COMMENT ''供应商通道用途说明'' AFTER `name`')$$
CALL `apizes_add_column_if_missing`('providers', 'adapter', 'VARCHAR(64) NOT NULL DEFAULT ''generic_http'' COMMENT ''供应商适配器标识'' AFTER `description`')$$
CALL `apizes_add_column_if_missing`('providers', 'default_content_type', 'VARCHAR(100) NOT NULL DEFAULT ''application/json'' COMMENT ''供应商默认请求内容类型'' AFTER `base_url`')$$
CALL `apizes_add_column_if_missing`('providers', 'default_headers', 'JSON NULL COMMENT ''供应商非敏感默认请求头'' AFTER `default_content_type`')$$
CALL `apizes_add_column_if_missing`('providers', 'timeout_ms', 'INT UNSIGNED NOT NULL DEFAULT 5000 COMMENT ''供应商默认请求超时毫秒数'' AFTER `default_headers`')$$
CALL `apizes_add_column_if_missing`('api_call_logs', 'request_fingerprint', 'CHAR(64) NULL COMMENT ''规范化请求体 SHA-256 指纹，用于幂等键复用校验'' AFTER `idempotency_key`')$$
CALL `apizes_add_column_if_missing`('recharge_orders', 'idempotency_key', 'VARCHAR(128) NULL COMMENT ''充值请求幂等键，同一用户不可重复处理'' AFTER `user_id`')$$
CALL `apizes_add_column_if_missing`('recharge_orders', 'refunded_at', 'DATETIME NULL COMMENT ''充值原路退款完成时间'' AFTER `paid_at`')$$
CALL `apizes_add_column_if_missing`('payment_refunds', 'wallet_reserved', 'TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''充值退款金额是否已在用户钱包中预占'' AFTER `status`')$$
CALL `apizes_add_column_if_missing`('package_orders', 'idempotency_key', 'VARCHAR(128) NULL COMMENT ''第三方套餐订单创建幂等键，同一用户不可重复创建'' AFTER `user_id`')$$
CALL `apizes_add_column_if_missing`('permissions', 'resource', 'VARCHAR(96) NOT NULL DEFAULT '''' COMMENT ''受控资源编码，例如 api.product'' AFTER `description`')$$
CALL `apizes_add_column_if_missing`('permissions', 'operation', 'VARCHAR(32) NOT NULL DEFAULT '''' COMMENT ''资源操作编码，例如 view 或 manage'' AFTER `resource`')$$
CALL `apizes_add_column_if_missing`('permissions', 'is_system', 'TINYINT(1) NOT NULL DEFAULT 1 COMMENT ''是否系统内置权限，系统权限不可修改或删除'' AFTER `operation`')$$
CALL `apizes_add_column_if_missing`('permissions', 'status', 'VARCHAR(20) NOT NULL DEFAULT ''active'' COMMENT ''权限状态：active/inactive'' AFTER `is_system`')$$

DROP PROCEDURE `apizes_add_column_if_missing`$$
DELIMITER ;

-- Backfill comments for columns and tables that may already exist from older migrations.
ALTER TABLE `api_call_logs`
  MODIFY COLUMN `request_fingerprint` CHAR(64) NULL COMMENT '规范化请求体 SHA-256 指纹，用于幂等键复用校验';
ALTER TABLE `package_orders`
  MODIFY COLUMN `idempotency_key` VARCHAR(128) NULL COMMENT '第三方套餐订单创建幂等键，同一用户不可重复创建';
ALTER TABLE `recharge_orders`
  MODIFY COLUMN `idempotency_key` VARCHAR(128) NULL COMMENT '充值请求幂等键，同一用户不可重复处理',
  MODIFY COLUMN `refunded_at` DATETIME NULL COMMENT '充值原路退款完成时间';
ALTER TABLE `payment_refunds`
  MODIFY COLUMN `wallet_reserved` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '充值退款金额是否已在用户钱包中预占';
ALTER TABLE `user_identity_verifications`
  MODIFY COLUMN `created_at` TIMESTAMP NULL COMMENT '创建时间',
  MODIFY COLUMN `updated_at` TIMESTAMP NULL COMMENT '最后更新时间',
  COMMENT = '用户实名认证资料与审核状态表';
ALTER TABLE `api_user_daily_stats`
  COMMENT = '用户 API 调用按日汇总表';

UPDATE `permissions`
SET `operation` = SUBSTRING_INDEX(`code`, '.', -1),
    `resource` = LEFT(`code`, CHAR_LENGTH(`code`) - CHAR_LENGTH(SUBSTRING_INDEX(`code`, '.', -1)) - 1),
    `is_system` = 1,
    `status` = 'active'
WHERE `resource` = '' OR `operation` = '';

SET @apizes_index_exists := (
  SELECT COUNT(*) FROM `information_schema`.`statistics`
  WHERE `table_schema` = DATABASE()
    AND `table_name` = 'api_call_logs'
    AND `index_name` = 'idx_api_call_logs_user_product_created'
);
SET @apizes_index_sql := IF(
  @apizes_index_exists = 0,
  'ALTER TABLE `api_call_logs` ADD INDEX `idx_api_call_logs_user_product_created` (`user_id`, `product_id`, `created_at`, `id`)',
  'SELECT 1'
);
PREPARE apizes_index_statement FROM @apizes_index_sql;
EXECUTE apizes_index_statement;
DEALLOCATE PREPARE apizes_index_statement;

-- Upstream exchange fields are added idempotently for upgrades from older
-- installations that already have the api_call_payloads table.
SET @apizes_column_exists := (SELECT COUNT(*) FROM `information_schema`.`columns` WHERE `table_schema` = DATABASE() AND `table_name` = 'api_call_payloads' AND `column_name` = 'upstream_request_snapshot');
SET @apizes_column_sql := IF(@apizes_column_exists = 0, 'ALTER TABLE `api_call_payloads` ADD COLUMN `upstream_request_snapshot` JSON NULL COMMENT ''发往上游的请求摘要，凭证和值已脱敏'' AFTER `response_snapshot`', 'SELECT 1');
PREPARE apizes_column_statement FROM @apizes_column_sql;
EXECUTE apizes_column_statement;
DEALLOCATE PREPARE apizes_column_statement;

SET @apizes_column_exists := (SELECT COUNT(*) FROM `information_schema`.`columns` WHERE `table_schema` = DATABASE() AND `table_name` = 'api_call_payloads' AND `column_name` = 'upstream_http_status');
SET @apizes_column_sql := IF(@apizes_column_exists = 0, 'ALTER TABLE `api_call_payloads` ADD COLUMN `upstream_http_status` SMALLINT UNSIGNED NULL COMMENT ''上游原始 HTTP 状态码'' AFTER `upstream_request_snapshot`', 'SELECT 1');
PREPARE apizes_column_statement FROM @apizes_column_sql;
EXECUTE apizes_column_statement;
DEALLOCATE PREPARE apizes_column_statement;

SET @apizes_column_exists := (SELECT COUNT(*) FROM `information_schema`.`columns` WHERE `table_schema` = DATABASE() AND `table_name` = 'api_call_payloads' AND `column_name` = 'upstream_response_headers');
SET @apizes_column_sql := IF(@apizes_column_exists = 0, 'ALTER TABLE `api_call_payloads` ADD COLUMN `upstream_response_headers` JSON NULL COMMENT ''上游原始响应头'' AFTER `upstream_http_status`', 'SELECT 1');
PREPARE apizes_column_statement FROM @apizes_column_sql;
EXECUTE apizes_column_statement;
DEALLOCATE PREPARE apizes_column_statement;

SET @apizes_column_exists := (SELECT COUNT(*) FROM `information_schema`.`columns` WHERE `table_schema` = DATABASE() AND `table_name` = 'api_call_payloads' AND `column_name` = 'upstream_response_body');
SET @apizes_column_sql := IF(@apizes_column_exists = 0, 'ALTER TABLE `api_call_payloads` ADD COLUMN `upstream_response_body` LONGTEXT NULL COMMENT ''上游原始响应体，按原始字节内容保存'' AFTER `upstream_response_headers`', 'SELECT 1');
PREPARE apizes_column_statement FROM @apizes_column_sql;
EXECUTE apizes_column_statement;
DEALLOCATE PREPARE apizes_column_statement;

SET @apizes_column_exists := (SELECT COUNT(*) FROM `information_schema`.`columns` WHERE `table_schema` = DATABASE() AND `table_name` = 'api_call_payloads' AND `column_name` = 'upstream_response_size_bytes');
SET @apizes_column_sql := IF(@apizes_column_exists = 0, 'ALTER TABLE `api_call_payloads` ADD COLUMN `upstream_response_size_bytes` INT UNSIGNED NULL COMMENT ''上游原始响应体大小（字节）'' AFTER `upstream_response_body`', 'SELECT 1');
PREPARE apizes_column_statement FROM @apizes_column_sql;
EXECUTE apizes_column_statement;
DEALLOCATE PREPARE apizes_column_statement;

SET @apizes_column_exists := (SELECT COUNT(*) FROM `information_schema`.`columns` WHERE `table_schema` = DATABASE() AND `table_name` = 'api_call_payloads' AND `column_name` = 'upstream_response_is_json');
SET @apizes_column_sql := IF(@apizes_column_exists = 0, 'ALTER TABLE `api_call_payloads` ADD COLUMN `upstream_response_is_json` TINYINT(1) NULL COMMENT ''上游响应是否可解析为 JSON'' AFTER `upstream_response_size_bytes`', 'SELECT 1');
PREPARE apizes_column_statement FROM @apizes_column_sql;
EXECUTE apizes_column_statement;
DEALLOCATE PREPARE apizes_column_statement;

SET @apizes_column_exists := (SELECT COUNT(*) FROM `information_schema`.`columns` WHERE `table_schema` = DATABASE() AND `table_name` = 'api_call_payloads' AND `column_name` = 'upstream_transport_error');
SET @apizes_column_sql := IF(@apizes_column_exists = 0, 'ALTER TABLE `api_call_payloads` ADD COLUMN `upstream_transport_error` VARCHAR(500) NULL COMMENT ''上游连接或传输错误摘要'' AFTER `upstream_response_is_json`', 'SELECT 1');
PREPARE apizes_column_statement FROM @apizes_column_sql;
EXECUTE apizes_column_statement;
DEALLOCATE PREPARE apizes_column_statement;


SET @apizes_index_exists := (
  SELECT COUNT(*) FROM `information_schema`.`statistics`
  WHERE `table_schema` = DATABASE() AND `table_name` = 'permissions'
    AND `index_name` = 'uk_permissions_resource_operation'
);
SET @apizes_index_sql := IF(
  @apizes_index_exists = 0,
  'ALTER TABLE `permissions` ADD UNIQUE KEY `uk_permissions_resource_operation` (`resource`, `operation`)',
  'SELECT 1'
);
PREPARE apizes_index_statement FROM @apizes_index_sql;
EXECUTE apizes_index_statement;
DEALLOCATE PREPARE apizes_index_statement;

SET @apizes_index_exists := (
  SELECT COUNT(*) FROM `information_schema`.`statistics`
  WHERE `table_schema` = DATABASE() AND `table_name` = 'permissions'
    AND `index_name` = 'idx_permissions_status_resource'
);
SET @apizes_index_sql := IF(
  @apizes_index_exists = 0,
  'ALTER TABLE `permissions` ADD INDEX `idx_permissions_status_resource` (`status`, `resource`, `id`)',
  'SELECT 1'
);
PREPARE apizes_index_statement FROM @apizes_index_sql;
EXECUTE apizes_index_statement;
DEALLOCATE PREPARE apizes_index_statement;

SET @apizes_index_exists := (
  SELECT COUNT(*) FROM `information_schema`.`statistics`
  WHERE `table_schema` = DATABASE()
    AND `table_name` = 'api_categories'
    AND `index_name` = 'idx_api_categories_active_sort'
);
SET @apizes_index_sql := IF(
  @apizes_index_exists = 0,
  'ALTER TABLE `api_categories` ADD INDEX `idx_api_categories_active_sort` (`status`, `sort_order`, `id`)',
  'SELECT 1'
);
PREPARE apizes_index_statement FROM @apizes_index_sql;
EXECUTE apizes_index_statement;
DEALLOCATE PREPARE apizes_index_statement;

SET @apizes_index_exists := (
  SELECT COUNT(*) FROM `information_schema`.`statistics`
  WHERE `table_schema` = DATABASE() AND `table_name` = 'recharge_orders'
    AND `index_name` = 'uk_recharge_orders_user_idempotency'
);
SET @apizes_index_sql := IF(
  @apizes_index_exists = 0,
  'ALTER TABLE `recharge_orders` ADD UNIQUE KEY `uk_recharge_orders_user_idempotency` (`user_id`, `idempotency_key`)',
  'SELECT 1'
);
PREPARE apizes_index_statement FROM @apizes_index_sql;
EXECUTE apizes_index_statement;
DEALLOCATE PREPARE apizes_index_statement;

SET @apizes_index_exists := (
  SELECT COUNT(*) FROM `information_schema`.`statistics`
  WHERE `table_schema` = DATABASE() AND `table_name` = 'package_orders'
    AND `index_name` = 'uk_package_orders_user_idempotency'
);
SET @apizes_index_sql := IF(
  @apizes_index_exists = 0,
  'ALTER TABLE `package_orders` ADD UNIQUE KEY `uk_package_orders_user_idempotency` (`user_id`, `idempotency_key`)',
  'SELECT 1'
);
PREPARE apizes_index_statement FROM @apizes_index_sql;
EXECUTE apizes_index_statement;
DEALLOCATE PREPARE apizes_index_statement;

SET @apizes_index_exists := (
  SELECT COUNT(*) FROM `information_schema`.`statistics`
  WHERE `table_schema` = DATABASE() AND `table_name` = 'api_products'
    AND `index_name` = 'uk_api_products_endpoint'
);
SET @apizes_index_sql := IF(
  @apizes_index_exists = 0,
  'ALTER TABLE `api_products` ADD UNIQUE KEY `uk_api_products_endpoint` (`endpoint`)',
  'SELECT 1'
);
PREPARE apizes_index_statement FROM @apizes_index_sql;
EXECUTE apizes_index_statement;
DEALLOCATE PREPARE apizes_index_statement;

SET @apizes_column_exists := (
  SELECT COUNT(*) FROM `information_schema`.`columns`
  WHERE `table_schema` = DATABASE() AND `table_name` = 'api_call_daily_stats' AND `column_name` = 'p95_latency_ms'
);
SET @apizes_column_sql := IF(@apizes_column_exists = 0,
  'ALTER TABLE `api_call_daily_stats` ADD COLUMN `p95_latency_ms` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT ''商品日调用 P95 延迟（毫秒）'' AFTER `platform_profit`',
  'SELECT 1');
PREPARE apizes_column_statement FROM @apizes_column_sql;
EXECUTE apizes_column_statement;
DEALLOCATE PREPARE apizes_column_statement;

SET @apizes_column_exists := (
  SELECT COUNT(*) FROM `information_schema`.`columns`
  WHERE `table_schema` = DATABASE() AND `table_name` = 'api_provider_daily_stats' AND `column_name` = 'p95_latency_ms'
);
SET @apizes_column_sql := IF(@apizes_column_exists = 0,
  'ALTER TABLE `api_provider_daily_stats` ADD COLUMN `p95_latency_ms` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT ''供应商日调用 P95 延迟（毫秒）'' AFTER `latency_max_ms`',
  'SELECT 1');
PREPARE apizes_column_statement FROM @apizes_column_sql;
EXECUTE apizes_column_statement;
DEALLOCATE PREPARE apizes_column_statement;

SET @apizes_index_exists := (
  SELECT COUNT(*) FROM `information_schema`.`statistics`
  WHERE `table_schema` = DATABASE()
    AND `table_name` = 'api_products'
    AND `index_name` = 'idx_api_products_market_category'
);
SET @apizes_index_sql := IF(
  @apizes_index_exists = 0,
  'ALTER TABLE `api_products` ADD INDEX `idx_api_products_market_category` (`status`, `category_id`, `sort_order`, `id`)',
  'SELECT 1'
);
PREPARE apizes_index_statement FROM @apizes_index_sql;
EXECUTE apizes_index_statement;
DEALLOCATE PREPARE apizes_index_statement;

SET @apizes_index_exists := (
  SELECT COUNT(*) FROM `information_schema`.`statistics`
  WHERE `table_schema` = DATABASE()
    AND `table_name` = 'api_products'
    AND `index_name` = 'idx_api_products_market_featured'
);
SET @apizes_index_sql := IF(
  @apizes_index_exists = 0,
  'ALTER TABLE `api_products` ADD INDEX `idx_api_products_market_featured` (`status`, `is_featured`, `sort_order`, `id`)',
  'SELECT 1'
);
PREPARE apizes_index_statement FROM @apizes_index_sql;
EXECUTE apizes_index_statement;
DEALLOCATE PREPARE apizes_index_statement;

SET @apizes_index_exists := (
  SELECT COUNT(*) FROM `information_schema`.`statistics`
  WHERE `table_schema` = DATABASE()
    AND `table_name` = 'package_orders'
    AND `index_name` = 'idx_package_orders_status_paid'
);
SET @apizes_index_sql := IF(
  @apizes_index_exists = 0,
  'ALTER TABLE `package_orders` ADD INDEX `idx_package_orders_status_paid` (`status`, `paid_at`, `package_id`, `product_id`)',
  'SELECT 1'
);
PREPARE apizes_index_statement FROM @apizes_index_sql;
EXECUTE apizes_index_statement;
DEALLOCATE PREPARE apizes_index_statement;

SET @apizes_index_exists := (
  SELECT COUNT(*) FROM `information_schema`.`statistics`
  WHERE `table_schema` = DATABASE()
    AND `table_name` = 'package_orders'
    AND `index_name` = 'idx_package_orders_status_refunded'
);
SET @apizes_index_sql := IF(
  @apizes_index_exists = 0,
  'ALTER TABLE `package_orders` ADD INDEX `idx_package_orders_status_refunded` (`status`, `refunded_at`, `package_id`, `product_id`)',
  'SELECT 1'
);
PREPARE apizes_index_statement FROM @apizes_index_sql;
EXECUTE apizes_index_statement;
DEALLOCATE PREPARE apizes_index_statement;

SET @apizes_index_exists := (
  SELECT COUNT(*) FROM `information_schema`.`statistics`
  WHERE `table_schema` = DATABASE()
    AND `table_name` = 'package_quota_ledger'
    AND `index_name` = 'idx_package_quota_ledger_type_created'
);
SET @apizes_index_sql := IF(
  @apizes_index_exists = 0,
  'ALTER TABLE `package_quota_ledger` ADD INDEX `idx_package_quota_ledger_type_created` (`entry_type`, `created_at`, `user_package_id`, `product_id`)',
  'SELECT 1'
);
PREPARE apizes_index_statement FROM @apizes_index_sql;
EXECUTE apizes_index_statement;
DEALLOCATE PREPARE apizes_index_statement;

SET @apizes_index_exists := (
  SELECT COUNT(*) FROM `information_schema`.`statistics`
  WHERE `table_schema` = DATABASE()
    AND `table_name` = 'api_call_logs'
    AND `index_name` = 'idx_api_call_logs_status_created'
);
SET @apizes_index_sql := IF(
  @apizes_index_exists = 0,
  'ALTER TABLE `api_call_logs` ADD INDEX `idx_api_call_logs_status_created` (`status`, `created_at`, `id`)',
  'SELECT 1'
);
PREPARE apizes_index_statement FROM @apizes_index_sql;
EXECUTE apizes_index_statement;
DEALLOCATE PREPARE apizes_index_statement;

UPDATE `audit_logs`
SET `before_snapshot` = JSON_REMOVE(`before_snapshot`, '$.credentials_encrypted')
WHERE `target_type` = 'provider_credential'
  AND JSON_CONTAINS_PATH(`before_snapshot`, 'one', '$.credentials_encrypted') = 1;

UPDATE `audit_logs`
SET `after_snapshot` = JSON_REMOVE(`after_snapshot`, '$.credentials_encrypted')
WHERE `target_type` = 'provider_credential'
  AND JSON_CONTAINS_PATH(`after_snapshot`, 'one', '$.credentials_encrypted') = 1;

INSERT INTO `roles` (`code`, `name`, `description`, `is_system`) VALUES
  ('user', '普通用户', '调用 API 和管理自身账户', 1),
  ('distributor', '推广者', '推广平台并获得真实消费分润', 1),
  ('channel', '渠道商', '使用渠道价并管理客户', 1),
  ('operator', '运营人员', '管理商品、供应商和调用异常', 1),
  ('finance', '财务人员', '处理充值、退款、佣金和提现', 1),
  ('admin', '管理员', '管理后台业务配置', 1),
  ('super_admin', '超级管理员', '拥有全部系统权限', 1)
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`), `description` = VALUES(`description`);

INSERT INTO `permissions` (`code`, `name`, `description`, `resource`, `operation`, `is_system`, `status`) VALUES
  ('api.product.view', '查看 API 商品', '查看 API 商品和价格', 'api.product', 'view', 1, 'active'),
  ('api.product.manage', '管理 API 商品', '创建、编辑、上下架 API 商品', 'api.product', 'manage', 1, 'active'),
  ('api.provider.manage', '管理供应商', '配置供应商和适配器', 'api.provider', 'manage', 1, 'active'),
  ('api.call.log.view', '查看调用记录', '查看调用、成本和错误记录', 'api.call.log', 'view', 1, 'active'),
  ('api.package.view', '查看 API 套餐', '查看套餐商城和自己的套餐', 'api.package', 'view', 1, 'active'),
  ('api.package.buy', '购买 API 套餐', '创建并支付套餐订单', 'api.package', 'buy', 1, 'active'),
  ('api.package.manage', '管理 API 套餐', '创建、编辑、上下架 API 套餐', 'api.package', 'manage', 1, 'active'),
  ('api.package.order.view', '查看套餐订单', '查看套餐订单和额度流水', 'api.package.order', 'view', 1, 'active'),
  ('api.package.adjust', '调整套餐额度', '人工调整套餐额度并记录审计', 'api.package', 'adjust', 1, 'active'),
  ('wallet.recharge', '余额充值', '创建充值订单', 'wallet', 'recharge', 1, 'active'),
  ('wallet.refund', '退款', '审核或执行退款', 'wallet', 'refund', 1, 'active'),
  ('commission.view', '查看佣金', '查看推广佣金账本', 'commission', 'view', 1, 'active'),
  ('commission.settle', '结算佣金', '审核提现和结算批次', 'commission', 'settle', 1, 'active'),
  ('user.manage', '管理用户', '管理用户状态和角色', 'user', 'manage', 1, 'active'),
  ('system.settings', '系统设置', '管理系统级配置', 'system', 'settings', 1, 'active'),
  ('admin.console.access', '进入运营后台', '允许进入运营后台，具体资源仍按其他权限编码控制', 'admin.console', 'access', 1, 'active'),
  ('access.role.manage', '管理角色', '创建和维护自定义角色及其权限分配', 'access.role', 'manage', 1, 'active'),
  ('access.permission.manage', '管理权限资源', '创建、维护、停用和删除自定义权限资源', 'access.permission', 'manage', 1, 'active'),
  ('access.system_role.assign', '授予高权限角色', '允许授予或移除包含本权限的高权限角色', 'access.system_role', 'assign', 1, 'active'),
  ('wallet.adjust', '调整用户余额', '为用户增加或扣减余额，并写入不可变流水和审计记录', 'wallet', 'adjust', 1, 'active')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`), `description` = VALUES(`description`),
  `resource` = VALUES(`resource`), `operation` = VALUES(`operation`),
  `is_system` = VALUES(`is_system`), `status` = VALUES(`status`);

INSERT IGNORE INTO `system_settings` (`key`, `group`, `label`, `type`, `value`, `options`, `description`, `is_sensitive`, `is_public`, `is_system`, `editable`, `status`) VALUES
  ('site.name', '基础设置', '系统名称', 'string', 'Apizes', NULL, '显示在浏览器标题、登录页和控制台顶部的系统名称。', 0, 1, 1, 1, 'active'),
  ('site.icp_number', '基础设置', 'ICP备案号', 'string', '', NULL, '网站页脚展示的 ICP 备案号。', 0, 1, 1, 1, 'active'),
  ('site.logo_url', '基础设置', 'Logo 地址', 'url', '', NULL, '控制台品牌 Logo 的公开 URL。', 0, 1, 1, 1, 'active'),
  ('site.support_email', '基础设置', '客服邮箱', 'string', '', NULL, '对外展示的客服邮箱。', 0, 1, 1, 1, 'active'),
  ('site.support_phone', '基础设置', '客服电话', 'string', '', NULL, '对外展示的客服电话。', 0, 1, 1, 1, 'active'),
  ('app.url', '基础设置', '后端地址', 'url', 'http://127.0.0.1:8000', NULL, '应用对外访问地址。', 0, 0, 1, 1, 'active'),
  ('app.timezone', '基础设置', '系统时区', 'string', 'Asia/Shanghai', NULL, '日期时间展示和统计使用的时区。', 0, 0, 1, 1, 'active'),
  ('payment.enabled', '支付设置', '启用支付', 'bool', '1', NULL, '是否允许创建在线支付订单。', 0, 0, 1, 1, 'active'),
  ('payment.channel', '支付设置', '默认支付渠道', 'enum', 'alipay', '["alipay","wechat","manual"]', '新支付订单使用的默认渠道。', 0, 0, 1, 1, 'active'),
  ('payment.callback_url', '支付设置', '支付回调地址', 'url', '', NULL, '第三方支付平台回调地址。', 0, 0, 1, 1, 'active'),
  ('payment.callback_secret', '支付设置', '支付回调密钥', 'password', NULL, NULL, '用于校验支付回调签名的密钥。', 1, 0, 1, 1, 'active'),
  ('payment.return_url', '支付设置', '支付完成跳转地址', 'url', '', NULL, '用户完成支付后跳转的前端地址。', 0, 0, 1, 1, 'active'),
  ('payment.alipay.enabled', '支付设置', '启用支付宝', 'bool', '0', NULL, '允许用户使用支付宝创建在线充值或套餐订单。', 0, 0, 1, 1, 'active'),
  ('payment.alipay.native.enabled', '支付设置', '支付宝 Native 当面付', 'bool', '1', NULL, '支付宝扫码支付产品；当前版本已接入。', 0, 0, 1, 1, 'active'),
  ('payment.alipay.page.enabled', '支付设置', '支付宝电脑网站支付', 'bool', '1', NULL, '支付宝电脑网站支付；桌面端通过支付宝收银台表单完成支付。', 0, 0, 1, 1, 'active'),
  ('payment.alipay.wap.enabled', '支付设置', '支付宝手机网站支付', 'bool', '0', NULL, '支付宝手机网站支付；当前版本尚未接入。', 0, 0, 1, 0, 'active'),
  ('payment.alipay.app_id', '支付设置', '支付宝 AppID', 'string', '', NULL, '支付宝开放平台应用的 AppID。', 0, 0, 1, 1, 'active'),
  ('payment.alipay.seller_id', '支付设置', '支付宝商户 PID', 'string', '', NULL, '支付宝签约账户的商户 PID，用于校验异步通知中的收款方身份。', 0, 0, 1, 1, 'active'),
  ('payment.alipay.private_key', '支付设置', '支付宝应用私钥', 'password', NULL, NULL, '支付宝应用私钥，保存后不会再次显示。', 1, 0, 1, 1, 'active'),
  ('payment.alipay.public_key', '支付设置', '支付宝公钥', 'password', NULL, NULL, '支付宝平台公钥，保存后不会再次显示。', 1, 0, 1, 1, 'active'),
  ('payment.alipay.gateway_url', '支付设置', '支付宝网关地址', 'url', 'https://openapi.alipay.com/gateway.do', NULL, '支付宝正式或沙箱网关地址。', 0, 0, 1, 1, 'active'),
  ('payment.alipay.sign_type', '支付设置', '支付宝签名算法', 'enum', 'RSA2', '["RSA2"]', '当前平台使用 RSA2 签名算法。', 0, 0, 1, 1, 'active'),
  ('payment.alipay.notify_url', '支付设置', '支付宝异步通知地址', 'url', 'http://127.0.0.1:8000/api/payment/notify/alipay', NULL, '支付宝原生异步通知地址，必须能从公网访问。', 0, 0, 1, 1, 'active'),
  ('payment.wechat.enabled', '支付设置', '启用微信支付', 'bool', '0', NULL, '允许用户使用微信支付创建在线充值或套餐订单。', 0, 0, 1, 1, 'active'),
  ('payment.wechat.native.enabled', '支付设置', '微信 Native 扫码支付', 'bool', '1', NULL, '微信 Native 扫码支付产品；当前版本已接入。', 0, 0, 1, 1, 'active'),
  ('payment.wechat.h5.enabled', '支付设置', '微信 H5 支付', 'bool', '0', NULL, '微信 H5 支付；当前版本尚未接入。', 0, 0, 1, 0, 'active'),
  ('payment.wechat.jsapi.enabled', '支付设置', '微信 JSAPI 支付', 'bool', '0', NULL, '微信 JSAPI 支付；当前版本尚未接入。', 0, 0, 1, 0, 'active'),
  ('payment.wechat.app.enabled', '支付设置', '微信 APP 支付', 'bool', '0', NULL, '微信 APP 支付；当前版本尚未接入。', 0, 0, 1, 0, 'active'),
  ('payment.wechat.app_id', '支付设置', '微信 AppID', 'string', '', NULL, '微信公众平台或开放平台 AppID。', 0, 0, 1, 1, 'active'),
  ('payment.wechat.merchant_id', '支付设置', '微信商户号', 'string', '', NULL, '微信支付商户平台的商户号。', 0, 0, 1, 1, 'active'),
  ('payment.wechat.serial_no', '支付设置', '微信证书序列号', 'string', '', NULL, '微信支付 API 证书序列号。', 0, 0, 1, 1, 'active'),
  ('payment.wechat.api_v3_key', '支付设置', '微信 API v3 密钥', 'password', NULL, NULL, '微信支付 API v3 密钥，保存后不会再次显示。', 1, 0, 1, 1, 'active'),
  ('payment.wechat.private_key', '支付设置', '微信商户私钥', 'password', NULL, NULL, '微信支付商户 API 证书私钥，保存后不会再次显示。', 1, 0, 1, 1, 'active'),
  ('payment.wechat.platform_serial_no', '支付设置', '微信平台证书序列号', 'string', '', NULL, '用于验证微信支付响应与通知签名的平台证书序列号。', 0, 0, 1, 1, 'active'),
  ('payment.wechat.platform_certificate', '支付设置', '微信平台证书', 'password', NULL, NULL, '微信支付平台证书 PEM，保存后不会再次显示。', 1, 0, 1, 1, 'active'),
  ('payment.wechat.gateway_url', '支付设置', '微信支付网关地址', 'url', 'https://api.mch.weixin.qq.com', NULL, '微信支付 API 网关地址。', 0, 0, 1, 1, 'active'),
  ('payment.wechat.notify_url', '支付设置', '微信支付通知地址', 'url', 'http://127.0.0.1:8000/api/payment/notify/wechat', NULL, '微信原生支付结果通知地址，必须能从公网访问。', 0, 0, 1, 1, 'active'),
  ('payment.wechat.refund_notify_url', '支付设置', '微信退款通知地址', 'url', 'http://127.0.0.1:8000/api/payment/notify/wechat/refund', NULL, '微信原生退款结果通知地址，必须能从公网访问。', 0, 0, 1, 1, 'active'),
  ('gateway.payload_max_bytes', '网关设置', '请求体最大字节数', 'int', '65536', NULL, '平台接收单次请求体的最大字节数。', 0, 0, 1, 1, 'active'),
  ('gateway.payload_max_fields', '网关设置', '最大字段数', 'int', '100', NULL, '请求 JSON 最大字段数量。', 0, 0, 1, 1, 'active'),
  ('gateway.payload_max_array_items', '网关设置', '数组最大元素数', 'int', '100', NULL, '请求中单个数组允许的最大元素数量。', 0, 0, 1, 1, 'active'),
  ('gateway.payload_max_depth', '网关设置', 'JSON 最大深度', 'int', '8', NULL, '请求 JSON 嵌套深度上限。', 0, 0, 1, 1, 'active'),
  ('gateway.upstream_response_max_bytes', '网关设置', '上游响应保留上限', 'int', '0', NULL, '上游响应最大保留字节数，0 表示完整保留。', 0, 0, 1, 1, 'active'),
  ('gateway.api_key_last_used_throttle', '网关设置', '密钥使用时间写入间隔（秒）', 'int', '60', NULL, '降低高并发调用时 API 密钥更新时间写入压力。', 0, 0, 1, 1, 'active'),
  ('gateway.user_rate_limit', '网关设置', '用户请求速率上限', 'int', '600', NULL, '单用户每个限流周期允许的请求数。', 0, 0, 1, 1, 'active'),
  ('gateway.api_key_rate_limit', '网关设置', '密钥请求速率上限', 'int', '300', NULL, '单个调用密钥每个限流周期允许的请求数。', 0, 0, 1, 1, 'active'),
  ('referral.enabled', '推广设置', '启用推广分润', 'bool', '1', NULL, '是否生成新的推广佣金。', 0, 0, 1, 1, 'active'),
  ('referral.max_level', '推广设置', '最大分销层级', 'int', '1', NULL, '推广关系允许的最大层级。', 0, 0, 1, 1, 'active'),
  ('referral.commission_rate', '推广设置', '默认分润比例', 'decimal', '0.200000', NULL, '按平台利润计算的默认分润比例。', 0, 0, 1, 1, 'active'),
  ('referral.settlement_days', '推广设置', '结算等待天数', 'int', '7', NULL, '消费成功后进入可结算状态前的等待天数。', 0, 0, 1, 1, 'active'),
  ('referral.min_payout_amount', '推广设置', '最低提现金额', 'decimal', '10.000000', NULL, '推广者发起提现所需的最低金额。', 0, 0, 1, 1, 'active'),
  ('mail.mailer', '邮件设置', '邮件驱动', 'enum', 'log', '["log","smtp","array","sendmail"]', '系统邮件发送驱动。', 0, 0, 1, 1, 'active'),
  ('mail.host', '邮件设置', 'SMTP 主机', 'string', '127.0.0.1', NULL, 'SMTP 服务器地址。', 0, 0, 1, 1, 'active'),
  ('mail.port', '邮件设置', 'SMTP 端口', 'int', '2525', NULL, 'SMTP 服务器端口。', 0, 0, 1, 1, 'active'),
  ('mail.username', '邮件设置', 'SMTP 用户名', 'string', '', NULL, 'SMTP 登录用户名。', 0, 0, 1, 1, 'active'),
  ('mail.password', '邮件设置', 'SMTP 密码', 'password', NULL, NULL, 'SMTP 登录密码。', 1, 0, 1, 1, 'active'),
  ('mail.from_address', '邮件设置', '发件邮箱', 'string', 'hello@example.com', NULL, '系统邮件默认发件地址。', 0, 0, 1, 1, 'active'),
  ('mail.from_name', '邮件设置', '发件人名称', 'string', 'Apizes', NULL, '系统邮件显示的发件人名称。', 0, 0, 1, 1, 'active'),
  ('sms.enabled', '短信设置', '启用短信验证码', 'bool', '0', NULL, '启用后注册页可使用手机号验证码注册；未配置完整时不会发送短信。', 0, 0, 1, 1, 'active'),
  ('sms.provider', '短信设置', '短信服务商', 'enum', 'aliyun_sms', '["aliyun_sms","tencent_sms","custom_http"]', '选择阿里云短信、腾讯云短信或自定义 HTTP 短信网关。', 0, 0, 1, 1, 'active'),
  ('sms.endpoint', '短信设置', '短信接口地址', 'url', '', NULL, '可覆盖服务商默认 API 地址；自定义 HTTP 模式必须填写 HTTPS 地址。', 0, 0, 1, 1, 'active'),
  ('sms.region', '短信设置', '服务商地域', 'string', 'cn-hangzhou', NULL, '阿里云常用 cn-hangzhou，腾讯云常用 ap-guangzhou；自定义 HTTP 模式可留空。', 0, 0, 1, 1, 'active'),
  ('sms.access_key', '短信设置', '访问密钥 / SecretId', 'password', NULL, NULL, '阿里云填写 AccessKeyId，腾讯云填写 SecretId；保存后不会再次显示。', 1, 0, 1, 1, 'active'),
  ('sms.secret_key', '短信设置', '私密密钥 / SecretKey', 'password', NULL, NULL, '短信服务商的 AccessKeySecret 或 SecretKey，保存后不会再次显示。', 1, 0, 1, 1, 'active'),
  ('sms.app_id', '短信设置', '短信应用 SDKAppID', 'string', '', NULL, '腾讯云短信应用 SDKAppID；阿里云短信无需填写。', 0, 0, 1, 1, 'active'),
  ('sms.sign_name', '短信设置', '短信签名', 'string', '', NULL, '在短信服务商控制台审核通过的签名名称。', 0, 0, 1, 1, 'active'),
  ('sms.template_code', '短信设置', '短信模板编码', 'string', '', NULL, '阿里云填写 TemplateCode，腾讯云填写 TemplateId。', 0, 0, 1, 1, 'active'),
  ('sms.template_param', '短信设置', '验证码变量名', 'string', 'code', NULL, '自定义 HTTP 模式下的验证码字段名；腾讯云可用逗号分隔的模板参数顺序。', 0, 0, 1, 1, 'active'),
  ('sms.phone_param', '短信设置', '手机号参数名', 'string', 'phone', NULL, '自定义 HTTP 模式下的手机号字段名。', 0, 0, 1, 1, 'active'),
  ('sms.timeout', '短信设置', '请求超时（秒）', 'int', '8', NULL, '短信接口连接与响应超时时间，范围 1–30 秒。', 0, 0, 1, 1, 'active'),
  ('sms.custom_method', '短信设置', '自定义请求方法', 'enum', 'POST', '["GET","POST","PUT","PATCH"]', '自定义 HTTP 短信网关的请求方法。', 0, 0, 1, 1, 'active'),
  ('sms.custom_headers', '短信设置', '自定义请求头 JSON', 'json', NULL, NULL, '自定义 HTTP 请求头 JSON 对象，可使用 ${phone}、${code} 等变量；敏感内容加密保存。', 1, 0, 1, 1, 'active'),
  ('sms.custom_query', '短信设置', '自定义查询参数 JSON', 'json', NULL, NULL, '自定义 HTTP URL 查询参数 JSON 对象，可使用 ${phone}、${code} 等变量；敏感内容加密保存。', 1, 0, 1, 1, 'active'),
  ('sms.custom_body', '短信设置', '自定义请求体 JSON', 'json', NULL, NULL, '自定义 HTTP 请求体 JSON 对象，可使用 ${phone}、${code} 等变量；敏感内容加密保存。', 1, 0, 1, 1, 'active'),
  ('storage.default_disk', '存储设置', '默认存储磁盘', 'enum', 'local', '["local","public","s3"]', '归档文件和默认上传使用的存储磁盘。选择对象存储后，下面的 S3 兼容参数会用于归档文件。', 0, 0, 1, 1, 'active'),
  ('storage.object_provider', '存储设置', '对象存储服务商', 'enum', 'aws_s3', '["aws_s3","tencent_cos","aliyun_oss","minio","custom_s3"]', '选择 S3 兼容对象存储服务商。腾讯云 COS 和阿里云 OSS 需同时填写对应 Endpoint。', 0, 0, 1, 1, 'active'),
  ('storage.s3_endpoint', '存储设置', '对象存储 Endpoint', 'url', '', NULL, '对象存储 API 地址，例如 COS 或 OSS 的地域 Endpoint；AWS S3 可留空。', 0, 0, 1, 1, 'active'),
  ('storage.s3_region', '存储设置', '对象存储地域', 'string', 'us-east-1', NULL, '服务商地域标识，例如 ap-guangzhou、oss-cn-hangzhou。', 0, 0, 1, 1, 'active'),
  ('storage.s3_bucket', '存储设置', '对象存储 Bucket', 'string', '', NULL, '存储桶名称；腾讯云 COS 通常为 bucket-appid 格式。', 0, 0, 1, 1, 'active'),
  ('storage.s3_access_key', '存储设置', '对象存储访问密钥', 'password', NULL, NULL, '服务商访问密钥 ID，保存后不会再次显示。', 1, 0, 1, 1, 'active'),
  ('storage.s3_secret_key', '存储设置', '对象存储私密密钥', 'password', NULL, NULL, '服务商访问密钥 Secret，保存后不会再次显示。', 1, 0, 1, 1, 'active'),
  ('storage.s3_url', '存储设置', '对象存储访问 URL', 'url', '', NULL, '用于生成公开访问地址的自定义域名，可留空使用服务商默认地址。', 0, 0, 1, 1, 'active'),
  ('storage.s3_path_style', '存储设置', '使用 Path Style', 'bool', '0', NULL, 'MinIO 或部分自定义 S3 服务需要启用；COS、OSS 通常关闭。', 0, 0, 1, 1, 'active'),
  ('storage.s3_prefix', '存储设置', '对象存储目录前缀', 'string', '', NULL, '归档文件统一写入的目录前缀，可留空。', 0, 0, 1, 1, 'active');

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
JOIN `permissions` p
WHERE r.`code` = 'user' AND p.`code` IN ('api.product.view', 'api.call.log.view', 'api.package.view', 'api.package.buy', 'wallet.recharge');

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
JOIN `permissions` p
WHERE r.`code` = 'distributor' AND p.`code` IN ('api.product.view', 'api.call.log.view', 'api.package.view', 'api.package.buy', 'wallet.recharge', 'commission.view');

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
JOIN `permissions` p
WHERE r.`code` = 'channel' AND p.`code` IN ('api.product.view', 'api.call.log.view', 'api.package.view', 'api.package.buy', 'wallet.recharge', 'commission.view');

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
JOIN `permissions` p
WHERE r.`code` = 'operator' AND p.`code` IN ('admin.console.access', 'api.product.view', 'api.product.manage', 'api.provider.manage', 'api.call.log.view', 'api.package.view', 'api.package.manage', 'api.package.order.view');

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
JOIN `permissions` p
  WHERE r.`code` = 'finance' AND p.`code` IN ('admin.console.access', 'api.call.log.view', 'api.package.order.view', 'api.package.adjust', 'wallet.refund', 'wallet.adjust', 'commission.view', 'commission.settle');

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
JOIN `permissions` p
WHERE r.`code` = 'admin' AND p.`code` <> 'access.system_role.assign';

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `roles` r
JOIN `permissions` p
WHERE r.`code` = 'super_admin';

INSERT INTO `commission_rules` (`level`, `customer_type`, `base_type`, `rate`, `min_amount`, `status`)
SELECT 1, 'retail', 'profit', 0.200000, 0.000000, 'active'
WHERE NOT EXISTS (
  SELECT 1 FROM `commission_rules`
  WHERE `level` = 1 AND `customer_type` = 'retail' AND `status` = 'active'
);

-- Payload archive metadata is added idempotently so this script can upgrade an existing install.
SET @apizes_column_exists := (
  SELECT COUNT(*) FROM `information_schema`.`columns`
  WHERE `table_schema` = DATABASE() AND `table_name` = 'api_call_payloads' AND `column_name` = 'archive_path'
);
SET @apizes_column_sql := IF(@apizes_column_exists = 0,
  'ALTER TABLE `api_call_payloads` ADD COLUMN `archive_path` VARCHAR(500) NULL COMMENT ''归档文件相对路径'' AFTER `archived_at`',
  'SELECT 1');
PREPARE apizes_column_statement FROM @apizes_column_sql;
EXECUTE apizes_column_statement;
DEALLOCATE PREPARE apizes_column_statement;

SET @apizes_column_exists := (
  SELECT COUNT(*) FROM `information_schema`.`columns`
  WHERE `table_schema` = DATABASE() AND `table_name` = 'api_call_payloads' AND `column_name` = 'archive_line'
);
SET @apizes_column_sql := IF(@apizes_column_exists = 0,
  'ALTER TABLE `api_call_payloads` ADD COLUMN `archive_line` INT UNSIGNED NULL COMMENT ''归档文件中的 NDJSON 行号'' AFTER `archive_path`',
  'SELECT 1');
PREPARE apizes_column_statement FROM @apizes_column_sql;
EXECUTE apizes_column_statement;
DEALLOCATE PREPARE apizes_column_statement;

SET @apizes_column_exists := (
  SELECT COUNT(*) FROM `information_schema`.`columns`
  WHERE `table_schema` = DATABASE() AND `table_name` = 'api_call_payloads' AND `column_name` = 'archive_checksum'
);
SET @apizes_column_sql := IF(@apizes_column_exists = 0,
  'ALTER TABLE `api_call_payloads` ADD COLUMN `archive_checksum` CHAR(64) NULL COMMENT ''归档 NDJSON 行 SHA-256 校验值'' AFTER `archive_line`',
  'SELECT 1');
PREPARE apizes_column_statement FROM @apizes_column_sql;
EXECUTE apizes_column_statement;
DEALLOCATE PREPARE apizes_column_statement;

SET @apizes_index_exists := (
  SELECT COUNT(*) FROM `information_schema`.`statistics`
  WHERE `table_schema` = DATABASE() AND `table_name` = 'api_call_payloads' AND `index_name` = 'idx_api_call_payloads_archive_candidate'
);
SET @apizes_index_sql := IF(@apizes_index_exists = 0,
  'ALTER TABLE `api_call_payloads` ADD INDEX `idx_api_call_payloads_archive_candidate` (`archived_at`, `created_at`, `id`)',
  'SELECT 1');
PREPARE apizes_index_statement FROM @apizes_index_sql;
EXECUTE apizes_index_statement;
DEALLOCATE PREPARE apizes_index_statement;

-- Persist one compact metadata row per historical archive file. Future status
-- queries aggregate this table instead of scanning all archived payload rows.
SET @apizes_archive_disk := COALESCE(
  (SELECT NULLIF(`value`, '') FROM `system_settings` WHERE `key` = 'storage.default_disk' LIMIT 1),
  'local'
);
INSERT IGNORE INTO `payload_archive_batches`
  (`batch_no`, `disk`, `archive_path`, `payload_count`, `original_size_bytes`,
   `storage_size_bytes`, `content_checksum`, `first_payload_id`, `last_payload_id`,
   `status`, `completed_at`, `created_at`, `updated_at`)
SELECT CONCAT('legacy-', MD5(CONCAT(@apizes_archive_disk, ':', `archive_path`))),
       @apizes_archive_disk, `archive_path`, COUNT(*), COALESCE(SUM(`payload_size_bytes`), 0),
       NULL, NULL, MIN(`id`), MAX(`id`), 'completed', MAX(`archived_at`),
       MAX(`archived_at`), MAX(`archived_at`)
FROM `api_call_payloads`
WHERE `archived_at` IS NOT NULL AND `archive_path` IS NOT NULL
GROUP BY `archive_path`;
