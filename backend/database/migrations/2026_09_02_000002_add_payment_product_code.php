<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('payment_attempts', 'product_code')) {
            Schema::table('payment_attempts', function (Blueprint $table): void {
                $table->string('product_code', 40)->nullable()->after('channel')->comment('支付产品编码：alipay.native/alipay.page/alipay.wap/wechat.native/wechat.h5/wechat.jsapi/wechat.app');
                $table->index(['product_code', 'status', 'created_at'], 'idx_payment_attempts_product_status');
            });
        }
        if (Schema::hasTable('payment_attempts')) {
            DB::table('payment_attempts')->whereNull('product_code')->update([
                'product_code' => DB::raw("CASE WHEN channel = 'wechat' THEN 'wechat.native' ELSE 'alipay.native' END"),
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('payment_attempts', 'product_code')) {
            Schema::table('payment_attempts', function (Blueprint $table): void {
                $table->dropIndex('idx_payment_attempts_product_status');
                $table->dropColumn('product_code');
            });
        }
    }
};
