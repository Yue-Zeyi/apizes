<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_call_payloads', function (Blueprint $table): void {
            if (! Schema::hasColumn('api_call_payloads', 'upstream_request_snapshot')) {
                $table->json('upstream_request_snapshot')->nullable()->after('response_snapshot')->comment('发往上游的请求摘要，凭证和值已脱敏');
            }
            if (! Schema::hasColumn('api_call_payloads', 'upstream_http_status')) {
                $table->unsignedSmallInteger('upstream_http_status')->nullable()->after('upstream_request_snapshot')->comment('上游原始 HTTP 状态码');
            }
            if (! Schema::hasColumn('api_call_payloads', 'upstream_response_headers')) {
                $table->json('upstream_response_headers')->nullable()->after('upstream_http_status')->comment('上游原始响应头');
            }
            if (! Schema::hasColumn('api_call_payloads', 'upstream_response_body')) {
                $table->longText('upstream_response_body')->nullable()->after('upstream_response_headers')->comment('上游原始响应体，按原始字节内容保存');
            }
            if (! Schema::hasColumn('api_call_payloads', 'upstream_response_size_bytes')) {
                $table->unsignedInteger('upstream_response_size_bytes')->nullable()->after('upstream_response_body')->comment('上游原始响应体大小（字节）');
            }
            if (! Schema::hasColumn('api_call_payloads', 'upstream_response_is_json')) {
                $table->boolean('upstream_response_is_json')->nullable()->after('upstream_response_size_bytes')->comment('上游响应是否可解析为 JSON');
            }
            if (! Schema::hasColumn('api_call_payloads', 'upstream_transport_error')) {
                $table->string('upstream_transport_error', 500)->nullable()->after('upstream_response_is_json')->comment('上游连接或传输错误摘要');
            }
        });
    }

    public function down(): void
    {
        $columns = array_values(array_filter([
            'upstream_request_snapshot', 'upstream_http_status',
            'upstream_response_headers', 'upstream_response_body',
            'upstream_response_size_bytes', 'upstream_response_is_json',
            'upstream_transport_error',
        ], fn (string $column): bool => Schema::hasColumn('api_call_payloads', $column)));
        if ($columns !== []) {
            Schema::table('api_call_payloads', function (Blueprint $table) use ($columns): void {
                $table->dropColumn($columns);
            });
        }
    }
};
