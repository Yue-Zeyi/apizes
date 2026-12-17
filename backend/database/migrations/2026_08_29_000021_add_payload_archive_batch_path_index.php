<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('payload_archive_batches') || $this->indexExists()) {
            return;
        }

        DB::statement(
            'ALTER TABLE payload_archive_batches '
            .'ADD INDEX idx_payload_archive_batches_path_status (archive_path, status, completed_at)'
        );
    }

    public function down(): void
    {
        if (! Schema::hasTable('payload_archive_batches') || ! $this->indexExists()) {
            return;
        }

        DB::statement(
            'ALTER TABLE payload_archive_batches DROP INDEX idx_payload_archive_batches_path_status'
        );
    }

    private function indexExists(): bool
    {
        return DB::table('information_schema.statistics')
            ->where('table_schema', DB::connection()->getDatabaseName())
            ->where('table_name', 'payload_archive_batches')
            ->where('index_name', 'idx_payload_archive_batches_path_status')
            ->exists();
    }
};
