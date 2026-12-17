<?php

namespace Tests\Feature;

use App\Jobs\ReconcilePaymentAttempt;
use App\Models\PaymentAttempt;
use App\Models\RechargeOrder;
use App\Models\Role;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\PaymentGatewayException;
use App\Services\Payments\PaymentManager;
use App\Services\Payments\PaymentResult;
use App\Services\Payments\PaymentReconciliationService;
use App\Services\Payments\RefundResult;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;

class PaymentReconciliationTest extends PlatformTestCase
{
    public function test_due_payment_is_queried_and_settled_once(): void
    {
        config(['apizes.payments.alipay.enabled' => true]);
        [$user, $order, $attempt] = $this->attempt('alipay');
        $this->app->instance(PaymentManager::class, new PaymentManager([
            'alipay' => $this->gateway('alipay', new PaymentResult('paid', $order->order_no, '6.660000', 'ALI_QUERY_1', channel: 'alipay')),
        ]));

        $settled = app(PaymentReconciliationService::class)->reconcile($attempt);

        $this->assertSame('paid', $settled->status);
        $this->assertSame(1, $settled->query_attempts);
        $this->assertSame('6.660000', $user->wallet->fresh()->balance);
    }

    public function test_retryable_query_failure_preserves_order_and_schedules_retry(): void
    {
        config(['apizes.payments.wechat.enabled' => true]);
        [, $order, $attempt] = $this->attempt('wechat');
        $this->app->instance(PaymentManager::class, new PaymentManager([
            'wechat' => $this->gateway('wechat', new PaymentGatewayException('PAYMENT_GATEWAY_UNAVAILABLE', '微信支付暂时不可用', true)),
        ]));

        $result = app(PaymentReconciliationService::class)->reconcile($attempt);

        $this->assertSame('pending', $result->status);
        $this->assertSame('pending', $order->fresh()->status);
        $this->assertSame('PAYMENT_GATEWAY_UNAVAILABLE', $result->last_error_code);
        $this->assertNotNull($result->next_query_at);
    }

    public function test_expired_unpaid_attempt_is_closed_after_final_query(): void
    {
        config(['apizes.payments.alipay.enabled' => true]);
        [, $order, $attempt] = $this->attempt('alipay');
        $attempt->forceFill(['expires_at' => now()->subMinute()])->save();
        $gateway = $this->gateway('alipay', new PaymentResult('pending', $order->order_no, '6.660000', channel: 'alipay'), true);
        $this->app->instance(PaymentManager::class, new PaymentManager(['alipay' => $gateway]));

        $result = app(PaymentReconciliationService::class)->reconcile($attempt);

        $this->assertSame('closed', $result->status);
        $this->assertSame('closed', $order->fresh()->status);
    }

    public function test_reconciliation_command_dispatches_only_due_attempts(): void
    {
        Queue::fake();
        [, , $due] = $this->attempt('alipay');
        [, , $future] = $this->attempt('wechat', 'FUTURE');
        $future->forceFill(['next_query_at' => now()->addHour()])->save();

        $this->artisan('apizes:reconcile-payments')->assertSuccessful();

        Queue::assertPushed(ReconcilePaymentAttempt::class, 1);
        Queue::assertPushed(fn (ReconcilePaymentAttempt $job) => $job->paymentAttemptId === $due->id);
    }

    private function attempt(string $channel, string $suffix = ''): array
    {
        $suffix = $suffix ?: strtoupper($channel);
        $user = User::query()->create([
            'username' => 'reconcile_'.strtolower($suffix), 'email' => 'reconcile_'.strtolower($suffix).'@example.com',
            'password' => Hash::make('Secret123!'), 'referral_code' => 'REC'.strtoupper($suffix), 'status' => 'active',
        ]);
        $user->roles()->attach(Role::query()->where('code', 'user')->value('id'), ['created_at' => now()]);
        Wallet::query()->create(['user_id' => $user->id, 'balance' => '0.000000', 'frozen_balance' => '0.000000', 'currency' => 'CNY', 'status' => 'active']);
        $order = RechargeOrder::query()->create([
            'order_no' => 'ROREC'.$suffix, 'user_id' => $user->id, 'idempotency_key' => 'rec-'.$suffix,
            'amount' => '6.660000', 'payment_fee' => '0.000000', 'payment_method' => $channel, 'status' => 'pending',
        ]);
        $attempt = PaymentAttempt::query()->create([
            'payment_no' => 'PTREC'.$suffix, 'business_type' => 'recharge', 'business_order_id' => $order->id,
            'business_order_no' => $order->order_no, 'user_id' => $user->id, 'channel' => $channel,
            'amount' => '6.660000', 'currency' => 'CNY', 'status' => 'pending', 'next_query_at' => now()->subSecond(),
        ]);
        return [$user, $order, $attempt];
    }

    private function gateway(string $channel, PaymentResult|PaymentGatewayException $queryResult, bool $close = false): PaymentGateway
    {
        return new class($channel, $queryResult, $close) implements PaymentGateway
        {
            public function __construct(private readonly string $name, private readonly PaymentResult|PaymentGatewayException $queryResult, private readonly bool $close) {}
            public function channel(): string { return $this->name; }
            public function createNativePayment(string $outTradeNo, string $subject, string $amount, string $notifyUrl, CarbonImmutable $expiresAt): PaymentResult { throw new \LogicException('not used'); }
            public function queryPayment(string $outTradeNo): PaymentResult { if ($this->queryResult instanceof PaymentGatewayException) throw $this->queryResult; return $this->queryResult; }
            public function closePayment(string $outTradeNo): PaymentResult { if (! $this->close) throw new \LogicException('not used'); return new PaymentResult('closed', $outTradeNo, '0.000000', channel: $this->name); }
            public function refund(string $outTradeNo, string $outRefundNo, string $amount, string $reason, string $notifyUrl): RefundResult { throw new \LogicException('not used'); }
            public function queryRefund(string $outRefundNo, ?string $outTradeNo = null): RefundResult { throw new \LogicException('not used'); }
            public function parsePaymentNotification(Request $request): PaymentResult { throw new \LogicException('not used'); }
            public function parseRefundNotification(Request $request): RefundResult { throw new \LogicException('not used'); }
        };
    }
}
