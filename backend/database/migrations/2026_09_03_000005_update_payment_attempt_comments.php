<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('payment_attempts')) {
            return;
        }

        if (Schema::hasColumn('payment_attempts', 'pay_url')) {
            DB::statement("ALTER TABLE `payment_attempts` MODIFY `pay_url` TEXT NULL COMMENT '渠道支付跳转内容：Native 为二维码 URL，电脑网站支付为收银台 HTML'");
        }
        if (Schema::hasColumn('payment_attempts', 'expires_at')) {
            DB::statement("ALTER TABLE `payment_attempts` MODIFY `expires_at` DATETIME NULL COMMENT '渠道支付过期时间'");
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('payment_attempts')) {
            return;
        }

        if (Schema::hasColumn('payment_attempts', 'pay_url')) {
            DB::statement("ALTER TABLE `payment_attempts` MODIFY `pay_url` TEXT NULL COMMENT '渠道二维码支付 URL'");
        }
        if (Schema::hasColumn('payment_attempts', 'expires_at')) {
            DB::statement("ALTER TABLE `payment_attempts` MODIFY `expires_at` DATETIME NULL COMMENT '二维码支付过期时间'");
        }
    }
};
