<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('recharge_orders')) {
            return;
        }
        if (! Schema::hasColumn('recharge_orders', 'idempotency_key')) {
            Schema::table('recharge_orders', function (Blueprint $table): void {
                $table->string('idempotency_key', 128)->nullable()->after('user_id')->comment('充值请求幂等键，同一用户不可重复处理');
            });
        }
        // MySQL permits multiple NULL values, so legacy rows remain compatible.
        $indexes = collect(Schema::getIndexes('recharge_orders'))->pluck('name')->all();
        if (! in_array('uk_recharge_orders_user_idempotency', $indexes, true)) {
            Schema::table('recharge_orders', function (Blueprint $table): void {
                $table->unique(['user_id', 'idempotency_key'], 'uk_recharge_orders_user_idempotency');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('recharge_orders')) {
            return;
        }
        $indexes = collect(Schema::getIndexes('recharge_orders'))->pluck('name')->all();
        if (in_array('uk_recharge_orders_user_idempotency', $indexes, true)) {
            Schema::table('recharge_orders', fn (Blueprint $table) => $table->dropUnique('uk_recharge_orders_user_idempotency'));
        }
        if (Schema::hasColumn('recharge_orders', 'idempotency_key')) {
            Schema::table('recharge_orders', fn (Blueprint $table) => $table->dropColumn('idempotency_key'));
        }
    }
};
