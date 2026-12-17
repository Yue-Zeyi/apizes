<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('api_user_daily_stats')) {
            return;
        }

        Schema::create('api_user_daily_stats', function (Blueprint $table): void {
            $table->id()->comment('用户日统计主键 ID');
            $table->date('stat_date')->comment('统计日期');
            $table->unsignedBigInteger('user_id')->comment('用户 ID');
            $table->string('customer_type', 32)->default('retail')->comment('客户类型');
            $table->unsignedBigInteger('total_calls')->default(0)->comment('调用总次数');
            $table->unsignedBigInteger('success_calls')->default(0)->comment('成功调用次数');
            $table->decimal('spend_amount', 20, 6)->default(0)->comment('成功调用消费金额');
            $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate()->comment('最后汇总时间');
            $table->unique(['stat_date', 'user_id', 'customer_type'], 'uk_api_user_daily_stats_dimension');
            $table->index(['user_id', 'stat_date'], 'idx_api_user_daily_stats_user_date');
            $table->index(['stat_date', 'user_id'], 'idx_api_user_daily_stats_date_user');
            $table->foreign('user_id', 'fk_api_user_daily_stats_user')->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_user_daily_stats');
    }
};
