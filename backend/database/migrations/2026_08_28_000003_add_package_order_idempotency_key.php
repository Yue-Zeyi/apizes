<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('package_orders')) {
            return;
        }
        if (! Schema::hasColumn('package_orders', 'idempotency_key')) {
            Schema::table('package_orders', function (Blueprint $table): void {
                $table->string('idempotency_key', 128)->nullable()->after('user_id')->comment('第三方套餐订单创建幂等键，同一用户不可重复创建');
            });
        }
        $indexes = collect(Schema::getIndexes('package_orders'))->pluck('name')->all();
        if (! in_array('uk_package_orders_user_idempotency', $indexes, true)) {
            Schema::table('package_orders', function (Blueprint $table): void {
                $table->unique(['user_id', 'idempotency_key'], 'uk_package_orders_user_idempotency');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('package_orders')) {
            return;
        }
        $indexes = collect(Schema::getIndexes('package_orders'))->pluck('name')->all();
        if (in_array('uk_package_orders_user_idempotency', $indexes, true)) {
            Schema::table('package_orders', fn (Blueprint $table) => $table->dropUnique('uk_package_orders_user_idempotency'));
        }
        if (Schema::hasColumn('package_orders', 'idempotency_key')) {
            Schema::table('package_orders', fn (Blueprint $table) => $table->dropColumn('idempotency_key'));
        }
    }
};
