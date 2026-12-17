<?php

namespace Tests\Feature;

use App\Models\ApiPackage;
use App\Models\ApiProduct;
use App\Models\PaymentAttempt;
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
use Illuminate\Support\Facades\Hash;

class NativePaymentCheckoutTest extends PlatformTestCase
{
    public function test_external_recharge_returns_payment_details_and_reuses_idempotent_attempt(): void
    {
        config(['apizes.payments.enabled' => true, 'apizes.payments.alipay.enabled' => true]);
        $user = $this->createUser('checkout_recharge');
        $this->app->instance(PaymentManager::class, new PaymentManager(['alipay' => $this->fakeGateway('alipay')]));

        $first = $this->actingAs($user, 'sanctum')->withHeaders(['Idempotency-Key' => 'checkout-recharge-1'])
            ->postJson('/api/console/v1/recharges/external', ['amount' => '10.010000', 'payment_method' => 'alipay'])
            ->assertCreated();
        $first->assertJsonStructure(['data' => ['order', 'payment']])->assertJsonPath('data.payment.status', 'pending');
        $paymentNo = $first->json('data.payment.payment_no');

        $second = $this->actingAs($user, 'sanctum')->withHeaders(['Idempotency-Key' => 'checkout-recharge-1'])
            ->postJson('/api/console/v1/recharges/external', ['amount' => '10.010000', 'payment_method' => 'alipay'])
            ->assertOk();
        $this->assertSame($paymentNo, $second->json('data.payment.payment_no'));
        $this->assertSame(1, PaymentAttempt::query()->where('user_id', $user->id)->count());
    }

    public function test_external_package_checkout_rejects_fractional_fen_and_payment_state_is_owner_only(): void
    {
        config(['apizes.payments.enabled' => true, 'apizes.payments.wechat.enabled' => true]);
        $user = $this->createUser('checkout_package');
        $other = $this->createUser('checkout_other');
        $product = ApiProduct::query()->create([
            'code' => 'checkout.package', 'name' => '下单商品', 'version' => 'v1', 'endpoint' => '/api/v1/checkout/package',
            'default_retail_price' => '1.010001', 'billing_mode' => 'package_only', 'status' => 'active',
        ]);
        $package = ApiPackage::query()->create([
            'code' => 'CHECKOUT100', 'product_id' => $product->id, 'name' => '非分套餐', 'sale_price' => '1.010001',
            'total_units' => 100, 'validity_days' => 30, 'status' => 'active',
        ]);
        $this->app->instance(PaymentManager::class, new PaymentManager(['wechat' => $this->fakeGateway('wechat')]));

        $this->actingAs($user, 'sanctum')->withHeaders(['Idempotency-Key' => 'checkout-package-bad'])
            ->postJson('/api/console/v1/package-orders/external', ['package_id' => $package->id, 'quantity' => 1, 'payment_method' => 'wechat'])
            ->assertStatus(422)->assertJsonPath('code', 'PAYMENT_AMOUNT_SCALE_INVALID');
        $this->assertDatabaseCount('payment_attempts', 0);

        $package->update(['sale_price' => '2.000000']);
        $created = $this->actingAs($user, 'sanctum')->withHeaders(['Idempotency-Key' => 'checkout-package-good'])
            ->postJson('/api/console/v1/package-orders/external', ['package_id' => $package->id, 'quantity' => 1, 'payment_method' => 'wechat'])
            ->assertCreated();
        $paymentId = $created->json('data.payment.id');
        $this->actingAs($other, 'sanctum')->getJson('/api/console/v1/payments/'.$paymentId)
            ->assertNotFound();
        $this->actingAs($user, 'sanctum')->getJson('/api/console/v1/payments/'.$paymentId)
            ->assertOk()->assertJsonPath('data.status', 'pending');
    }

    public function test_finance_order_lists_include_payment_and_refund_summary_without_sensitive_payload(): void
    {
        config(['apizes.payments.enabled' => true, 'apizes.payments.alipay.enabled' => true]);
        $user = $this->createUser('checkout_summary');
        $this->app->instance(PaymentManager::class, new PaymentManager(['alipay' => $this->fakeGateway('alipay')]));

        $created = $this->actingAs($user, 'sanctum')->withHeaders(['Idempotency-Key' => 'checkout-summary-1'])
            ->postJson('/api/console/v1/recharges/external', ['amount' => '3.000000', 'payment_method' => 'alipay'])
            ->assertCreated();
        $paymentNo = $created->json('data.payment.payment_no');

        $this->actingAs($user, 'sanctum')->getJson('/api/console/v1/recharges')
            ->assertOk()
            ->assertJsonPath('data.data.0.payment.payment_no', $paymentNo)
            ->assertJsonPath('data.data.0.payment.status_text', '待支付')
            ->assertJsonMissingPath('data.data.0.payment.pay_url')
            ->assertJsonMissingPath('data.data.0.payment.provider_summary');
    }

    public function test_payment_product_is_validated_independently_and_persisted(): void
    {
        config(['apizes.payments.enabled' => true, 'apizes.payments.alipay.enabled' => true]);
        $user = $this->createUser('checkout_product');
        $this->app->instance(PaymentManager::class, new PaymentManager(['alipay' => $this->fakeGateway('alipay')]));

        $this->actingAs($user, 'sanctum')->withHeaders(['Idempotency-Key' => 'checkout-product-unsupported'])
            ->postJson('/api/console/v1/recharges/external', [
                'amount' => '1.000000', 'payment_method' => 'alipay', 'payment_product' => 'alipay.wap',
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'PAYMENT_PRODUCT_UNSUPPORTED');

        $created = $this->actingAs($user, 'sanctum')->withHeaders(['Idempotency-Key' => 'checkout-product-native'])
            ->postJson('/api/console/v1/recharges/external', [
                'amount' => '1.000000', 'payment_method' => 'alipay', 'payment_product' => 'alipay.native',
            ])
            ->assertCreated();

        $this->assertSame('alipay.native', $created->json('data.payment.product_code'));
        $this->assertDatabaseHas('payment_attempts', ['product_code' => 'alipay.native']);
    }

    private function fakeGateway(string $channel): PaymentGateway
    {
        return new class($channel) implements PaymentGateway
        {
            public function __construct(private readonly string $name) {}
            public function channel(): string { return $this->name; }
            public function createNativePayment(string $outTradeNo, string $subject, string $amount, string $notifyUrl, CarbonImmutable $expiresAt): PaymentResult
            { return new PaymentResult('pending', $outTradeNo, $amount, providerPrepayId: 'PREPAY_1', payUrl: 'https://pay.example.test/'.$outTradeNo, expiresAt: $expiresAt, channel: $this->name); }
            public function queryPayment(string $outTradeNo): PaymentResult { throw new \LogicException('not used'); }
            public function closePayment(string $outTradeNo): PaymentResult { throw new \LogicException('not used'); }
            public function refund(string $outTradeNo, string $outRefundNo, string $amount, string $reason, string $notifyUrl): RefundResult { throw new \LogicException('not used'); }
            public function queryRefund(string $outRefundNo, ?string $outTradeNo = null): RefundResult { throw new \LogicException('not used'); }
            public function parsePaymentNotification(Request $request): PaymentResult { throw new \LogicException('not used'); }
            public function parseRefundNotification(Request $request): RefundResult { throw new \LogicException('not used'); }
        };
    }

    private function createUser(string $username): User
    {
        $user = User::query()->create(['username' => $username, 'email' => $username.'@example.com', 'password' => Hash::make('Secret123!'), 'referral_code' => strtoupper(substr($username, 0, 16)), 'status' => 'active']);
        $user->roles()->attach(Role::query()->where('code', 'user')->value('id'), ['created_at' => now()]);
        Wallet::query()->create(['user_id' => $user->id, 'balance' => '0.000000', 'frozen_balance' => '0.000000', 'currency' => 'CNY', 'status' => 'active']);
        return $user;
    }
}
