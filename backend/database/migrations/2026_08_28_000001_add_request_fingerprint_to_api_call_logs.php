<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('api_call_logs')) {
            return;
        }
        if (! Schema::hasColumn('api_call_logs', 'request_fingerprint')) {
            Schema::table('api_call_logs', function (Blueprint $table): void {
                $table->char('request_fingerprint', 64)
                    ->nullable()
                    ->after('idempotency_key')
                    ->comment('规范化请求体 SHA-256 指纹，用于幂等键复用校验');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('api_call_logs')) {
            return;
        }
        if (Schema::hasColumn('api_call_logs', 'request_fingerprint')) {
            Schema::table('api_call_logs', function (Blueprint $table): void {
                $table->dropColumn('request_fingerprint');
            });
        }
    }
};
