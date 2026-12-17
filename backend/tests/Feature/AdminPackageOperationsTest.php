<?php

namespace Tests\Feature;

use App\Models\ApiPackage;
use App\Models\ApiProduct;
use App\Models\Provider;
use App\Models\Role;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Billing\PackageOrderService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AdminPackageOperationsTest extends PlatformTestCase
{
    public function test_external_package_payment_confirmation_is_idempotent(): void
    {
        $buyer = $this->createUser('external_buyer', 'user');
        $finance = $this->createUser('external_finance', 'finance');
        $package = $this->createPackage('EXTERNAL100');

        $created = $this->actingAs($buyer, 'sanctum')->withHeaders(['Idempotency-Key' => 'external_payment_once'])->postJson('/api/console/v1/package-orders/external', [
            'package_id' => $package->id,
            'quantity' => 2,
            'payment_method' => 'alipay',
        ]);
        $created->assertCreated()->assertJsonPath('data.status', 'pending');
        $orderId = $created->json('data.id');

        $payload = ['external_trade_no' => 'ALI_DEMO_20260827001', 'payment_fee' => '0.020000'];
        $this->actingAs($finance, 'sanctum')
            ->postJson("/api/admin/v1/package-orders/{$orderId}/confirm", $payload)
            ->assertOk()->assertJsonPath('data.status', 'paid');
        $this->actingAs($finance, 'sanctum')
            ->postJson("/api/admin/v1/package-orders/{$orderId}/confirm", $payload)
            ->assertOk()->assertJsonPath('data.status', 'paid');

        $this->assertSame(1, DB::table('user_packages')->where('order_id', $orderId)->count());
        $this->assertDatabaseHas('user_packages', [
            'order_id' => $orderId,
            'total_units' => 200,
            'available_units' => 200,
            'payment_fee' => '0.020000',
        ]);
        $this->assertSame(1, DB::table('package_quota_ledger')->where('order_id', $orderId)->where('entry_type', 'grant')->count());
    }

    public function test_external_package_order_creation_and_callback_reject_reuse_mismatches(): void
    {
        $buyer = $this->createUser('external_idem_buyer', 'user');
        $finance = $this->createUser('external_idem_finance', 'finance');
        $package = $this->createPackage('EXTERNAL_IDEM100');
        $headers = ['Idempotency-Key' => 'external_order_once'];
        $first = $this->actingAs($buyer, 'sanctum')->withHeaders($headers)->postJson('/api/console/v1/package-orders/external', [
            'package_id' => $package->id, 'quantity' => 1, 'payment_method' => 'alipay',
        ]);
        $first->assertCreated();
        $this->actingAs($buyer, 'sanctum')->withHeaders($headers)->postJson('/api/console/v1/package-orders/external', [
            'package_id' => $package->id, 'quantity' => 2, 'payment_method' => 'alipay',
        ])->assertStatus(422)->assertJsonPath('code', 'REQUEST_DUPLICATED');
        $orderId = $first->json('data.id');
        $this->actingAs($finance, 'sanctum')->postJson("/api/admin/v1/package-orders/{$orderId}/confirm", [
            'external_trade_no' => 'PAYMENT_AMOUNT_BAD', 'payment_fee' => '0.000000', 'paid_amount' => '0.010000',
        ])->assertStatus(422)->assertJsonPath('code', 'PAYMENT_AMOUNT_MISMATCH');
    }

    public function test_external_package_order_requires_idempotency_key(): void
    {
        $buyer = $this->createUser('external_missing_key', 'user');
        $package = $this->createPackage('EXTERNAL_MISSING_KEY');

        $this->actingAs($buyer, 'sanctum')->postJson('/api/console/v1/package-orders/external', [
            'package_id' => $package->id,
            'quantity' => 1,
            'payment_method' => 'wechat',
        ])->assertStatus(422)->assertJsonPath('code', 'REQUEST_INVALID');
    }

    public function test_admin_can_refund_an_unused_wallet_package_once(): void
    {
        $buyer = $this->createUser('refund_buyer', 'user', '10.000000');
        $finance = $this->createUser('refund_finance', 'finance');
        $package = $this->createPackage('REFUND100');
        $order = app(PackageOrderService::class)->purchaseWithWallet($buyer, $package, 1, 'refund_purchase');

        $this->actingAs($finance, 'sanctum')->postJson("/api/admin/v1/package-orders/{$order->id}/refund", [
            'reason' => '客户误购，套餐尚未使用',
        ])->assertOk()->assertJsonPath('data.status', 'refunded');

        $this->assertSame('10.000000', $buyer->wallet->fresh()->balance);
        $this->assertDatabaseHas('user_packages', [
            'order_id' => $order->id,
            'status' => 'refunded',
            'available_units' => 0,
            'refunded_units' => 100,
        ]);
        $this->assertDatabaseHas('package_quota_ledger', ['order_id' => $order->id, 'entry_type' => 'refund', 'units' => -100]);

        $this->actingAs($finance, 'sanctum')->postJson("/api/admin/v1/package-orders/{$order->id}/refund", [
            'reason' => '重复请求',
        ])->assertOk()->assertJsonPath('data.status', 'refunded');
        $this->assertSame('10.000000', $buyer->wallet->fresh()->balance);
    }

    public function test_historical_package_refund_rebuilds_payment_and_refund_dates(): void
    {
        $buyer = $this->createUser('pkg_hist_buyer', 'user', '10.000000');
        $finance = $this->createUser('pkg_hist_finance', 'finance');
        $package = $this->createPackage('PKGHIST100');
        $order = app(PackageOrderService::class)->purchaseWithWallet($buyer, $package, 1, 'pkg_hist_purchase');
        $paidAt = now()->subDay()->setTime(12, 0);
        DB::table('package_orders')->where('id', $order->id)->update(['paid_at' => $paidAt]);
        $order->refresh();

        $this->artisan('apizes:aggregate-daily', ['date' => $paidAt->toDateString()])->assertSuccessful();
        $this->assertDatabaseHas('api_package_daily_stats', [
            'stat_date' => $paidAt->toDateString(),
            'package_id' => $package->id,
            'paid_amount' => '2.000000',
        ]);

        $this->actingAs($finance, 'sanctum')->postJson("/api/admin/v1/package-orders/{$order->id}/refund", [
            'reason' => '跨日套餐退款',
        ])->assertOk();

        $this->assertDatabaseHas('api_package_daily_stats', [
            'stat_date' => $paidAt->toDateString(),
            'package_id' => $package->id,
            'paid_amount' => '0.000000',
        ]);
        $this->assertDatabaseHas('api_package_daily_stats', [
            'stat_date' => now()->toDateString(),
            'package_id' => $package->id,
            'refunded_orders' => 1,
        ]);
    }

    public function test_admin_quota_adjustment_preserves_the_counter_invariant(): void
    {
        $buyer = $this->createUser('adjust_buyer', 'user', '10.000000');
        $finance = $this->createUser('adjust_finance', 'finance');
        $package = $this->createPackage('ADJUST100');
        $order = app(PackageOrderService::class)->purchaseWithWallet($buyer, $package, 1, 'adjust_purchase');
        $userPackageId = DB::table('user_packages')->where('order_id', $order->id)->value('id');

        $this->actingAs($finance, 'sanctum')->postJson("/api/admin/v1/user-packages/{$userPackageId}/adjust", [
            'units' => 5,
            'reason' => '活动赠送',
        ])->assertOk()->assertJsonPath('data.available_units', 105)->assertJsonPath('data.total_units', 105);
        $this->actingAs($finance, 'sanctum')->postJson("/api/admin/v1/user-packages/{$userPackageId}/adjust", [
            'units' => -3,
            'reason' => '修正多发额度',
        ])->assertOk()->assertJsonPath('data.available_units', 102)->assertJsonPath('data.total_units', 102);

        $row = DB::table('user_packages')->where('id', $userPackageId)->first();
        $this->assertSame((int) $row->total_units, (int) $row->available_units + (int) $row->reserved_units
            + (int) $row->consumed_units + (int) $row->expired_units + (int) $row->refunded_units);
        $this->assertSame(2, DB::table('package_quota_ledger')->where('user_package_id', $userPackageId)->where('entry_type', 'adjust')->count());
    }

    public function test_admin_can_page_user_packages_and_quota_ledger(): void
    {
        $buyer = $this->createUser('quota_reader_buyer', 'user', '10.000000');
        $finance = $this->createUser('quota_reader_finance', 'finance');
        $package = $this->createPackage('QUOTAREAD100');
        $order = app(PackageOrderService::class)->purchaseWithWallet($buyer, $package, 1, 'quota_reader_purchase');
        $userPackageId = DB::table('user_packages')->where('order_id', $order->id)->value('id');

        $this->actingAs($finance, 'sanctum')->getJson('/api/admin/v1/user-packages')
            ->assertOk()->assertJsonPath('data.data.0.id', $userPackageId);
        $this->actingAs($finance, 'sanctum')->getJson('/api/admin/v1/quota-ledger?user_package_id='.$userPackageId)
            ->assertOk()->assertJsonPath('data.data.0.entry_type', 'grant');
    }

    public function test_provider_credentials_are_encrypted_and_secrets_are_never_returned(): void
    {
        $admin = $this->createUser('credential_admin', 'admin');
        $provider = Provider::query()->create([
            'code' => 'credential_provider', 'name' => '凭证测试供应商', 'base_url' => 'https://provider.example.com',
            'status' => 'active', 'health_status' => 'unknown',
        ]);

        $created = $this->actingAs($admin, 'sanctum')->postJson('/api/admin/v1/provider-credentials', [
            'provider_id' => $provider->id,
            'name' => '生产凭证',
            'credentials' => ['app_key' => 'public-key', 'app_secret' => 'top-secret-value'],
            'status' => 'active',
        ]);
        $created->assertCreated()->assertJsonPath('data.credential_keys.1', 'app_secret')->assertJsonMissing(['top-secret-value']);
        $credentialId = $created->json('data.id');
        $stored = DB::table('provider_credentials')->where('id', $credentialId)->value('credentials_encrypted');
        $this->assertStringNotContainsString('top-secret-value', $stored);

        $this->actingAs($admin, 'sanctum')->getJson('/api/admin/v1/provider-credentials')
            ->assertOk()->assertJsonMissing(['top-secret-value']);
        $this->actingAs($admin, 'sanctum')->deleteJson("/api/admin/v1/provider-credentials/{$credentialId}")
            ->assertOk();
        $this->assertDatabaseMissing('provider_credentials', ['id' => $credentialId]);
    }

    private function createUser(string $username, string $role, string $balance = '0.000000'): User
    {
        $user = User::query()->create([
            'username' => $username,
            'email' => $username.'@example.com',
            'password' => Hash::make('Secret123!'),
            'referral_code' => strtoupper(substr($username, 0, 16)),
            'status' => 'active',
        ]);
        $user->roles()->attach(Role::query()->where('code', $role)->value('id'), ['created_at' => now()]);
        Wallet::query()->create([
            'user_id' => $user->id,
            'balance' => $balance,
            'frozen_balance' => 0,
            'currency' => 'CNY',
            'status' => 'active',
        ]);

        return $user;
    }

    private function createPackage(string $code): ApiPackage
    {
        $product = ApiProduct::query()->create([
            'code' => strtolower($code).'.query',
            'name' => $code,
            'version' => 'v1',
            'endpoint' => '/api/v1/'.strtolower($code).'/query',
            'default_retail_price' => '0.030000',
            'billing_mode' => 'package_only',
            'status' => 'active',
        ]);

        return ApiPackage::query()->create([
            'code' => $code,
            'product_id' => $product->id,
            'name' => $code,
            'sale_price' => '2.000000',
            'total_units' => 100,
            'validity_days' => 30,
            'status' => 'active',
        ]);
    }
}
