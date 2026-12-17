<?php

namespace Tests\Feature;

use App\Models\PaymentAttempt;
use App\Models\PaymentRefund;
use App\Models\RechargeOrder;
use App\Models\Role;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\PaymentManager;
use App\Services\Payments\PaymentResult;
use App\Services\Payments\PaymentRefundService;
use App\Services\Payments\RefundResult;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class NativePaymentRefundTest extends PlatformTestCase
{
    public function test_external_recharge_refund_settles_locally_only_after_provider_success(): void
    {
        config(['apizes.payments.alipay.enabled' => true]);
        [$user, $order, $attempt] = $this->setupPayment();
        $gateway = $this->refundGateway('alipay', new RefundResult('processing', 'ignored', '4.440000', channel: 'alipay'));
        $this->app->instance(PaymentManager::class, new PaymentManager(['alipay' => $gateway]));
        $refunds = app(PaymentRefundService::class);

        $processing = $refunds->request($attempt, $user->id, '用户申请退款');
        $this->assertSame('processing', $processing->status);
        $this->assertSame('5.000000', $user->wallet->fresh()->balance);
        $this->assertSame('4.440000', $user->wallet->fresh()->frozen_balance);
        $this->assertSame('paid', $order->fresh()->status);

        $processing->forceFill(['status' => 'processing'])->save();
        $succeeded = $refunds->confirmSucceeded($processing, new RefundResult('succeeded', $processing->refund_no, '4.440000', 'ALI_REFUND_1', channel: 'alipay'));
        $this->assertSame('succeeded', $succeeded->status);
        $this->assertSame('refunded', $order->fresh()->status);
        $this->assertSame('0.560000', $user->wallet->fresh()->balance);
        $this->assertSame('0.000000', $user->wallet->fresh()->frozen_balance);
        $this->assertFalse((bool) $succeeded->wallet_reserved);
    }

    public function test_failed_external_recharge_refund_releases_reserved_balance(): void
    {
        config(['apizes.payments.alipay.enabled' => true]);
        [$user, $order, $attempt] = $this->setupPayment();
        $gateway = $this->refundGateway('alipay', new RefundResult('failed', 'ignored', '4.440000', 'ALI_REFUND_FAILED', channel: 'alipay'));
        $this->app->instance(PaymentManager::class, new PaymentManager(['alipay' => $gateway]));

        $refund = app(PaymentRefundService::class)->request($attempt, $user->id, '支付渠道失败测试');

        $this->assertSame('failed', $refund->status);
        $this->assertSame('5.000000', $user->wallet->fresh()->balance);
        $this->assertSame('0.000000', $user->wallet->fresh()->frozen_balance);
        $this->assertFalse((bool) $refund->fresh()->wallet_reserved);
        $this->assertSame('paid', $order->fresh()->status);
    }

    public function test_refund_notification_is_idempotent_and_rejects_channel_mismatch(): void
    {
        config(['apizes.payments.alipay.enabled' => true, 'apizes.payments.wechat.enabled' => true]);
        [$user, $order, $attempt] = $this->setupPayment();
        $refund = PaymentRefund::query()->create([
            'refund_no' => 'RFNOTIFYALIPAY', 'payment_attempt_id' => $attempt->id,
            'business_type' => 'recharge', 'business_order_id' => $order->id,
            'business_order_no' => $order->order_no, 'user_id' => $user->id,
            'amount' => '4.440000', 'currency' => 'CNY', 'reason' => '通知测试',
            'status' => 'processing', 'wallet_reserved' => false,
        ]);
        $alipayResult = new RefundResult('succeeded', $refund->refund_no, '4.440000', 'ALI_REFUND_NOTIFY', 'ALI_REFUND_EVENT', channel: 'alipay');
        $this->app->instance(PaymentManager::class, new PaymentManager([
            'alipay' => $this->refundNotificationGateway('alipay', $alipayResult),
            'wechat' => $this->refundNotificationGateway('wechat', $alipayResult),
        ]));

        $this->post('/api/payment/notify/alipay/refund', ['notify' => 'signed'])
            ->assertOk()->assertSeeText('success');
        $this->post('/api/payment/notify/alipay/refund', ['notify' => 'signed'])
            ->assertOk()->assertSeeText('success');

        $this->assertSame('succeeded', $refund->fresh()->status);
        $this->assertSame('0.560000', $user->wallet->fresh()->balance);
        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('wallet_ledger')->where('idempotency_key', 'payment_refund:'.$refund->id)->count());

        $this->postJson('/api/payment/notify/wechat/refund', ['notify' => 'signed'])
            ->assertStatus(400)->assertJsonPath('code', 'FAIL');
        $this->assertSame('succeeded', $refund->fresh()->status);
    }

    private function setupPayment(): array
    {
        $user = User::query()->create([
            'username' => 'refund_native', 'email' => 'refund_native@example.com',
            'password' => Hash::make('Secret123!'), 'referral_code' => 'REFNATIVE', 'status' => 'active',
        ]);
        $user->roles()->attach(Role::query()->where('code', 'user')->value('id'), ['created_at' => now()]);
        Wallet::query()->create(['user_id' => $user->id, 'balance' => '5.000000', 'frozen_balance' => '0.000000', 'currency' => 'CNY', 'status' => 'active']);
        $order = RechargeOrder::query()->create([
            'order_no' => 'RONATIVE_REFUND', 'user_id' => $user->id, 'idempotency_key' => 'native-refund',
            'amount' => '4.440000', 'payment_fee' => '0.000000', 'payment_method' => 'alipay',
            'status' => 'paid', 'external_trade_no' => 'ALI_PAYMENT_1', 'paid_at' => now(),
        ]);
        $attempt = PaymentAttempt::query()->create([
            'payment_no' => 'PTNATIVE_REFUND', 'business_type' => 'recharge', 'business_order_id' => $order->id,
            'business_order_no' => $order->order_no, 'user_id' => $user->id, 'channel' => 'alipay',
            'amount' => '4.440000', 'currency' => 'CNY', 'status' => 'paid', 'provider_trade_no' => 'ALI_PAYMENT_1',
        ]);
        return [$user, $order, $attempt];
    }

    private function refundGateway(string $channel, RefundResult $result): PaymentGateway
    {
        return new class($channel, $result) implements PaymentGateway
        {
            public function __construct(private readonly string $name, private readonly RefundResult $result) {}
            public function channel(): string { return $this->name; }
            public function createNativePayment(string $outTradeNo, string $subject, string $amount, string $notifyUrl, CarbonImmutable $expiresAt): PaymentResult { throw new \LogicException('not used'); }
            public function queryPayment(string $outTradeNo): PaymentResult { throw new \LogicException('not used'); }
            public function closePayment(string $outTradeNo): PaymentResult { throw new \LogicException('not used'); }
            public function refund(string $outTradeNo, string $outRefundNo, string $amount, string $reason, string $notifyUrl): RefundResult { return $this->result; }
            public function queryRefund(string $outRefundNo, ?string $outTradeNo = null): RefundResult { return $this->result; }
            public function parsePaymentNotification(Request $request): PaymentResult { throw new \LogicException('not used'); }
            public function parseRefundNotification(Request $request): RefundResult { throw new \LogicException('not used'); }
        };
    }

    private function refundNotificationGateway(string $channel, RefundResult $result): PaymentGateway
    {
        return new class($channel, $result) implements PaymentGateway
        {
            public function __construct(private readonly string $name, private readonly RefundResult $result) {}
            public function channel(): string { return $this->name; }
            public function createNativePayment(string $outTradeNo, string $subject, string $amount, string $notifyUrl, CarbonImmutable $expiresAt): PaymentResult { throw new \LogicException('not used'); }
            public function queryPayment(string $outTradeNo): PaymentResult { throw new \LogicException('not used'); }
            public function closePayment(string $outTradeNo): PaymentResult { throw new \LogicException('not used'); }
            public function refund(string $outTradeNo, string $outRefundNo, string $amount, string $reason, string $notifyUrl): RefundResult { throw new \LogicException('not used'); }
            public function queryRefund(string $outRefundNo, ?string $outTradeNo = null): RefundResult { throw new \LogicException('not used'); }
            public function parsePaymentNotification(Request $request): PaymentResult { throw new \LogicException('not used'); }
            public function parseRefundNotification(Request $request): RefundResult { return $this->result; }
        };
    }
}
