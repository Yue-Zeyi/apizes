<?php

namespace Tests\Feature;

use App\Models\PaymentAttempt;
use App\Models\RechargeOrder;
use App\Models\Role;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\PaymentGatewayException;
use App\Services\Payments\PaymentManager;
use App\Services\Payments\PaymentResult;
use App\Services\Payments\RefundResult;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class NativePaymentNotificationTest extends PlatformTestCase
{
    public function test_verified_alipay_notification_credits_wallet_once_and_returns_plain_success(): void
    {
        config(['apizes.payments.alipay.enabled' => true]);
        [$user, $order, $attempt] = $this->rechargeAttempt('alipay');
        $this->app->instance(PaymentManager::class, new PaymentManager([
            'alipay' => $this->notificationGateway('alipay', new PaymentResult(
                'paid', $order->order_no, '8.880000', 'ALI_NOTIFY_1', channel: 'alipay',
            )),
        ]));

        $this->post('/api/payment/notify/alipay', ['signed' => 'payload'])
            ->assertOk()->assertSeeText('success')->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
        $this->post('/api/payment/notify/alipay', ['signed' => 'payload'])
            ->assertOk()->assertSeeText('success');

        $this->assertSame('paid', $attempt->fresh()->status);
        $this->assertSame('8.880000', $user->wallet->fresh()->balance);
        $this->assertSame(1, DB::table('wallet_ledger')->where('idempotency_key', 'recharge:'.$order->id)->count());
    }

    public function test_invalid_wechat_notification_fails_without_changing_business_state(): void
    {
        config(['apizes.payments.wechat.enabled' => true]);
        [, $order, $attempt] = $this->rechargeAttempt('wechat');
        $gateway = $this->notificationGateway('wechat', new PaymentGatewayException(
            'PAYMENT_SIGNATURE_INVALID', '微信支付通知签名无效',
        ));
        $this->app->instance(PaymentManager::class, new PaymentManager(['wechat' => $gateway]));

        $this->postJson('/api/payment/notify/wechat', ['id' => 'bad'])
            ->assertStatus(400)
            ->assertJsonPath('code', 'FAIL');

        $this->assertSame('pending', $order->fresh()->status);
        $this->assertSame('pending', $attempt->fresh()->status);
        $this->assertDatabaseCount('wallet_ledger', 0);
    }

    private function rechargeAttempt(string $channel): array
    {
        $user = User::query()->create([
            'username' => 'notify_'.$channel,
            'email' => 'notify_'.$channel.'@example.com',
            'password' => Hash::make('Secret123!'),
            'referral_code' => strtoupper('notify_'.$channel),
            'status' => 'active',
        ]);
        $user->roles()->attach(Role::query()->where('code', 'user')->value('id'), ['created_at' => now()]);
        Wallet::query()->create(['user_id' => $user->id, 'balance' => '0.000000', 'frozen_balance' => '0.000000', 'currency' => 'CNY', 'status' => 'active']);
        $order = RechargeOrder::query()->create([
            'order_no' => 'RONOTIFY'.strtoupper($channel), 'user_id' => $user->id,
            'idempotency_key' => 'notify-'.$channel, 'amount' => '8.880000',
            'payment_fee' => '0.000000', 'payment_method' => $channel, 'status' => 'pending',
        ]);
        $attempt = PaymentAttempt::query()->create([
            'payment_no' => 'PTNOTIFY'.strtoupper($channel), 'business_type' => 'recharge',
            'business_order_id' => $order->id, 'business_order_no' => $order->order_no,
            'user_id' => $user->id, 'channel' => $channel, 'amount' => '8.880000',
            'currency' => 'CNY', 'status' => 'pending',
        ]);

        return [$user, $order, $attempt];
    }

    private function notificationGateway(string $channel, PaymentResult|PaymentGatewayException $notification): PaymentGateway
    {
        return new class($channel, $notification) implements PaymentGateway
        {
            public function __construct(private readonly string $name, private readonly PaymentResult|PaymentGatewayException $notification) {}
            public function channel(): string { return $this->name; }
            public function createNativePayment(string $outTradeNo, string $subject, string $amount, string $notifyUrl, CarbonImmutable $expiresAt): PaymentResult { throw new \LogicException('not used'); }
            public function queryPayment(string $outTradeNo): PaymentResult { throw new \LogicException('not used'); }
            public function closePayment(string $outTradeNo): PaymentResult { throw new \LogicException('not used'); }
            public function refund(string $outTradeNo, string $outRefundNo, string $amount, string $reason, string $notifyUrl): RefundResult { throw new \LogicException('not used'); }
            public function queryRefund(string $outRefundNo, ?string $outTradeNo = null): RefundResult { throw new \LogicException('not used'); }
            public function parsePaymentNotification(Request $request): PaymentResult
            {
                if ($this->notification instanceof PaymentGatewayException) {
                    throw $this->notification;
                }
                return $this->notification;
            }
            public function parseRefundNotification(Request $request): RefundResult { throw new \LogicException('not used'); }
        };
    }
}
