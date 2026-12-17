<?php

namespace Tests\Feature;

use App\Models\ApiProduct;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

class DatabaseSeederCatalogTest extends PlatformTestCase
{
    public function test_seed_hides_unreferenced_legacy_catalog_product_without_deleting_it(): void
    {
        $legacy = ApiProduct::query()->create([
            'code' => 'esy',
            'name' => '历史二要素接口',
            'version' => 'v1',
            'endpoint' => '/api/v1/eys',
            'http_method' => 'GET',
            'default_retail_price' => '0.010000',
            'billing_mode' => 'balance_only',
            'status' => 'active',
        ]);

        $this->seed(DatabaseSeeder::class);

        $legacy->refresh();
        $this->assertSame('inactive', $legacy->status);
        $this->assertSame('历史兼容商品，已停止销售', $legacy->short_description);
        $this->assertDatabaseHas('api_products', ['id' => $legacy->id, 'code' => 'esy']);
    }

    public function test_seeded_catalog_products_are_ready_for_market_and_route_preview(): void
    {
        $this->seed(DatabaseSeeder::class);

        foreach (['logistics.query', 'identity.verify', 'ai.extract'] as $code) {
            $product = ApiProduct::query()->where('code', $code)->firstOrFail();

            $this->assertNotEmpty($product->short_description, $code.' missing short description');
            $this->assertNotEmpty($product->usage_guide, $code.' missing usage guide');
            $this->assertNotEmpty(data_get($product->request_schema, 'properties'), $code.' missing request fields');
            $this->assertNotEmpty(data_get($product->response_schema, 'properties'), $code.' missing response fields');
            $this->assertNotEmpty($product->request_example, $code.' missing request example');
            $this->assertNotEmpty($product->response_example, $code.' missing response example');

            $route = $product->providerRoutes()->firstOrFail();
            $this->assertNotEmpty(data_get($route->config, 'upstream_path'), $code.' missing upstream path');
            $this->assertNotEmpty(data_get($route->config, 'request_mappings'), $code.' missing request mappings');
            $this->assertNotEmpty(data_get($route->config, 'response_mappings'), $code.' missing response mappings');
            $this->assertNotEmpty(data_get($route->config, 'success_rule'), $code.' missing success rule');
        }

        $logistics = ApiProduct::query()->where('code', 'logistics.query')->firstOrFail();
        $identity = ApiProduct::query()->where('code', 'identity.verify')->firstOrFail();
        $this->assertGreaterThanOrEqual(3, $logistics->packages()->where('status', 'active')->count());
        $this->assertGreaterThanOrEqual(2, $identity->packages()->where('status', 'active')->count());
        $this->assertTrue($logistics->packages()->where('is_recommended', true)->exists());
        $this->assertTrue($identity->packages()->where('is_recommended', true)->exists());
    }

    public function test_seed_creates_a_dedicated_super_admin_account(): void
    {
        $this->seed(DatabaseSeeder::class);

        $superAdmin = User::query()->where('username', 'superadmin')->with('roles')->firstOrFail();

        $this->assertSame('superadmin@apizes.local', $superAdmin->email);
        $this->assertSame('active', $superAdmin->status);
        $this->assertTrue($superAdmin->roles->contains('code', 'super_admin'));
        $this->assertTrue($superAdmin->hasPermission('access.system_role.assign'));
    }

    public function test_seeded_mock_routes_return_the_documented_normalized_shape(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->withHeaders([
            'Authorization' => 'Bearer ak_demo_apizes_local_2026_very_secure_example_key',
            'Idempotency-Key' => 'seeded-logistics-call',
        ])->postJson('/api/v1/logistics/query', [
            'tracking_number' => 'SF1234567890',
            'carrier_code' => 'SF',
        ])->assertOk()
            ->assertJsonPath('data.tracking_number', 'SF1234567890')
            ->assertJsonPath('data.carrier_code', 'SF')
            ->assertJsonPath('data.status', 'in_transit')
            ->assertJsonMissingPath('data.tracking_no');
    }
}
