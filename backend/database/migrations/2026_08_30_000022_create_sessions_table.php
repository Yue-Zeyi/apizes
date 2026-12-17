<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sessions')) {
            return;
        }

        Schema::create('sessions', function (Blueprint $table): void {
            $table->string('id')->primary()->comment('Laravel 浏览器会话 ID，仅服务端保存');
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete()->comment('登录用户 ID，未登录会话为空');
            $table->string('ip_address', 45)->nullable()->comment('会话最近请求 IP 地址');
            $table->text('user_agent')->nullable()->comment('会话最近请求 User-Agent');
            $table->longText('payload')->comment('Laravel 加密或序列化会话数据');
            $table->unsignedInteger('last_activity')->index('idx_sessions_last_activity')->comment('最近活动 Unix 时间戳');
            $table->dateTime('created_at')->useCurrent()->comment('会话首次创建时间');
            $table->index(['user_id', 'last_activity'], 'idx_sessions_user_activity');
            $table->comment('控制台 HttpOnly 浏览器登录会话表');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
    }
};
