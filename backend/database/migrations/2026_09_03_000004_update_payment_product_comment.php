<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('payment_attempts', 'product_code')) {
            DB::statement("ALTER TABLE `payment_attempts` MODIFY `product_code` VARCHAR(40) NULL COMMENT '支付产品编码：alipay.native/alipay.page/alipay.wap/wechat.native/wechat.h5/wechat.jsapi/wechat.app'");
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('payment_attempts', 'product_code')) {
            DB::statement("ALTER TABLE `payment_attempts` MODIFY `product_code` VARCHAR(40) NULL COMMENT '支付产品编码：alipay.native/alipay.wap/wechat.native/wechat.h5/wechat.jsapi/wechat.app'");
        }
    }
};
