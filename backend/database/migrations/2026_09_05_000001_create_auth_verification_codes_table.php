<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('auth_verification_codes')) {
            return;
        }

        Schema::create('auth_verification_codes', function (Blueprint $table): void {
            $table->id()->comment('验证码记录主键 ID');
            $table->string('channel', 16)->comment('验证渠道：email 邮箱，phone 手机号');
            $table->string('purpose', 32)->comment('验证码用途：register 注册等');
            $table->char('target_hash', 64)->comment('目标地址哈希，不保存邮箱或手机号明文');
            $table->string('target_masked', 128)->comment('脱敏后的目标地址，仅用于审计和状态展示');
            $table->char('code_hash', 64)->comment('验证码 HMAC 哈希，不保存验证码明文');
            $table->unsignedTinyInteger('attempts')->default(0)->comment('已失败校验次数，达到上限后作废');
            $table->dateTime('expires_at')->comment('验证码失效时间');
            $table->dateTime('consumed_at')->nullable()->comment('消费或主动作废时间');
            $table->string('request_ip', 45)->nullable()->comment('发送请求 IP 地址');
            $table->timestamps();

            $table->index(
                ['channel', 'purpose', 'target_hash', 'created_at'],
                'idx_auth_verification_target_created'
            );
            $table->index(['expires_at', 'consumed_at'], 'idx_auth_verification_expiry');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auth_verification_codes');
    }
};

