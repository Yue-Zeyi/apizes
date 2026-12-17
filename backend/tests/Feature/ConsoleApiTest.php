<?php

namespace Tests\Feature;

use App\Models\ApiPackage;
use App\Models\ApiCallLog;
use App\Models\ApiProduct;
use App\Models\Role;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use App\Models\ApiCallPayload;

class ConsoleApiTest extends PlatformTestCase
{
    public function test_user_console_exposes_dashboard_recharge_keys_and_catalog(): void
    {
        $user = $this->createUser('console_user', 'user');
        $product = ApiProduct::query()->create([
            'code' => 'demo.query', 'name' => '演示查询', 'version' => 'v1', 'endpoint' => '/api/v1/demo/query',
            'default_retail_price' => '0.050000', 'billing_mode' => 'package_first', 'status' => 'active',
        ]);
        ApiPackage::query()->create([
            'code' => 'DEMO50', 'product_id' => $product->id, 'name' => '演示 50 次', 'sale_price' => '1.000000',
            'total_units' => 50, 'validity_days' => 30, 'status' => 'active',
        ]);

        $this->actingAs($user, 'sanctum')->getJson('/api/console/v1/dashboard')
            ->assertOk()->assertJsonStructure(['data' => ['balance', 'available_quota', 'calls_today', 'spend_today', 'success_rate']]);
        $this->actingAs($user, 'sanctum')->getJson('/api/console/v1/products')
            ->assertOk()->assertJsonPath('data.0.code', 'demo.query');
        $this->actingAs($user, 'sanctum')->getJson('/api/console/v1/packages')
            ->assertOk()->assertJsonPath('data.0.code', 'DEMO50');

        $this->actingAs($user, 'sanctum')->postJson('/api/console/v1/recharges', ['amount' => '20.000000'])
            ->assertCreated()->assertJsonPath('data.wallet.balance', '20.000000');
        $created = $this->actingAs($user, 'sanctum')->postJson('/api/console/v1/api-keys', ['name' => '开发 Key']);
        $created->assertCreated()->assertJsonStructure(['data' => ['plaintext', 'key']]);
        $this->actingAs($user, 'sanctum')->getJson('/api/console/v1/api-keys')
            ->assertOk()->assertJsonMissing(['plaintext' => $created->json('data.plaintext')]);
    }

    public function test_user_dashboard_reads_user_daily_aggregate(): void
    {
        $user = $this->createUser('dashboard_aggregate_user', 'user');
        DB::table('api_keys')->insert([
            [
                'user_id' => $user->id,
                'name' => '有效密钥',
                'key_prefix' => 'apz_live',
                'key_hash' => hash('sha256', 'dashboard-active-key'),
                'scope' => null,
                'expires_at' => now()->addDay(),
                'last_used_at' => null,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'user_id' => $user->id,
                'name' => '过期密钥',
                'key_prefix' => 'apz_old',
                'key_hash' => hash('sha256', 'dashboard-expired-key'),
                'scope' => null,
                'expires_at' => now()->subDay(),
                'last_used_at' => null,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        DB::table('api_user_daily_stats')->insert([
            'stat_date' => now()->subDay()->toDateString(), 'user_id' => $user->id, 'customer_type' => 'retail',
            'total_calls' => 30, 'success_calls' => 27, 'spend_amount' => '1.250000', 'updated_at' => now(),
        ]);
        DB::table('api_user_daily_stats')->insert([
            'stat_date' => now()->toDateString(), 'user_id' => $user->id, 'customer_type' => 'retail',
            'total_calls' => 120, 'success_calls' => 117, 'spend_amount' => '3.510000', 'updated_at' => now(),
        ]);

        $this->actingAs($user, 'sanctum')->getJson('/api/console/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.calls_today', 120)
            ->assertJsonPath('data.spend_today', '3.510000')
            ->assertJsonPath('data.success_rate', 97.5)
            ->assertJsonPath('data.active_api_keys', 1)
            ->assertJsonCount(7, 'data.usage_trend')
            ->assertJsonPath('data.usage_trend.5.total_calls', 30)
            ->assertJsonPath('data.usage_trend.5.success_calls', 27)
            ->assertJsonPath('data.usage_trend.5.spend_amount', '1.250000')
            ->assertJsonPath('data.usage_trend.6.total_calls', 120)
            ->assertJsonPath('data.usage_trend.6.success_calls', 117)
            ->assertJsonPath('data.usage_trend.6.spend_amount', '3.510000');
    }

    public function test_recharge_is_atomic_and_idempotent_per_user(): void
    {
        $user = $this->createUser('recharge_idempotent_user', 'user');
        $headers = ['Idempotency-Key' => 'recharge_once_1'];
        $first = $this->actingAs($user, 'sanctum')->withHeaders($headers)
            ->postJson('/api/console/v1/recharges', ['amount' => '12.500000']);
        $first->assertCreated()->assertJsonPath('data.wallet.balance', '12.500000');
        $second = $this->actingAs($user, 'sanctum')->withHeaders($headers)
            ->postJson('/api/console/v1/recharges', ['amount' => '12.500000']);
        $second->assertOk()->assertJsonPath('data.wallet.balance', '12.500000');
        $this->actingAs($user, 'sanctum')->withHeaders($headers)
            ->postJson('/api/console/v1/recharges', ['amount' => '13.500000'])
            ->assertStatus(409)->assertJsonPath('code', 'REQUEST_DUPLICATED');
        $this->assertSame(1, \App\Models\RechargeOrder::query()->where('user_id', $user->id)->count());
        $this->assertSame(1, \App\Models\WalletLedger::query()->where('user_id', $user->id)->where('entry_type', 'recharge')->count());
    }

    public function test_recharge_rejects_overlong_idempotency_key_before_writing(): void
    {
        $user = $this->createUser('recharge_key_guard', 'user');

        $this->actingAs($user, 'sanctum')
            ->withHeaders(['Idempotency-Key' => str_repeat('x', 97)])
            ->postJson('/api/console/v1/recharges', ['amount' => '1.000000'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'REQUEST_INVALID');

        $this->assertDatabaseCount('recharge_orders', 0);
    }

    public function test_admin_can_manage_products_and_normal_user_remains_forbidden(): void
    {
        $admin = $this->createUser('platform_admin', 'admin');
        $user = $this->createUser('platform_user', 'user');
        $payload = [
            'code' => 'ai.summary', 'name' => 'AI 摘要', 'version' => 'v1', 'endpoint' => '/api/v1/ai/summary',
            'default_retail_price' => '0.200000', 'billing_mode' => 'balance_only', 'status' => 'active',
        ];

        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/v1/products', $payload)
            ->assertCreated()->assertJsonPath('data.code', 'ai.summary');
        $this->actingAs($user, 'sanctum')->postJson('/api/admin/v1/products', $payload)
            ->assertForbidden()->assertJsonPath('code', 'AUTH_FORBIDDEN');
    }

    public function test_user_calls_support_bounded_filters_and_raw_platform_detail_without_internal_fields(): void
    {
        [$user] = $this->createUserWithWallet('call_trace_user', '1.000000');
        $product = $this->createProduct('trace.product', 'balance_only', '0.030000', '/api/v1/trace/product');
        $call = ApiCallLog::query()->create([
            'request_id' => 'req_trace_001', 'user_id' => $user->id, 'product_id' => $product->id,
            'customer_type' => 'retail', 'billing_source' => 'balance', 'result_code' => 'OK', 'status' => 'success',
            'selling_amount' => '0.030000', 'provider_cost' => '0.010000', 'payment_fee' => 0,
            'platform_profit' => '0.020000', 'refund_amount' => 0, 'details_status' => 'hot',
            'created_at' => now()->subHour(), 'updated_at' => now()->subHour(),
        ]);
        ApiCallPayload::query()->create([
            'call_id' => $call->id, 'request_snapshot' => ['mobile' => '13800138000', 'nested' => ['id_no' => '110101200109239570']],
            'response_snapshot' => ['ok' => true], 'payload_size_bytes' => 30,
        ]);

        $this->actingAs($user, 'sanctum')->getJson('/api/console/v1/calls?request_id=req_trace_001&product_id='.$product->id.'&status=success&from='.now()->subDay()->toIso8601String())
            ->assertOk()->assertJsonPath('data.data.0.request_id', 'req_trace_001');
        $this->actingAs($user, 'sanctum')->getJson('/api/console/v1/calls/'.$call->id)
            ->assertOk()
            ->assertJsonPath('data.payload.request_snapshot.mobile', '13800138000')
            ->assertJsonPath('data.payload.request_snapshot.nested.id_no', '110101200109239570')
            ->assertJsonPath('data.payload.response_snapshot.ok', true)
            ->assertJsonMissingPath('data.call.provider_id')
            ->assertJsonMissingPath('data.call.provider_cost')
            ->assertJsonMissingPath('data.payload.upstream_request_snapshot')
            ->assertJsonMissingPath('data.payload.upstream_response_body');
    }

    public function test_call_time_filter_uses_exact_datetime_upper_bound(): void
    {
        $user = $this->createUser('call_time_filter_user', 'user');
        $product = $this->createProduct('call.time.filter', 'balance_only', '0.010000', '/api/v1/call/time/filter');
        $inside = ApiCallLog::query()->create([
            'request_id' => 'req_call_time_inside', 'user_id' => $user->id, 'product_id' => $product->id,
            'customer_type' => 'retail', 'billing_source' => 'balance', 'http_status' => 200,
            'result_code' => 'OK', 'status' => 'success', 'selling_amount' => '0.010000',
            'provider_cost' => '0.001000', 'payment_fee' => 0, 'platform_profit' => '0.009000',
            'refund_amount' => 0, 'details_status' => 'none',
            'created_at' => now()->subMinutes(10), 'updated_at' => now()->subMinutes(10),
        ]);
        ApiCallLog::query()->create([
            'request_id' => 'req_call_time_outside', 'user_id' => $user->id, 'product_id' => $product->id,
            'customer_type' => 'retail', 'billing_source' => 'balance', 'http_status' => 200,
            'result_code' => 'OK', 'status' => 'success', 'selling_amount' => '0.010000',
            'provider_cost' => '0.001000', 'payment_fee' => 0, 'platform_profit' => '0.009000',
            'refund_amount' => 0, 'details_status' => 'none',
            'created_at' => now()->addMinutes(10), 'updated_at' => now()->addMinutes(10),
        ]);

        $this->actingAs($user, 'sanctum')->getJson(
            '/api/console/v1/calls?from='.now()->subHour()->toIso8601String().'&to='.now()->toIso8601String()
        )->assertOk()->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.id', $inside->id);
    }

    public function test_legacy_package_catalog_hides_packages_of_inactive_products(): void
    {
        $user = $this->createUser('legacy_catalog_user', 'user');
        $activeProduct = $this->createProduct('legacy.active', 'balance_only', '0.010000', '/api/v1/legacy/active');
        $inactiveProduct = $this->createProduct('legacy.inactive', 'balance_only', '0.010000', '/api/v1/legacy/inactive');
        $inactiveProduct->forceFill(['status' => 'inactive'])->save();
        ApiPackage::query()->create([
            'code' => 'LEGACY_ACTIVE_PACKAGE', 'product_id' => $activeProduct->id, 'name' => '可售套餐',
            'sale_price' => '1.000000', 'total_units' => 100, 'validity_days' => 30, 'status' => 'active',
        ]);
        ApiPackage::query()->create([
            'code' => 'LEGACY_INACTIVE_PACKAGE', 'product_id' => $inactiveProduct->id, 'name' => '下架商品套餐',
            'sale_price' => '1.000000', 'total_units' => 100, 'validity_days' => 30, 'status' => 'active',
        ]);

        $this->actingAs($user, 'sanctum')->getJson('/api/console/v1/packages')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', 'LEGACY_ACTIVE_PACKAGE');
    }

    private function createUserWithWallet(string $username, string $balance): array
    {
        $user = User::query()->create([
            'username' => $username, 'email' => $username.'@example.com', 'password' => Hash::make('Secret123!'),
            'referral_code' => strtoupper(substr($username, 0, 16)), 'status' => 'active',
        ]);
        $user->roles()->attach(Role::query()->where('code', 'user')->value('id'));
        Wallet::query()->create(['user_id' => $user->id, 'balance' => $balance, 'frozen_balance' => 0, 'currency' => 'CNY', 'status' => 'active']);
        return [$user];
    }

    private function createProduct(string $code, string $mode, string $price, string $endpoint): ApiProduct
    {
        return ApiProduct::query()->create([
            'code' => $code, 'name' => $code, 'version' => 'v1', 'endpoint' => $endpoint,
            'default_retail_price' => $price, 'billing_mode' => $mode, 'status' => 'active',
        ]);
    }

    private function createUser(string $username, string $role): User
    {
        $user = User::query()->create([
            'username' => $username, 'email' => $username.'@example.com', 'password' => Hash::make('Secret123!'),
            'referral_code' => strtoupper(substr($username, 0, 16)), 'status' => 'active',
        ]);
        $user->roles()->attach(Role::query()->where('code', $role)->value('id'), ['created_at' => now()]);
        Wallet::query()->create(['user_id' => $user->id, 'balance' => 0, 'frozen_balance' => 0, 'currency' => 'CNY', 'status' => 'active']);
        return $user;
    }
}
