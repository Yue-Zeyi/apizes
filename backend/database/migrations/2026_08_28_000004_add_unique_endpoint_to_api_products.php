<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('api_products')) {
            return;
        }

        $indexes = collect(Schema::getIndexes('api_products'))->pluck('name')->all();
        if (in_array('uk_api_products_endpoint', $indexes, true)) {
            return;
        }

        $duplicates = DB::table('api_products')
            ->select('endpoint')
            ->whereNotNull('endpoint')
            ->groupBy('endpoint')
            ->havingRaw('COUNT(*) > 1')
            ->limit(1)
            ->exists();
        if ($duplicates) {
            throw new RuntimeException('无法建立商品 endpoint 唯一索引：现有数据包含重复路径，请先清理重复商品。');
        }

        Schema::table('api_products', function (Blueprint $table): void {
            $table->unique('endpoint', 'uk_api_products_endpoint');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('api_products')) {
            return;
        }

        $indexes = collect(Schema::getIndexes('api_products'))->pluck('name')->all();
        if (in_array('uk_api_products_endpoint', $indexes, true)) {
            Schema::table('api_products', fn (Blueprint $table) => $table->dropUnique('uk_api_products_endpoint'));
        }
    }
};
