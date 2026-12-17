<?php

namespace Tests\Feature;

use App\Models\ApiPackage;
use App\Models\ApiProduct;
use App\Models\Provider;
use App\Models\Role;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Billing\ApiKeyService;
use App\Services\Billing\PackageOrderService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AdminCallRefundTest extends PlatformTestCase
{
    public function test_finance_can_refund_wallet_call_and_reverse_frozen_commission_idempotently(): void
    {
        $referrer = $this->createUser('refund_referrer', 'distributor');
        $consumer = $this->createUser('refund_consumer', 'user', '1.000000');
        $finance = $this->createUser('refund_call_finance', 'finance');
        DB::table('user_referrals')->insert([
            'referrer_user_id' => $referrer->id, 'referred_user_id' => $consumer->id,
            'level' => 1, 'status' => 'active', 'bound_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $product = $this->createProduct('refund.wallet', 'balance_only', '/api/v1/refund/wallet');
        $this->attachMockProvider($product);
        $key = app(ApiKeyService::class)->create($consumer, '退款测试 Key');
        $this->withHeaders([
            'Authorization' => 'Bearer '.$key['plaintext'], 'Idempotency-Key' => 'refund_wallet_call_1',
        ])->postJson('/api/v1/refund/wallet', [])->assertOk();
        $callId = DB::table('api_call_logs')->where('idempotency_key', 'refund_wallet_call_1')->value('id');
        $commissionId = DB::table('commission_ledger')->where('source_call_id', $callId)->value('id');

        $payload = ['reason' => '上游确认未产生有效结果'];
        $this->actingAs($finance, 'sanctum')->postJson("/api/admin/v1/calls/{$callId}/refund", $payload)
            ->assertOk()->assertJsonPath('data.status', 'refunded');
        $this->actingAs($finance, 'sanctum')->postJson("/api/admin/v1/calls/{$callId}/refund", $payload)
            ->assertOk()->assertJsonPath('data.status', 'refunded');

        $this->assertSame('1.000000', $consumer->wallet->fresh()->balance);
        $this->assertDatabaseHas('api_call_logs', ['id' => $callId, 'refund_amount' => '0.030000', 'status' => 'refunded']);
        $this->assertDatabaseHas('commission_ledger', ['id' => $commissionId, 'status' => 'cancelled']);
        $this->assertDatabaseHas('commission_ledger', [
            'reversal_of_id' => $commissionId, 'amount' => '-0.004000', 'status' => 'cancelled',
        ]);
        $this->assertSame(1, DB::table('wallet_ledger')->where('idempotency_key', 'call_refund:'.$callId)->count());
    }

    public function test_refunding_package_call_restores_consumed_quota(): void
    {
        $consumer = $this->createUser('refund_package_consumer', 'user', '1.000000');
        $finance = $this->createUser('refund_package_finance', 'finance');
        $product = $this->createProduct('refund.package', 'package_only', '/api/v1/refund/package');
        $this->attachMockProvider($product);
        $package = ApiPackage::query()->create([
            'code' => 'CALLREFUND10', 'product_id' => $product->id, 'name' => '调用退款 10 次',
            'sale_price' => '0.500000', 'total_units' => 10, 'validity_days' => 30, 'status' => 'active',
        ]);
        $order = app(PackageOrderService::class)->purchaseWithWallet($consumer, $package, 1, 'refund_package_buy');
        $key = app(ApiKeyService::class)->create($consumer, '套餐退款 Key');
        $this->withHeaders([
            'Authorization' => 'Bearer '.$key['plaintext'], 'Idempotency-Key' => 'refund_package_call_1',
        ])->postJson('/api/v1/refund/package', [])->assertOk();
        $callId = DB::table('api_call_logs')->where('idempotency_key', 'refund_package_call_1')->value('id');

        $this->actingAs($finance, 'sanctum')->postJson("/api/admin/v1/calls/{$callId}/refund", [
            'reason' => '结果无效，返还套餐次数',
        ])->assertOk()->assertJsonPath('data.status', 'refunded');

        $this->assertDatabaseHas('user_packages', [
            'order_id' => $order->id, 'available_units' => 10, 'consumed_units' => 0,
        ]);
        $this->assertDatabaseHas('package_quota_ledger', [
            'call_id' => $callId, 'entry_type' => 'refund', 'units' => 1,
        ]);
    }

    public function test_refunding_a_historical_call_rebuilds_its_original_daily_stats(): void
    {
        $consumer = $this->createUser('hist_consumer', 'user', '1.000000');
        $finance = $this->createUser('hist_finance', 'finance');
        $product = $this->createProduct('refund.historical', 'balance_only', '/api/v1/refund/historical');
        $this->attachMockProvider($product);
        $key = app(ApiKeyService::class)->create($consumer, '跨日退款 Key');
        $this->withHeaders([
            'Authorization' => 'Bearer '.$key['plaintext'], 'Idempotency-Key' => 'historical_refund_call',
        ])->postJson('/api/v1/refund/historical', [])->assertOk();

        $callId = DB::table('api_call_logs')->where('idempotency_key', 'historical_refund_call')->value('id');
        $historicalTime = now()->subDay()->setTime(12, 0);
        DB::table('api_call_logs')->where('id', $callId)->update([
            'created_at' => $historicalTime,
            'updated_at' => $historicalTime,
        ]);
        $date = $historicalTime->toDateString();
        $this->artisan('apizes:aggregate-daily', ['date' => $date])->assertSuccessful();
        $this->assertDatabaseHas('api_call_daily_stats', [
            'stat_date' => $date,
            'product_id' => $product->id,
            'success_calls' => 1,
            'refunded_calls' => 0,
            'selling_amount' => '0.030000',
        ]);

        $this->actingAs($finance, 'sanctum')->postJson("/api/admin/v1/calls/{$callId}/refund", [
            'reason' => '跨日确认无有效结果',
        ])->assertOk();

        $this->assertDatabaseHas('api_call_daily_stats', [
            'stat_date' => $date,
            'product_id' => $product->id,
            'success_calls' => 0,
            'refunded_calls' => 1,
            'selling_amount' => '0.000000',
        ]);
        $this->assertDatabaseHas('api_provider_daily_stats', [
            'stat_date' => $date,
            'product_id' => $product->id,
            'success_calls' => 1,
            'failed_calls' => 0,
        ]);
    }

    private function createUser(string $username, string $role, string $balance = '0.000000'): User
    {
        $user = User::query()->create([
            'username' => $username, 'email' => $username.'@example.com', 'password' => Hash::make('Secret123!'),
            'referral_code' => strtoupper(substr($username, 0, 16)), 'status' => 'active',
        ]);
        $user->roles()->attach(Role::query()->where('code', $role)->value('id'), ['created_at' => now()]);
        Wallet::query()->create([
            'user_id' => $user->id, 'balance' => $balance, 'frozen_balance' => 0, 'currency' => 'CNY', 'status' => 'active',
        ]);

        return $user;
    }

    private function createProduct(string $code, string $mode, string $endpoint): ApiProduct
    {
        return ApiProduct::query()->create([
            'code' => $code, 'name' => $code, 'version' => 'v1', 'endpoint' => $endpoint,
            'default_retail_price' => '0.030000', 'billing_mode' => $mode, 'status' => 'active',
        ]);
    }

    private function attachMockProvider(ApiProduct $product): void
    {
        $provider = Provider::query()->firstOrCreate(
            ['code' => 'mock'], ['name' => 'Mock 上游', 'status' => 'active', 'health_status' => 'healthy']
        );
        DB::table('api_product_providers')->insert([
            'product_id' => $product->id, 'provider_id' => $provider->id, 'priority' => 1,
            'cost_price' => '0.010000', 'timeout_ms' => 1000, 'retry_limit' => 0,
            'config' => json_encode(['adapter' => 'mock']), 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
