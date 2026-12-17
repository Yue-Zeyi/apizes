<?php

namespace Tests\Feature;

use App\Models\ApiPackage;
use App\Models\ApiProduct;
use App\Models\PackageOrder;
use App\Models\PaymentAttempt;
use App\Models\RechargeOrder;
use App\Models\Role;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Payments\PaymentResult;
use App\Services\Payments\PaymentSettlementService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class PaymentSettlementTest extends PlatformTestCase
{
    public function test_recharge_settlement_is_atomic_idempotent_and_amount_safe(): void
    {
        $user = $this->createUser('settle_recharge');
        $order = RechargeOrder::query()->create([
            'order_no' => 'ROSETTLE001', 'user_id' => $user->id, 'idempotency_key' => 'settle-1',
            'amount' => '12.500000', 'payment_fee' => '0.000000', 'payment_method' => 'alipay', 'status' => 'pending',
        ]);
        $attempt = $this->attempt('recharge', $order, 'alipay');
        $result = new PaymentResult('paid', $order->order_no, '12.500000', 'ALI_SETTLE_1', occurredAt: CarbonImmutable::now(), channel: 'alipay');
        $service = app(PaymentSettlementService::class);

        $settled = $service->settle($attempt, $result);
        $this->assertSame('paid', $settled->status);
        $this->assertSame('12.500000', $user->wallet->fresh()->balance);
        $this->assertSame(1, DB::table('wallet_ledger')->where('idempotency_key', 'recharge:'.$order->id)->count());

        $replayed = $service->settle($attempt, $result);
        $this->assertSame($settled->id, $replayed->id);
        $this->assertSame(1, DB::table('wallet_ledger')->where('idempotency_key', 'recharge:'.$order->id)->count());

        $mismatch = new PaymentResult('paid', $order->order_no, '12.510000', 'ALI_SETTLE_1', channel: 'alipay');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('PAYMENT_AMOUNT_MISMATCH');
        $service->settle($attempt, $mismatch);
    }

    public function test_package_settlement_grants_one_entitlement_and_rejects_duplicate_trade_number(): void
    {
        $user = $this->createUser('settle_package');
        $product = ApiProduct::query()->create([
            'code' => 'settle.package', 'name' => '结算套餐商品', 'version' => 'v1', 'endpoint' => '/api/v1/settle/package',
            'default_retail_price' => '2.000000', 'billing_mode' => 'package_only', 'status' => 'active',
        ]);
        $package = ApiPackage::query()->create([
            'code' => 'SETTLE100', 'product_id' => $product->id, 'name' => '结算套餐', 'sale_price' => '2.000000',
            'total_units' => 100, 'validity_days' => 30, 'status' => 'active',
        ]);
        $order = PackageOrder::query()->create([
            'order_no' => 'POSETTLE001', 'user_id' => $user->id, 'idempotency_key' => 'settle-package-1',
            'package_id' => $package->id, 'product_id' => $product->id, 'package_code_snapshot' => $package->code,
            'package_name_snapshot' => $package->name, 'unit_price' => '2.000000', 'quantity' => 1, 'total_units' => 100,
            'validity_days' => 30, 'total_amount' => '2.000000', 'payment_fee' => '0.000000', 'payment_method' => 'wechat', 'status' => 'pending',
        ]);
        $attempt = $this->attempt('package', $order, 'wechat');
        $result = new PaymentResult('paid', $order->order_no, '2.000000', 'WX_SETTLE_1', channel: 'wechat');
        $service = app(PaymentSettlementService::class);

        $service->settle($attempt, $result);
        $service->settle($attempt, $result);
        $this->assertSame(1, DB::table('user_packages')->where('order_id', $order->id)->count());
        $this->assertSame('paid', $order->fresh()->status);

        $otherOrder = $order->replicate();
        $otherOrder->forceFill(['order_no' => 'POSETTLE002', 'idempotency_key' => 'settle-package-2'])->save();
        $otherAttempt = $this->attempt('package', $otherOrder, 'wechat', 'PTSETTLE002');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('PAYMENT_TRADE_NO_DUPLICATED');
        $service->settle($otherAttempt, new PaymentResult('paid', $otherOrder->order_no, '2.000000', 'WX_SETTLE_1', channel: 'wechat'));
    }

    public function test_settlement_rejects_channel_mismatch_and_tracks_non_paid_states(): void
    {
        $user = $this->createUser('settle_state');
        $order = RechargeOrder::query()->create([
            'order_no' => 'ROSETTLE003', 'user_id' => $user->id, 'amount' => '1.000000',
            'payment_fee' => '0.000000', 'payment_method' => 'wechat', 'status' => 'pending',
        ]);
        $attempt = $this->attempt('recharge', $order, 'wechat', 'PTSETTLE003');
        $service = app(PaymentSettlementService::class);
        $pending = $service->settle($attempt, new PaymentResult('pending', $order->order_no, '1.000000', channel: 'wechat'));
        $this->assertSame('pending', $pending->status);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('PAYMENT_CHANNEL_MISMATCH');
        $service->settle($attempt, new PaymentResult('paid', $order->order_no, '1.000000', 'WX_BAD', channel: 'alipay'));
    }

    private function attempt(string $type, PackageOrder|RechargeOrder $order, string $channel, string $paymentNo = 'PTSETTLE001'): PaymentAttempt
    {
        return PaymentAttempt::query()->create([
            'payment_no' => $paymentNo, 'business_type' => $type, 'business_order_id' => $order->id,
            'business_order_no' => $order->order_no, 'user_id' => $order->user_id, 'channel' => $channel,
            'amount' => $order->total_amount ?? $order->amount, 'currency' => 'CNY', 'status' => 'creating',
        ]);
    }

    private function createUser(string $username): User
    {
        $user = User::query()->create([
            'username' => $username, 'email' => $username.'@example.com', 'password' => Hash::make('Secret123!'),
            'referral_code' => strtoupper(substr($username, 0, 16)), 'status' => 'active',
        ]);
        $user->roles()->attach(Role::query()->where('code', 'user')->value('id'), ['created_at' => now()]);
        Wallet::query()->create(['user_id' => $user->id, 'balance' => '0.000000', 'frozen_balance' => '0.000000', 'currency' => 'CNY', 'status' => 'active']);
        return $user;
    }
}
