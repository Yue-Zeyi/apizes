<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_call_payloads', function (Blueprint $table): void {
            $table->json('request_snapshot')
                ->nullable()
                ->comment('用户提交给平台的原始请求快照')
                ->change();
            $table->json('response_snapshot')
                ->nullable()
                ->comment('平台最终返回给用户的原始响应快照')
                ->change();
        });
    }

    public function down(): void
    {
        Schema::table('api_call_payloads', function (Blueprint $table): void {
            $table->json('request_snapshot')
                ->nullable()
                ->comment('脱敏后的请求摘要')
                ->change();
            $table->json('response_snapshot')
                ->nullable()
                ->comment('脱敏后的响应摘要')
                ->change();
        });
    }
};
