<?php

namespace Tests\Feature;

use App\Models\ApiCategory;
use App\Models\ApiPackage;
use App\Models\ApiProduct;
use App\Models\ApiProductPrice;
use App\Models\Role;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Support\Facades\Hash;

class MarketCatalogTest extends PlatformTestCase
{
    public function test_market_categories_only_include_active_categories_with_active_products(): void
    {
        $user = $this->createUser('market_categories');
        $logistics = $this->createCategory('logistics', '物流服务', 10);
        $empty = $this->createCategory('empty_category', '空分类', 20);
        $inactive = $this->createCategory('inactive_category', '停用分类', 30, 'inactive');
        $this->createProduct($logistics, 'logistics.track', '物流查询');
        $this->createProduct($inactive, 'inactive.query', '停用分类商品');

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/console/v1/market/categories');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $logistics->id)
            ->assertJsonPath('data.0.product_count', 1)
            ->assertJsonMissing(['id' => $empty->id])
            ->assertJsonMissing(['id' => $inactive->id]);
    }

    public function test_market_products_support_filters_and_return_pricing_summary(): void
    {
        $user = $this->createUser('market_filters');
        $logistics = $this->createCategory('logistics_filter', '物流服务', 10);
        $identity = $this->createCategory('identity_filter', '身份核验', 20);
        $track = $this->createProduct($logistics, 'logistics.track.filter', '全球物流查询', [
            'billing_mode' => 'package_first',
            'default_retail_price' => '0.050000',
            'is_featured' => true,
            'sort_order' => 5,
        ]);
        $verify = $this->createProduct($identity, 'identity.verify.filter', '三要素核验', [
            'billing_mode' => 'balance_only',
            'sort_order' => 10,
        ]);
        ApiPackage::query()->create([
            'code' => 'TRACK100_FILTER', 'product_id' => $track->id, 'name' => '基础 100 次',
            'sale_price' => '3.000000', 'total_units' => 100, 'validity_days' => 30,
            'badge' => '入门', 'is_recommended' => true, 'sort_order' => 1, 'status' => 'active',
        ]);
        ApiProductPrice::query()->create([
            'product_id' => $track->id, 'customer_type' => 'retail', 'unit_price' => '0.045000',
            'effective_from' => now()->subDay(), 'status' => 'active',
        ]);

        $response = $this->actingAs($user, 'sanctum')->getJson(
            '/api/console/v1/products?keyword=%E7%89%A9%E6%B5%81&category_id='.$logistics->id.'&billing_mode=package_first&featured=1'
        );

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $track->id)
            ->assertJsonPath('data.0.category.name', '物流服务')
            ->assertJsonPath('data.0.pricing_summary.retail_unit_price', '0.045000')
            ->assertJsonPath('data.0.pricing_summary.lowest_package_unit_price', '0.030000')
            ->assertJsonPath('data.0.pricing_summary.active_package_count', 1)
            ->assertJsonMissing(['id' => $verify->id]);
    }

    public function test_market_product_search_matches_json_tags(): void
    {
        $user = $this->createUser('market_tag_search');
        $category = $this->createCategory('tag_search', '标签搜索', 10);
        $product = $this->createProduct($category, 'tag.search', '普通名称', ['tags' => ['风控', '高并发']]);

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/console/v1/products?keyword=%E9%AB%98%E5%B9%B6%E5%8F%91')
            ->assertOk();
        $response->assertJsonPath('data.0.id', $product->id);
    }

    public function test_product_detail_returns_documentation_prices_and_active_packages(): void
    {
        $user = $this->createUser('market_detail');
        $category = $this->createCategory('ai_detail', 'AI 能力', 10);
        $product = $this->createProduct($category, 'ai.summary.detail', 'AI 文本摘要', [
            'description' => '面向长文本的结构化摘要能力。',
            'usage_guide' => "1. 创建 API Key\n2. 按示例发送请求",
            'request_schema' => ['type' => 'object', 'required' => ['text'], 'properties' => [
                'text' => ['type' => 'string', 'title' => '待摘要文本', 'description' => '最长 10000 字'],
            ]],
            'response_schema' => ['type' => 'object', 'properties' => [
                'summary' => ['type' => 'string', 'title' => '摘要内容'],
            ]],
            'request_example' => ['text' => '需要摘要的文本'],
            'response_example' => ['code' => 'OK', 'data' => ['summary' => '摘要结果']],
        ]);
        $activePackage = ApiPackage::query()->create([
            'code' => 'AI_DETAIL_100', 'product_id' => $product->id, 'name' => 'AI 100 次',
            'sale_price' => '8.000000', 'total_units' => 100, 'validity_days' => 90,
            'badge' => '推荐', 'is_recommended' => true, 'sort_order' => 1, 'status' => 'active',
        ]);
        ApiPackage::query()->create([
            'code' => 'AI_DETAIL_DRAFT', 'product_id' => $product->id, 'name' => '草稿套餐',
            'sale_price' => '1.000000', 'total_units' => 10, 'validity_days' => 7, 'status' => 'draft',
        ]);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/console/v1/products/'.$product->id);

        $response->assertOk()
            ->assertJsonPath('data.id', $product->id)
            ->assertJsonPath('data.http_method', 'POST')
            ->assertJsonPath('data.request_schema.required.0', 'text')
            ->assertJsonPath('data.request_example.text', '需要摘要的文本')
            ->assertJsonPath('data.packages.0.id', $activePackage->id)
            ->assertJsonCount(1, 'data.packages');
    }

    public function test_inactive_product_detail_is_not_exposed_to_customer(): void
    {
        $user = $this->createUser('market_inactive');
        $category = $this->createCategory('inactive_detail', '停用详情', 10);
        $product = $this->createProduct($category, 'inactive.detail', '已下架商品', ['status' => 'inactive']);

        $this->actingAs($user, 'sanctum')->getJson('/api/console/v1/products/'.$product->id)
            ->assertNotFound();
    }

    public function test_market_products_support_opt_in_database_pagination(): void
    {
        $user = $this->createUser('market_pagination');
        $category = $this->createCategory('market_page', '分页商品', 10);
        for ($index = 1; $index <= 3; $index++) {
            $product = $this->createProduct($category, 'market.page.'.$index, '分页商品 '.$index, [
                'sort_order' => $index,
            ]);
            ApiPackage::query()->create([
                'code' => 'MARKET_PAGE_'.$index,
                'product_id' => $product->id,
                'name' => '分页套餐 '.$index,
                'sale_price' => '1.000000',
                'total_units' => 100,
                'validity_days' => 30,
                'status' => 'active',
            ]);
        }

        $response = $this->actingAs($user, 'sanctum')->getJson(
            '/api/console/v1/products?page=2&page_size=2'
        );

        $response->assertOk()
            ->assertJsonPath('data.current_page', 2)
            ->assertJsonPath('data.per_page', 2)
            ->assertJsonPath('data.total', 3)
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.category.name', '分页商品')
            ->assertJsonPath('data.data.0.pricing_summary.active_package_count', 1)
            ->assertJsonPath('data.data.0.pricing_summary.lowest_package_unit_price', '0.010000')
            ->assertJsonPath('data.data.0.pricing_summary.retail_unit_price', '0.100000');
    }

    public function test_payment_capabilities_are_exposed_without_credentials(): void
    {
        $user = $this->createUser('payment_capabilities');
        config([
            'apizes.payments.enabled' => true,
            'apizes.payments.alipay.enabled' => true,
            'apizes.payments.wechat.enabled' => false,
            'apizes.payments.products.alipay.native.enabled' => true,
            'apizes.payments.products.wechat.native.enabled' => true,
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/console/v1/payment-capabilities')
            ->assertOk()
            ->assertJsonPath('data.enabled', true);

        $response->assertJsonPath('data.channels.0.code', 'alipay')
            ->assertJsonPath('data.channels.0.products.0.available', true)
            ->assertJsonPath('data.channels.1.code', 'wechat')
            ->assertJsonPath('data.channels.1.products.0.available', false);
    }

    private function createUser(string $username): User
    {
        $user = User::query()->create([
            'username' => $username,
            'email' => $username.'@example.com',
            'phone' => '139'.str_pad((string) random_int(1, 99999999), 8, '0', STR_PAD_LEFT),
            'password' => Hash::make('Secret123!'),
            'referral_code' => strtoupper(substr($username, 0, 16)),
            'status' => 'active',
        ]);
        $user->roles()->attach(Role::query()->where('code', 'user')->value('id'));
        Wallet::query()->create([
            'user_id' => $user->id, 'balance' => 0, 'frozen_balance' => 0, 'currency' => 'CNY', 'status' => 'active',
        ]);

        return $user;
    }

    private function createCategory(string $code, string $name, int $sortOrder, string $status = 'active'): ApiCategory
    {
        return ApiCategory::query()->create([
            'code' => $code, 'name' => $name, 'description' => $name.'分类',
            'icon' => 'icon-apps', 'color' => '#087E8B', 'sort_order' => $sortOrder, 'status' => $status,
        ]);
    }

    private function createProduct(ApiCategory $category, string $code, string $name, array $overrides = []): ApiProduct
    {
        return ApiProduct::query()->create(array_merge([
            'category_id' => $category->id,
            'code' => $code,
            'name' => $name,
            'version' => 'v1',
            'endpoint' => '/api/v1/'.str_replace('.', '/', $code),
            'short_description' => $name.'商品简介',
            'description' => $name.'商品详情',
            'tags' => ['稳定', '统一鉴权'],
            'http_method' => 'POST',
            'request_content_type' => 'application/json',
            'default_retail_price' => '0.100000',
            'billing_mode' => 'balance_only',
            'is_featured' => false,
            'sort_order' => 100,
            'status' => 'active',
        ], $overrides));
    }
}
