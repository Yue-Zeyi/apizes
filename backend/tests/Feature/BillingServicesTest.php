<?php

namespace Tests\Feature;

use App\Http\Controllers\ConsoleController;
use App\Models\ApiCallLog;
use App\Models\ApiKey;
use App\Models\ApiProduct;
use App\Models\ApiPackage;
use App\Models\PackageOrder;
use App\Models\PackageQuotaLedger;
use App\Models\User;
use App\Models\UserPackage;
use App\Services\Billing\ApiKeyService;
use App\Services\Billing\PackageQuotaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class BillingServicesTest extends PlatformTestCase
{
    public function test_api_key_plaintext_is_returned_once_and_only_hash_is_stored(): void
    {
        $user = $this->createUser('key_user');

        $result = app(ApiKeyService::class)->create($user, '生产 Key', null, ['logistics.query']);

        $this->assertStringStartsWith('ak_', $result['plaintext']);
        $this->assertSame(hash('sha256', $result['plaintext']), $result['key']->key_hash);
        $this->assertStringNotContainsString($result['plaintext'], json_encode($result['key']->toArray()));
    }

    public function test_api_key_scope_accepts_only_active_product_codes_and_returns_product_options(): void
    {
        $user = $this->createUser('scope_user');
        $activeProduct = $this->createProduct('scope.active', 'active');
        $inactiveProduct = $this->createProduct('scope.inactive', 'inactive');

        $this->actingAs($user, 'sanctum')->getJson('/api/console/v1/api-keys')
            ->assertOk()
            ->assertJsonFragment(['key' => $activeProduct->code, 'code' => $activeProduct->code])
            ->assertJsonMissing(['code' => $inactiveProduct->code]);

        $created = $this->actingAs($user, 'sanctum')->postJson('/api/console/v1/api-keys', [
            'name' => 'Scoped Key',
            'scope' => [$activeProduct->code],
        ]);
        $created->assertCreated()->assertJsonPath('data.key.scope.0', $activeProduct->code);

        foreach ([$inactiveProduct->code, 'scope.missing'] as $invalidCode) {
            $this->actingAs($user, 'sanctum')->postJson('/api/console/v1/api-keys', [
                'name' => 'Invalid Scope',
                'scope' => [$invalidCode],
            ])->assertUnprocessable()->assertJsonValidationErrors(['scope.0']);

            $this->actingAs($user, 'sanctum')->putJson('/api/console/v1/api-keys/'.$created->json('data.key.id'), [
                'scope' => [$invalidCode],
            ])->assertUnprocessable()->assertJsonValidationErrors(['scope.0']);
        }
    }

    public function test_api_key_status_can_be_disabled_and_reenabled_but_revocation_is_irreversible(): void
    {
        $user = $this->createUser('status_user');
        $apiKey = app(ApiKeyService::class)->create($user, 'Lifecycle Key')['key'];

        $this->actingAs($user, 'sanctum')->putJson("/api/console/v1/api-keys/{$apiKey->id}", [
            'status' => 'disabled',
        ])->assertOk()->assertJsonPath('data.status', 'disabled');

        $this->actingAs($user, 'sanctum')->putJson("/api/console/v1/api-keys/{$apiKey->id}", [
            'status' => 'active',
        ])->assertOk()->assertJsonPath('data.status', 'active');

        $this->actingAs($user, 'sanctum')->deleteJson("/api/console/v1/api-keys/{$apiKey->id}")
            ->assertOk()->assertJsonPath('data.status', 'revoked');

        $this->actingAs($user, 'sanctum')->putJson("/api/console/v1/api-keys/{$apiKey->id}", [
            'status' => 'active',
        ])->assertUnprocessable()->assertJsonPath('code', 'API_KEY_REVOKED');

        $this->assertSame('revoked', $apiKey->fresh()->status);
    }

    public function test_api_key_update_cannot_overwrite_a_stale_concurrent_revocation(): void
    {
        $user = $this->createUser('stale_status_user');
        $apiKey = app(ApiKeyService::class)->create($user, 'Stale Key')['key'];
        $apiKey->forceFill(['status' => 'disabled'])->save();
        $staleApiKey = $apiKey->fresh();
        ApiKey::query()->whereKey($apiKey->id)->update(['status' => 'revoked']);
        $request = Request::create(
            "/api/console/v1/api-keys/{$apiKey->id}",
            'PUT',
            ['status' => 'active'],
            server: ['HTTP_ACCEPT' => 'application/json']
        );
        $request->setUserResolver(fn () => $user);

        $response = app(ConsoleController::class)->updateApiKey($request, $staleApiKey);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame('API_KEY_REVOKED', $response->getData(true)['code']);
        $this->assertSame('revoked', $apiKey->fresh()->status);
    }

    public function test_api_key_update_and_revoke_are_scoped_to_the_owner(): void
    {
        $owner = $this->createUser('key_owner');
        $stranger = $this->createUser('key_stranger');
        $apiKey = app(ApiKeyService::class)->create($owner, 'Private Key')['key'];

        $this->actingAs($stranger, 'sanctum')->putJson("/api/console/v1/api-keys/{$apiKey->id}", [
            'name' => 'Stolen Key',
        ])->assertNotFound();
        $this->actingAs($stranger, 'sanctum')->deleteJson("/api/console/v1/api-keys/{$apiKey->id}")
            ->assertNotFound();

        $this->assertSame('active', $apiKey->fresh()->status);
        $this->assertSame('Private Key', $apiKey->fresh()->name);
    }

    public function test_revoked_api_key_can_no_longer_authenticate_at_the_gateway(): void
    {
        $user = $this->createUser('revoked_gateway_user');
        $created = app(ApiKeyService::class)->create($user, 'Gateway Key');

        $this->actingAs($user, 'sanctum')->deleteJson("/api/console/v1/api-keys/{$created['key']->id}")
            ->assertOk();

        $this->withToken($created['plaintext'])
            ->postJson('/api/v1/revoked/check', [])
            ->assertUnauthorized()
            ->assertJsonPath('code', 'AUTH_INVALID_KEY');
    }

    public function test_api_key_update_serializes_expiry_and_never_exposes_hash(): void
    {
        $user = $this->createUser('expiry_user');
        $product = $this->createProduct('expiry.product', 'active');
        $apiKey = app(ApiKeyService::class)->create($user, 'Old Name')['key'];
        $expiresAt = now()->addDay()->startOfSecond();

        $response = $this->actingAs($user, 'sanctum')->putJson("/api/console/v1/api-keys/{$apiKey->id}", [
            'name' => 'Updated Name',
            'expires_at' => $expiresAt->toIso8601String(),
            'scope' => [$product->code],
            'status' => 'disabled',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.name', 'Updated Name')
            ->assertJsonPath('data.expires_at', $expiresAt->toISOString())
            ->assertJsonPath('data.scope.0', $product->code)
            ->assertJsonMissingPath('data.key_hash');

        $this->actingAs($user, 'sanctum')->getJson('/api/console/v1/api-keys')
            ->assertOk()
            ->assertJsonPath('data.keys.0.expires_at', $expiresAt->toISOString())
            ->assertJsonMissingPath('data.keys.0.key_hash');
    }

    public function test_api_key_list_includes_calls_count(): void
    {
        $user = $this->createUser('call_count_user');
        $product = $this->createProduct('calls.product', 'active');
        $apiKey = app(ApiKeyService::class)->create($user, 'Counted Key')['key'];

        foreach (['req_key_count_1', 'req_key_count_2'] as $requestId) {
            ApiCallLog::query()->create([
                'request_id' => $requestId,
                'user_id' => $user->id,
                'api_key_id' => $apiKey->id,
                'product_id' => $product->id,
                'result_code' => 'OK',
                'status' => 'success',
            ]);
        }

        $this->actingAs($user, 'sanctum')->getJson('/api/console/v1/api-keys')
            ->assertOk()
            ->assertJsonPath('data.keys.0.calls_count', 2);
    }

    public function test_package_reserves_earliest_expiry_and_preserves_counter_invariant(): void
    {
        $user = $this->createUser('quota_user');
        $product = ApiProduct::query()->create([
            'code' => 'logistics.query', 'name' => '物流查询', 'version' => 'v1',
            'endpoint' => '/api/v1/logistics/query', 'default_retail_price' => '0.030000',
            'billing_mode' => 'package_only', 'status' => 'active',
        ]);
        $late = $this->createUserPackage($user, $product, now()->addDays(20), 'UP_LATE');
        $early = $this->createUserPackage($user, $product, now()->addDays(5), 'UP_EARLY');

        $reserved = app(PackageQuotaService::class)->reserve($user->id, $product->id, 'req_reserve_1');

        $this->assertSame($early->id, $reserved->id);
        $reserved->refresh();
        $late->refresh();
        $this->assertSame(9, $reserved->available_units);
        $this->assertSame(1, $reserved->reserved_units);
        $this->assertSame(10, $late->available_units);
        $this->assertSame($reserved->total_units, $reserved->available_units + $reserved->reserved_units + $reserved->consumed_units + $reserved->expired_units + $reserved->refunded_units);

        app(PackageQuotaService::class)->consume($reserved->id, 'req_reserve_1');
        $reserved->refresh();
        $this->assertSame(0, $reserved->reserved_units);
        $this->assertSame(1, $reserved->consumed_units);
    }

    public function test_package_expiry_allocates_the_remaining_paid_amount_without_rounding_tail_loss(): void
    {
        $user = $this->createUser('expiry_tail_user');
        $product = ApiProduct::query()->create([
            'code' => 'expiry.tail', 'name' => '过期尾差', 'version' => 'v1',
            'endpoint' => '/api/v1/expiry/tail', 'default_retail_price' => '0.500000',
            'billing_mode' => 'package_only', 'status' => 'active',
        ]);
        $package = ApiPackage::query()->create([
            'code' => 'EXPIRYTAIL3', 'product_id' => $product->id, 'name' => '三次尾差套餐',
            'sale_price' => '1.000000', 'total_units' => 3, 'validity_days' => 1, 'status' => 'active',
        ]);
        $order = PackageOrder::query()->create([
            'order_no' => 'PO_EXPIRY_TAIL', 'user_id' => $user->id, 'package_id' => $package->id,
            'product_id' => $product->id, 'package_code_snapshot' => $package->code,
            'package_name_snapshot' => $package->name, 'unit_price' => '1.000000',
            'quantity' => 1, 'total_units' => 3, 'validity_days' => 1,
            'total_amount' => '1.000000', 'payment_fee' => '0.000000',
            'payment_method' => 'wallet', 'status' => 'paid', 'paid_at' => now(),
        ]);
        $entitlement = UserPackage::query()->create([
            'entitlement_no' => 'UP_EXPIRY_TAIL', 'order_id' => $order->id, 'user_id' => $user->id,
            'package_id' => $package->id, 'product_id' => $product->id, 'package_name_snapshot' => $package->name,
            'paid_amount' => '1.000000', 'payment_fee' => '0.000000', 'total_units' => 3,
            'available_units' => 3, 'reserved_units' => 0, 'consumed_units' => 0, 'expired_units' => 0,
            'refunded_units' => 0, 'unit_revenue' => '0.333333', 'unit_payment_fee' => '0.000000',
            'effective_at' => now()->subDay(), 'expires_at' => now()->subMinute(), 'status' => 'active',
        ]);
        PackageQuotaLedger::query()->create([
            'user_package_id' => $entitlement->id, 'user_id' => $user->id, 'product_id' => $product->id,
            'order_id' => $order->id, 'entry_type' => 'grant', 'units' => 3,
            'available_before' => 0, 'available_after' => 3, 'reserved_before' => 0, 'reserved_after' => 0,
            'consumed_before' => 0, 'consumed_after' => 0, 'expired_before' => 0, 'expired_after' => 0,
            'refunded_before' => 0, 'refunded_after' => 0, 'allocated_revenue' => 0, 'allocated_payment_fee' => 0,
            'idempotency_key' => 'grant:expiry-tail', 'created_at' => now(),
        ]);

        $this->artisan('apizes:expire-packages')->assertSuccessful();

        $this->assertDatabaseHas('package_quota_ledger', [
            'user_package_id' => $entitlement->id,
            'entry_type' => 'expire',
            'units' => 3,
            'allocated_revenue' => '1.000000',
        ]);
    }

    public function test_release_after_expiry_keeps_remaining_available_quota_visible_to_expiry_task(): void
    {
        $user = $this->createUser('expiry_release_user');
        $product = ApiProduct::query()->create([
            'code' => 'expiry.release', 'name' => '到期释放', 'version' => 'v1',
            'endpoint' => '/api/v1/expiry/release', 'default_retail_price' => '0.100000',
            'billing_mode' => 'package_only', 'status' => 'active',
        ]);
        $entitlement = $this->createUserPackage($user, $product, now()->addDay(), 'UP_EXPIRY_RELEASE');
        app(PackageQuotaService::class)->reserve($user->id, $product->id, 'expiry_release_reserve');
        $entitlement->forceFill([
            'effective_at' => now()->subDays(2),
            'expires_at' => now()->subMinute(),
        ])->save();

        app(PackageQuotaService::class)->release($entitlement->id, 'expiry_release_reserve');
        $entitlement->refresh();
        $this->assertSame('active', $entitlement->status);
        $this->assertSame(9, $entitlement->available_units);
        $this->assertSame(1, $entitlement->expired_units);

        $this->artisan('apizes:expire-packages')->assertSuccessful();
        $this->assertDatabaseHas('user_packages', [
            'id' => $entitlement->id, 'status' => 'expired', 'available_units' => 0, 'expired_units' => 10,
        ]);
        $this->artisan('apizes:aggregate-daily', ['date' => now()->toDateString()])->assertSuccessful();
        $this->assertDatabaseHas('api_package_daily_stats', [
            'package_id' => $entitlement->package_id,
            'expired_units' => 10,
            'breakage_revenue' => '0.200000',
        ]);
    }

    private function createUser(string $username): User
    {
        return User::query()->create([
            'username' => $username,
            'email' => $username.'@example.com',
            'password' => Hash::make('Secret123!'),
            'referral_code' => strtoupper(substr($username, 0, 8)),
            'status' => 'active',
        ]);
    }

    private function createProduct(string $code, string $status): ApiProduct
    {
        return ApiProduct::query()->create([
            'code' => $code,
            'name' => '测试商品 '.$code,
            'version' => 'v1',
            'endpoint' => '/api/v1/'.str_replace('.', '/', $code),
            'default_retail_price' => '0.030000',
            'billing_mode' => 'balance_only',
            'status' => $status,
        ]);
    }

    private function createUserPackage(User $user, ApiProduct $product, $expiresAt, string $number): UserPackage
    {
        $package = ApiPackage::query()->firstOrCreate(
            ['code' => 'PKG_'.$product->id],
            ['product_id' => $product->id, 'name' => '测试套餐', 'sale_price' => '0.200000', 'total_units' => 10, 'validity_days' => 30, 'status' => 'active']
        );
        $order = PackageOrder::query()->create([
            'order_no' => 'PO_'.$number, 'user_id' => $user->id, 'package_id' => $package->id,
            'product_id' => $product->id, 'package_code_snapshot' => $package->code,
            'package_name_snapshot' => $package->name, 'unit_price' => '0.200000',
            'quantity' => 1, 'total_units' => 10, 'validity_days' => 30,
            'total_amount' => '0.200000', 'payment_fee' => '0.000000',
            'payment_method' => 'wallet', 'status' => 'paid', 'paid_at' => now(),
        ]);

        return UserPackage::query()->create([
            'entitlement_no' => $number,
            'order_id' => $order->id,
            'user_id' => $user->id,
            'package_id' => $package->id,
            'product_id' => $product->id,
            'package_name_snapshot' => '测试套餐',
            'paid_amount' => '0.200000', 'payment_fee' => '0.000000',
            'total_units' => 10, 'available_units' => 10, 'reserved_units' => 0,
            'consumed_units' => 0, 'expired_units' => 0, 'refunded_units' => 0,
            'unit_revenue' => '0.020000', 'unit_payment_fee' => '0.000000',
            'effective_at' => now()->subMinute(), 'expires_at' => $expiresAt, 'status' => 'active',
        ]);
    }
}
