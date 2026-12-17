<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('user_identity_verifications')) {
            Schema::create('user_identity_verifications', function (Blueprint $table): void {
                $table->id()->comment('实名认证记录主键 ID');
                $table->foreignId('user_id')->unique()->comment('用户 ID')->constrained('users')->cascadeOnDelete();
                $table->text('real_name_ciphertext')->comment('真实姓名加密密文，不保存明文');
                $table->text('id_number_ciphertext')->comment('证件号码加密密文，不保存明文');
                $table->char('id_number_hash', 64)->comment('证件号码标准化后的 SHA-256 摘要，用于跨用户重复检测');
                $table->string('id_number_masked', 32)->comment('证件号码脱敏展示值');
                $table->string('mobile_masked', 32)->nullable()->comment('实名认证手机号脱敏展示值');
                $table->string('status', 20)->default('pending')->comment('审核状态：pending/approved/rejected');
                $table->string('reject_reason', 500)->nullable()->comment('驳回原因');
                $table->timestamp('submitted_at')->nullable()->comment('提交时间');
                $table->timestamp('reviewed_at')->nullable()->comment('审核时间');
                $table->foreignId('reviewer_user_id')->nullable()->comment('审核人用户 ID')->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['status', 'submitted_at'], 'idx_identity_verifications_status_submitted');
                $table->unique('id_number_hash', 'uk_identity_verifications_id_hash');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_identity_verifications');
    }
};
