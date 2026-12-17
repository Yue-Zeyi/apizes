<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('user_identity_verifications')) {
            return;
        }

        $duplicate = DB::table('user_identity_verifications')
            ->select('id_number_hash')
            ->groupBy('id_number_hash')
            ->havingRaw('COUNT(*) > 1')
            ->first();
        if ($duplicate) {
            throw new RuntimeException('实名认证证件摘要存在重复记录，请先完成数据治理再应用唯一约束。');
        }

        if ($this->indexExists('idx_identity_verifications_id_hash')) {
            Schema::table('user_identity_verifications', fn (Blueprint $table) => $table->dropIndex(
                'idx_identity_verifications_id_hash'
            ));
        }
        if (! $this->indexExists('uk_identity_verifications_id_hash')) {
            Schema::table('user_identity_verifications', fn (Blueprint $table) => $table->unique(
                'id_number_hash',
                'uk_identity_verifications_id_hash'
            ));
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('user_identity_verifications')) {
            return;
        }
        if ($this->indexExists('uk_identity_verifications_id_hash')) {
            Schema::table('user_identity_verifications', fn (Blueprint $table) => $table->dropUnique(
                'uk_identity_verifications_id_hash'
            ));
        }
        if (! $this->indexExists('idx_identity_verifications_id_hash')) {
            Schema::table('user_identity_verifications', fn (Blueprint $table) => $table->index(
                'id_number_hash',
                'idx_identity_verifications_id_hash'
            ));
        }
    }

    private function indexExists(string $index): bool
    {
        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::getDatabaseName())
            ->where('table_name', 'user_identity_verifications')
            ->where('index_name', $index)
            ->exists();
    }
};
