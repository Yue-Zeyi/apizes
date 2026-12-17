<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('payload_archive_batches')) {
            Schema::create('payload_archive_batches', function (Blueprint $table): void {
                $table->id()->comment('归档批次主键 ID');
                $table->string('batch_no', 64)->unique('uk_payload_archive_batches_no')->comment('归档批次唯一编号');
                $table->string('disk', 64)->comment('归档文件所在 Laravel 存储磁盘');
                $table->string('archive_path', 500)->comment('归档文件相对路径');
                $table->unsignedBigInteger('payload_count')->comment('批次包含的调用详情数量');
                $table->unsignedBigInteger('original_size_bytes')->default(0)->comment('归档文件压缩前字节数');
                $table->unsignedBigInteger('storage_size_bytes')->nullable()->comment('归档文件实际存储字节数，历史回填可能为空');
                $table->char('content_checksum', 64)->nullable()->comment('归档压缩文件 SHA-256 校验值');
                $table->unsignedBigInteger('first_payload_id')->nullable()->comment('批次首个调用详情 ID');
                $table->unsignedBigInteger('last_payload_id')->nullable()->comment('批次末个调用详情 ID');
                $table->string('status', 20)->default('completed')->comment('批次状态：completed/failed');
                $table->dateTime('completed_at')->nullable()->comment('归档批次完成时间');
                $table->timestamps();
                $table->unique(['disk', 'archive_path'], 'uk_payload_archive_batches_disk_path');
                $table->index(['archive_path', 'status', 'completed_at'], 'idx_payload_archive_batches_path_status');
                $table->index(['status', 'completed_at', 'id'], 'idx_payload_archive_batches_status_time');
                $table->comment('调用详情归档批次元数据表，避免状态页扫描百万级详情记录');
            });
        }

        if (! Schema::hasTable('api_call_payloads') || ! Schema::hasColumn('api_call_payloads', 'archive_path')) {
            return;
        }

        $disk = (string) config('apizes.payload_archive_disk', 'local');
        DB::insert(<<<'SQL'
            INSERT IGNORE INTO payload_archive_batches
                (batch_no, disk, archive_path, payload_count, original_size_bytes,
                 storage_size_bytes, content_checksum, first_payload_id, last_payload_id,
                 status, completed_at, created_at, updated_at)
            SELECT CONCAT('legacy-', MD5(CONCAT(?, ':', archive_path))), ?, archive_path,
                   COUNT(*), COALESCE(SUM(payload_size_bytes), 0), NULL, NULL,
                   MIN(id), MAX(id), 'completed', MAX(archived_at), MAX(archived_at), MAX(archived_at)
            FROM api_call_payloads
            WHERE archived_at IS NOT NULL AND archive_path IS NOT NULL
            GROUP BY archive_path
            SQL, [$disk, $disk]);
    }

    public function down(): void
    {
        Schema::dropIfExists('payload_archive_batches');
    }
};
