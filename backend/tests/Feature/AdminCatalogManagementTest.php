<?php

namespace Tests\Feature;

use App\Models\ApiCategory;
use App\Models\ApiProduct;
use App\Models\Role;
use App\Models\User;
use App\Models\Wallet;
use App\Models\ApiProductPrice;
use Illuminate\Support\Facades\Hash;

class AdminCatalogManagementTest extends PlatformTestCase
{
    public function test_admin_can_create_and_update_a_visual_category(): void
    {
        $admin = $this->createAdmin('category_admin');

        $created = $this->actingAs($admin, 'sanctum')->postJson('/api/admin/v1/categories', [
            'code' => 'enterprise_data',
            'name' => '企业数据',
            'description' => '企业工商和经营风险数据',
            'icon' => 'icon-building',
            'color' => '#2F6BFF',
            'sort_order' => 20,
            'status' => 'active',
        ]);

        $created->assertCreated()
            ->assertJsonPath('data.code', 'enterprise_data')
            ->assertJsonPath('data.color', '#2F6BFF');
        $categoryId = $created->json('data.id');

        $this->actingAs($admin, 'sanctum')->putJson('/api/admin/v1/categories/'.$categoryId, [
            'code' => 'enterprise_data',
            'name' => '企业服务',
            'description' => '企业服务数据',
            'icon' => 'icon-building',
            'color' => '#16845B',
            'sort_order' => 10,
            'status' => 'active',
        ])->assertOk()->assertJsonPath('data.name', '企业服务');

        $this->assertDatabaseHas('audit_logs', ['action' => 'api.category.create', 'target_id' => $categoryId]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'api.category.update', 'target_id' => $categoryId]);
    }

    public function test_category_rejects_invalid_color_and_unknown_icon(): void
    {
        $admin = $this->createAdmin('category_validator');

        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/v1/categories', [
            'code' => 'invalid_visual', 'name' => '无效分类', 'icon' => '<svg>',
            'color' => 'blue', 'sort_order' => 1, 'status' => 'active',
        ])->assertUnprocessable()->assertJsonValidationErrors(['icon', 'color']);
    }

    public function test_admin_can_save_and_read_complete_product_configuration(): void
    {
        $admin = $this->createAdmin('product_config_admin');
        $category = ApiCategory::query()->create([
            'code' => 'identity_admin', 'name' => '身份核验', 'description' => '实名认证服务',
            'icon' => 'icon-safe', 'color' => '#C87814', 'sort_order' => 10, 'status' => 'active',
        ]);
        $payload = [
            'category_id' => $category->id,
            'code' => 'identity.three_factor',
            'name' => '手机号三要素核验',
            'version' => 'v1',
            'endpoint' => '/api/v1/identity/three-factor',
            'short_description' => '核验手机号、姓名和身份证号是否一致',
            'description' => '覆盖三大运营商，返回统一核验结果。',
            'tags' => ['企业专用', '实名认证'],
            'http_method' => 'POST',
            'request_content_type' => 'application/json',
            'usage_guide' => "创建 API Key 后调用统一平台路径。",
            'request_schema' => ['type' => 'object', 'required' => ['mobile'], 'properties' => [
                'mobile' => ['type' => 'string', 'title' => '手机号'],
            ]],
            'response_schema' => ['type' => 'object', 'properties' => [
                'matched' => ['type' => 'boolean', 'title' => '是否一致'],
            ]],
            'request_example' => ['mobile' => '13800138000'],
            'response_example' => ['code' => 'OK', 'data' => ['matched' => true]],
            'default_retail_price' => '0.080000',
            'billing_mode' => 'package_first',
            'is_featured' => true,
            'sort_order' => 5,
            'status' => 'active',
        ];

        $created = $this->actingAs($admin, 'sanctum')->postJson('/api/admin/v1/products', $payload);
        $created->assertCreated()->assertJsonPath('data.short_description', $payload['short_description']);
        $productId = $created->json('data.id');

        $this->actingAs($admin, 'sanctum')->getJson('/api/admin/v1/products/'.$productId)
            ->assertOk()
            ->assertJsonPath('data.product.request_schema.required.0', 'mobile')
            ->assertJsonPath('data.product.tags.1', '实名认证')
            ->assertJsonPath('data.product.is_featured', true)
            ->assertJsonStructure(['data' => ['product', 'packages', 'prices', 'routes']]);

        $this->actingAs($admin, 'sanctum')->getJson('/api/admin/v1/product-options')
            ->assertOk()
            ->assertJsonPath('data.categories.0.id', $category->id)
            ->assertJsonPath('data.products.0.id', $productId);
    }

    public function test_admin_can_create_and_update_channel_price_without_overlapping_history(): void
    {
        $admin = $this->createAdmin('channel_price_admin');
        $payload = [
            'code' => 'channel.price.admin', 'name' => '渠道价格商品', 'version' => 'v1',
            'endpoint' => '/api/v1/channel/price/admin', 'short_description' => '渠道价格测试',
            'default_retail_price' => '0.100000', 'channel_price' => '0.060000',
            'billing_mode' => 'balance_only', 'status' => 'active',
        ];

        $created = $this->actingAs($admin, 'sanctum')->postJson('/api/admin/v1/products', $payload)
            ->assertCreated();
        $productId = $created->json('data.id');
        $this->assertDatabaseHas('api_product_prices', [
            'product_id' => $productId, 'customer_type' => 'channel', 'unit_price' => '0.060000', 'status' => 'active',
        ]);

        $this->actingAs($admin, 'sanctum')->putJson('/api/admin/v1/products/'.$productId, [
            ...$payload, 'channel_price' => '0.050000',
        ])->assertOk();

        $this->assertSame(1, ApiProductPrice::query()->where('product_id', $productId)->where('status', 'active')->count());
        $this->assertDatabaseHas('api_product_prices', [
            'product_id' => $productId, 'customer_type' => 'channel', 'unit_price' => '0.050000', 'status' => 'active',
        ]);
    }

    public function test_product_code_and_version_are_unique_on_create(): void
    {
        $admin = $this->createAdmin('product_unique_admin');
        $payload = [
            'code' => 'duplicate.product', 'name' => '重复商品', 'version' => 'v1',
            'endpoint' => '/api/v1/duplicate/product', 'short_description' => '重复测试',
            'default_retail_price' => '0.100000', 'billing_mode' => 'balance_only', 'status' => 'draft',
        ];
        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/v1/products', $payload)->assertCreated();
        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/v1/products', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors(['code']);
    }

    public function test_product_endpoint_is_unique_across_versions_and_updates(): void
    {
        $admin = $this->createAdmin('endpoint_unique_admin');
        $basePayload = [
            'code' => 'endpoint.first', 'name' => '接口路径商品一', 'version' => 'v1',
            'endpoint' => '/api/v1/endpoint/shared', 'short_description' => '路径唯一性测试',
            'default_retail_price' => '0.100000', 'billing_mode' => 'balance_only', 'status' => 'draft',
        ];

        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/v1/products', $basePayload)->assertCreated();
        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/v1/products', [
            ...$basePayload,
            'code' => 'endpoint.second',
            'version' => 'v2',
        ])->assertUnprocessable()->assertJsonValidationErrors(['endpoint']);

        $second = $this->actingAs($admin, 'sanctum')->postJson('/api/admin/v1/products', [
            ...$basePayload,
            'code' => 'endpoint.second',
            'endpoint' => '/api/v1/endpoint/second',
        ])->assertCreated();
        $secondId = $second->json('data.id');

        $this->actingAs($admin, 'sanctum')->putJson('/api/admin/v1/products/'.$secondId, [
            ...$basePayload,
            'code' => 'endpoint.second',
            'endpoint' => '/api/v1/endpoint/shared',
        ])->assertUnprocessable()->assertJsonValidationErrors(['endpoint']);
    }

    public function test_product_list_filters_before_pagination(): void
    {
        $admin = $this->createAdmin('product_filter_admin');
        $category = ApiCategory::query()->create([
            'code' => 'filter_category', 'name' => '筛选分类', 'status' => 'active',
            'icon' => 'icon-apps', 'color' => '#087E8B', 'sort_order' => 1,
        ]);
        ApiProduct::query()->create([
            'category_id' => $category->id, 'code' => 'filter.target', 'name' => '目标商品',
            'version' => 'v1', 'endpoint' => '/api/v1/filter/target', 'default_retail_price' => '0.100000',
            'billing_mode' => 'balance_only', 'status' => 'active',
        ]);
        ApiProduct::query()->create([
            'code' => 'filter.other', 'name' => '其他商品', 'version' => 'v1',
            'endpoint' => '/api/v1/filter/other', 'default_retail_price' => '0.100000',
            'billing_mode' => 'balance_only', 'status' => 'draft',
        ]);

        $this->actingAs($admin, 'sanctum')->getJson('/api/admin/v1/products?keyword=target&status=active&page_size=1')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.code', 'filter.target');
    }

    private function createAdmin(string $username): User
    {
        $user = User::query()->create([
            'username' => $username,
            'email' => $username.'@example.com',
            'phone' => '137'.str_pad((string) random_int(1, 99999999), 8, '0', STR_PAD_LEFT),
            'password' => Hash::make('Secret123!'),
            'referral_code' => strtoupper(substr($username, 0, 16)),
            'status' => 'active',
        ]);
        $user->roles()->attach(Role::query()->where('code', 'admin')->value('id'));
        Wallet::query()->create([
            'user_id' => $user->id, 'balance' => 0, 'frozen_balance' => 0, 'currency' => 'CNY', 'status' => 'active',
        ]);

        return $user;
    }
}
