<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('payment_attempts')) {
            Schema::create('payment_attempts', function (Blueprint $table): void {
                $table->id()->comment('支付尝试主键 ID');
                $table->string('payment_no', 40)->comment('平台支付单号');
                $table->string('business_type', 20)->comment('业务类型：recharge/package');
                $table->unsignedBigInteger('business_order_id')->comment('业务订单主键 ID');
                $table->string('business_order_no', 40)->comment('业务订单号快照');
                $table->foreignId('user_id')->comment('付款用户 ID')->constrained('users')->restrictOnDelete();
                $table->string('channel', 20)->comment('支付渠道：alipay/wechat');
                $table->decimal('amount', 20, 6)->comment('应付金额');
                $table->char('currency', 3)->default('CNY')->comment('支付币种代码');
                $table->string('status', 32)->default('creating')->comment('支付状态：creating/pending/settlement_pending/paid/closed/failed');
                $table->string('provider_prepay_id', 128)->nullable()->comment('渠道预支付标识');
                $table->string('provider_trade_no', 128)->nullable()->comment('渠道支付交易号');
                $table->text('pay_url')->nullable()->comment('渠道二维码支付 URL');
                $table->string('notification_id', 128)->nullable()->comment('最近渠道通知唯一标识');
                $table->char('notification_digest', 64)->nullable()->comment('最近渠道通知 SHA-256 摘要');
                $table->json('provider_summary')->nullable()->comment('递归脱敏后的渠道响应摘要');
                $table->string('last_error_code', 64)->nullable()->comment('最后稳定错误码');
                $table->string('last_error_message', 500)->nullable()->comment('最后中文错误说明');
                $table->unsignedInteger('query_attempts')->default(0)->comment('主动查单累计次数');
                $table->dateTime('expires_at')->nullable()->comment('二维码支付过期时间');
                $table->dateTime('paid_at')->nullable()->comment('渠道支付确认时间');
                $table->dateTime('closed_at')->nullable()->comment('支付关闭时间');
                $table->dateTime('last_queried_at')->nullable()->comment('最近主动查单时间');
                $table->dateTime('next_query_at')->nullable()->comment('下次允许主动查单时间');
                $table->timestamp('created_at')->nullable()->comment('创建时间');
                $table->timestamp('updated_at')->nullable()->comment('最后更新时间');

                $table->unique('payment_no', 'uk_payment_attempts_no');
                $table->unique(['business_type', 'business_order_id'], 'uk_payment_attempts_business_order');
                $table->unique('provider_trade_no', 'uk_payment_attempts_provider_trade');
                $table->index(['status', 'next_query_at', 'id'], 'idx_payment_attempts_reconcile');
                $table->index(['user_id', 'created_at', 'id'], 'idx_payment_attempts_user_created');
            });
            DB::statement("ALTER TABLE `payment_attempts` COMMENT = '第三方支付尝试表'");
            DB::statement("ALTER TABLE `payment_attempts` ADD CONSTRAINT `chk_payment_attempts_amount` CHECK (`amount` > 0)");
            DB::statement("ALTER TABLE `payment_attempts` ADD CONSTRAINT `chk_payment_attempts_business_type` CHECK (`business_type` IN ('recharge','package'))");
            DB::statement("ALTER TABLE `payment_attempts` ADD CONSTRAINT `chk_payment_attempts_channel` CHECK (`channel` IN ('alipay','wechat'))");
            DB::statement("ALTER TABLE `payment_attempts` ADD CONSTRAINT `chk_payment_attempts_status` CHECK (`status` IN ('creating','pending','settlement_pending','paid','closed','failed'))");
        }

        if (! Schema::hasTable('payment_refunds')) {
            Schema::create('payment_refunds', function (Blueprint $table): void {
                $table->id()->comment('支付退款主键 ID');
                $table->string('refund_no', 40)->comment('平台退款单号');
                $table->foreignId('payment_attempt_id')->comment('原支付尝试 ID')->constrained('payment_attempts')->restrictOnDelete();
                $table->string('business_type', 20)->comment('业务类型：recharge/package');
                $table->unsignedBigInteger('business_order_id')->comment('业务订单主键 ID');
                $table->string('business_order_no', 40)->comment('业务订单号快照');
                $table->foreignId('user_id')->comment('退款所属用户 ID')->constrained('users')->restrictOnDelete();
                $table->foreignId('operator_user_id')->nullable()->comment('发起退款的后台用户 ID')->constrained('users')->nullOnDelete();
                $table->decimal('amount', 20, 6)->comment('申请原路退款金额');
                $table->char('currency', 3)->default('CNY')->comment('退款币种代码');
                $table->string('reason', 500)->comment('退款原因');
                $table->string('status', 32)->default('created')->comment('退款状态：created/processing/local_settlement_failed/succeeded/failed/closed');
                $table->boolean('wallet_reserved')->default(false)->comment('充值退款金额是否已在用户钱包中预占');
                $table->string('provider_refund_no', 128)->nullable()->comment('渠道退款单号');
                $table->string('notification_id', 128)->nullable()->comment('最近退款通知唯一标识');
                $table->char('notification_digest', 64)->nullable()->comment('最近退款通知 SHA-256 摘要');
                $table->json('provider_summary')->nullable()->comment('递归脱敏后的渠道退款摘要');
                $table->string('last_error_code', 64)->nullable()->comment('最后稳定错误码');
                $table->string('last_error_message', 500)->nullable()->comment('最后中文错误说明');
                $table->unsignedInteger('query_attempts')->default(0)->comment('退款主动查询累计次数');
                $table->dateTime('requested_at')->nullable()->comment('向渠道提交退款时间');
                $table->dateTime('succeeded_at')->nullable()->comment('渠道退款及本地冲正确认时间');
                $table->dateTime('failed_at')->nullable()->comment('退款明确失败时间');
                $table->dateTime('last_queried_at')->nullable()->comment('最近退款主动查询时间');
                $table->dateTime('next_query_at')->nullable()->comment('下次允许退款查询时间');
                $table->timestamp('created_at')->nullable()->comment('创建时间');
                $table->timestamp('updated_at')->nullable()->comment('最后更新时间');

                $table->unique('refund_no', 'uk_payment_refunds_no');
                $table->unique('payment_attempt_id', 'uk_payment_refunds_attempt');
                $table->unique('provider_refund_no', 'uk_payment_refunds_provider_refund');
                $table->index(['status', 'next_query_at', 'id'], 'idx_payment_refunds_reconcile');
                $table->index(['user_id', 'created_at', 'id'], 'idx_payment_refunds_user_created');
            });
            DB::statement("ALTER TABLE `payment_refunds` COMMENT = '第三方原路退款记录表'");
            DB::statement("ALTER TABLE `payment_refunds` ADD CONSTRAINT `chk_payment_refunds_amount` CHECK (`amount` > 0)");
            DB::statement("ALTER TABLE `payment_refunds` ADD CONSTRAINT `chk_payment_refunds_business_type` CHECK (`business_type` IN ('recharge','package'))");
            DB::statement("ALTER TABLE `payment_refunds` ADD CONSTRAINT `chk_payment_refunds_status` CHECK (`status` IN ('created','processing','local_settlement_failed','succeeded','failed','closed'))");
        }

        if (! Schema::hasColumn('recharge_orders', 'refunded_at')) {
            Schema::table('recharge_orders', function (Blueprint $table): void {
                $table->dateTime('refunded_at')->nullable()->after('paid_at')->comment('充值原路退款完成时间');
            });
        }
        if (! Schema::hasColumn('payment_refunds', 'wallet_reserved')) {
            Schema::table('payment_refunds', function (Blueprint $table): void {
                $table->boolean('wallet_reserved')->default(false)->after('status')->comment('充值退款金额是否已在用户钱包中预占');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('recharge_orders', 'refunded_at')) {
            Schema::table('recharge_orders', function (Blueprint $table): void {
                $table->dropColumn('refunded_at');
            });
        }
        if (Schema::hasColumn('payment_refunds', 'wallet_reserved')) {
            Schema::table('payment_refunds', function (Blueprint $table): void {
                $table->dropColumn('wallet_reserved');
            });
        }
        Schema::dropIfExists('payment_refunds');
        Schema::dropIfExists('payment_attempts');
    }
};
