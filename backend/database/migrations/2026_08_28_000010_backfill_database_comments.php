<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('api_call_logs', 'request_fingerprint')) {
            DB::statement("ALTER TABLE `api_call_logs` MODIFY COLUMN `request_fingerprint` CHAR(64) NULL COMMENT '规范化请求体 SHA-256 指纹，用于幂等键复用校验'");
        }
        if (Schema::hasColumn('package_orders', 'idempotency_key')) {
            DB::statement("ALTER TABLE `package_orders` MODIFY COLUMN `idempotency_key` VARCHAR(128) NULL COMMENT '第三方套餐订单创建幂等键，同一用户不可重复创建'");
        }
        if (Schema::hasColumn('recharge_orders', 'idempotency_key')) {
            DB::statement("ALTER TABLE `recharge_orders` MODIFY COLUMN `idempotency_key` VARCHAR(128) NULL COMMENT '充值请求幂等键，同一用户不可重复处理'");
        }
        if (Schema::hasTable('user_identity_verifications')) {
            DB::statement("ALTER TABLE `user_identity_verifications` MODIFY COLUMN `created_at` TIMESTAMP NULL COMMENT '创建时间', MODIFY COLUMN `updated_at` TIMESTAMP NULL COMMENT '最后更新时间', COMMENT = '用户实名认证资料与审核状态表'");
        }
        if (Schema::hasTable('api_user_daily_stats')) {
            DB::statement("ALTER TABLE `api_user_daily_stats` COMMENT = '用户 API 调用按日汇总表'");
        }
    }

    public function down(): void
    {
        // Metadata-only comment backfills are intentionally retained on rollback.
    }
};
