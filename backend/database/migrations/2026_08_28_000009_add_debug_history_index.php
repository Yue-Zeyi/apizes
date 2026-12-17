<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! $this->indexExists('idx_api_call_logs_user_product_created')) {
            Schema::table('api_call_logs', fn (Blueprint $table) => $table->index(
                ['user_id', 'product_id', 'created_at', 'id'],
                'idx_api_call_logs_user_product_created'
            ));
        }
    }

    public function down(): void
    {
        if ($this->indexExists('idx_api_call_logs_user_product_created')) {
            Schema::table('api_call_logs', fn (Blueprint $table) => $table->dropIndex(
                'idx_api_call_logs_user_product_created'
            ));
        }
    }

    private function indexExists(string $index): bool
    {
        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', 'api_call_logs')
            ->where('index_name', $index)
            ->exists();
    }
};
