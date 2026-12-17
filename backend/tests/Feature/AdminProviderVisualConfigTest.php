<?php

namespace Tests\Feature;

use App\Models\ApiProduct;
use App\Models\ApiProductProvider;
use App\Models\Provider;
use App\Models\Role;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Support\Facades\Hash;

class AdminProviderVisualConfigTest extends PlatformTestCase
{
    public function test_admin_can_configure_non_secret_supplier_protocol_defaults(): void
    {
        $admin = $this->createAdmin('provider_visual_admin');

        $created = $this->actingAs($admin, 'sanctum')->postJson('/api/admin/v1/providers', [
            'code' => 'generic_supplier',
            'name' => '通用数据供应商',
            'description' => '用于企业数据查询的主通道',
            'adapter' => 'generic_http',
            'base_url' => 'https://supplier.example.com',
            'default_content_type' => 'application/x-www-form-urlencoded',
            'default_headers' => ['X-Client-Version' => '2026-08'],
            'timeout_ms' => 8000,
            'status' => 'active',
        ]);

        $created->assertCreated()
            ->assertJsonPath('data.adapter', 'generic_http')
            ->assertJsonPath('data.default_headers.X-Client-Version', '2026-08')
            ->assertJsonPath('data.timeout_ms', 8000);

        $this->actingAs($admin, 'sanctum')->getJson('/api/admin/v1/provider-options')
            ->assertOk()
            ->assertJsonPath('data.providers.0.base_url', 'https://supplier.example.com')
            ->assertJsonPath('data.providers.0.default_content_type', 'application/x-www-form-urlencoded')
            ->assertJsonPath('data.providers.0.timeout_ms', 8000);
    }

    public function test_supplier_defaults_reject_secret_header_names(): void
    {
        $admin = $this->createAdmin('provider_secret_guard');

        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/v1/providers', [
            'code' => 'unsafe_supplier', 'name' => '不安全供应商', 'adapter' => 'generic_http',
            'base_url' => 'https://supplier.example.com', 'default_content_type' => 'application/json',
            'default_headers' => ['Authorization' => 'Bearer should-not-be-here'],
            'timeout_ms' => 5000, 'status' => 'active',
        ])->assertUnprocessable()->assertJsonValidationErrors(['default_headers.Authorization']);
    }

    public function test_generic_http_supplier_requires_base_url_but_mock_supplier_does_not(): void
    {
        $admin = $this->createAdmin('provider_base_url_guard');

        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/v1/providers', [
            'code' => 'missing_base_url', 'name' => '缺少地址的 HTTP 供应商', 'adapter' => 'generic_http',
            'status' => 'active',
        ])->assertUnprocessable()->assertJsonValidationErrors(['base_url']);

        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/v1/providers', [
            'code' => 'local_mock', 'name' => '本地 Mock 供应商', 'adapter' => 'mock',
            'status' => 'active',
        ])->assertCreated()->assertJsonPath('data.adapter', 'mock');
    }

    public function test_generic_http_supplier_rejects_unsafe_base_url_schemes_and_embedded_credentials(): void
    {
        $admin = $this->createAdmin('provider_url_guard');
        $base = [
            'name' => '不安全地址供应商', 'adapter' => 'generic_http',
            'default_content_type' => 'application/json', 'timeout_ms' => 5000, 'status' => 'active',
        ];

        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/v1/providers', [
            ...$base, 'code' => 'ftp_supplier', 'base_url' => 'ftp://supplier.example.com',
        ])->assertUnprocessable()->assertJsonValidationErrors(['base_url']);

        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/v1/providers', [
            ...$base, 'code' => 'embedded_credentials_supplier', 'base_url' => 'https://user:pass@supplier.example.com',
        ])->assertUnprocessable()->assertJsonValidationErrors(['base_url']);
    }

    public function test_generic_http_supplier_rejects_private_loopback_and_metadata_addresses(): void
    {
        $admin = $this->createAdmin('provider_ssrf_guard');
        $base = [
            'name' => 'SSRF 地址供应商', 'adapter' => 'generic_http',
            'default_content_type' => 'application/json', 'timeout_ms' => 5000, 'status' => 'active',
        ];

        foreach ([
            ['code' => 'loopback_supplier', 'base_url' => 'http://127.0.0.1:8080'],
            ['code' => 'private_supplier', 'base_url' => 'http://10.0.0.8'],
            ['code' => 'metadata_supplier', 'base_url' => 'http://169.254.169.254/latest/meta-data'],
            ['code' => 'localhost_supplier', 'base_url' => 'https://api.localhost'],
            ['code' => 'unresolved_supplier', 'base_url' => 'https://provider-resolution-test.invalid'],
        ] as $payload) {
            $this->actingAs($admin, 'sanctum')->postJson('/api/admin/v1/providers', $base + $payload)
                ->assertUnprocessable()->assertJsonValidationErrors(['base_url']);
        }
    }

    public function test_route_validation_requires_a_complete_visual_configuration(): void
    {
        $admin = $this->createAdmin('route_required_config');
        $product = ApiProduct::query()->create([
            'code' => 'route.required', 'name' => '路由必填配置', 'version' => 'v1',
            'endpoint' => '/api/v1/route/required', 'default_retail_price' => '0.100000',
            'billing_mode' => 'balance_only', 'status' => 'active',
        ]);
        $provider = Provider::query()->create([
            'code' => 'route_required_supplier', 'name' => '路由必填供应商', 'adapter' => 'generic_http',
            'base_url' => 'https://supplier.example.com', 'status' => 'active', 'health_status' => 'unknown',
        ]);

        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/v1/routes/validate', [
            'product_id' => $product->id,
            'provider_id' => $provider->id,
            'priority' => 10,
            'cost_price' => '0.020000',
            'timeout_ms' => 5000,
            'status' => 'active',
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'upstream_method',
            'upstream_path',
            'response_mode',
            'success_rule',
        ]);
    }

    public function test_route_validation_normalizes_mappings_and_returns_masked_preview(): void
    {
        $admin = $this->createAdmin('route_preview_admin');
        $product = ApiProduct::query()->create([
            'code' => 'route.preview', 'name' => '路由预览', 'version' => 'v1',
            'endpoint' => '/api/v1/route/preview', 'http_method' => 'POST',
            'request_content_type' => 'application/json', 'default_retail_price' => '0.100000',
            'billing_mode' => 'balance_only', 'status' => 'active',
        ]);
        $provider = Provider::query()->create([
            'code' => 'route_supplier', 'name' => '路由供应商', 'adapter' => 'generic_http',
            'base_url' => 'https://supplier.example.com', 'default_content_type' => 'application/json',
            'default_headers' => ['X-Client-Version' => 'v1'], 'timeout_ms' => 5000,
            'status' => 'active', 'health_status' => 'unknown',
        ]);

        $response = $this->actingAs($admin, 'sanctum')->postJson('/api/admin/v1/routes/validate', [
            'product_id' => $product->id,
            'provider_id' => $provider->id,
            'priority' => 10,
            'cost_price' => '0.020000',
            'timeout_ms' => 5000,
            'retry_limit' => 1,
            'status' => 'active',
            'sample_request' => ['mobile' => '13800138000'],
            'config' => [
                'upstream_method' => 'POST',
                'upstream_path' => '/v2/identity/verify',
                'response_mode' => 'mapped',
                'request_mappings' => [
                    ['source' => 'mobile', 'target' => 'phone', 'location' => 'body'],
                ],
                'credential_mappings' => [
                    ['credential_key' => 'api_key', 'target' => 'key', 'location' => 'body'],
                ],
                'response_mappings' => [
                    ['source_path' => 'data.matched', 'target' => 'matched'],
                ],
                'success_rule' => 'code=200',
                'billable_rule' => 'code=200',
                'provider_order_path' => 'data.orderNo',
                'business_code_path' => 'code',
                'message_path' => 'message',
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('data.valid', true)
            ->assertJsonPath('data.normalized_config.upstream_path', '/v2/identity/verify')
            ->assertJsonPath('data.preview.url', 'https://supplier.example.com/v2/identity/verify')
            ->assertJsonPath('data.preview.body.phone', '13800138000')
            ->assertJsonPath('data.preview.body.key', '<credential:api_key>')
            ->assertJsonMissing(['Bearer should-not-be-here']);
    }

    public function test_query_content_type_preview_moves_body_mappings_into_query(): void
    {
        $admin = $this->createAdmin('route_query_preview_admin');
        $product = ApiProduct::query()->create([
            'code' => 'route.query.preview',
            'name' => 'Query 路由预览',
            'version' => 'v1',
            'endpoint' => '/api/v1/route/query-preview',
            'default_retail_price' => '0.100000',
            'billing_mode' => 'balance_only',
            'status' => 'active',
        ]);
        $provider = Provider::query()->create([
            'code' => 'route_query_supplier',
            'name' => 'Query 供应商',
            'adapter' => 'generic_http',
            'base_url' => 'https://supplier.example.com',
            'default_content_type' => 'query',
            'default_headers' => ['X-Client-Version' => 'v1'],
            'status' => 'active',
            'health_status' => 'unknown',
        ]);

        $response = $this->actingAs($admin, 'sanctum')->postJson('/api/admin/v1/routes/validate', [
            'product_id' => $product->id,
            'provider_id' => $provider->id,
            'priority' => 10,
            'cost_price' => '0.020000',
            'timeout_ms' => 5000,
            'status' => 'active',
            'sample_request' => ['name' => '张三'],
            'config' => [
                'upstream_method' => 'POST',
                'upstream_path' => '/verify',
                'response_mode' => 'raw',
                'request_mappings' => [
                    ['source' => 'name', 'target' => 'name', 'location' => 'body'],
                ],
                'credential_mappings' => [
                    ['credential_key' => 'api_key', 'target' => 'provider_ref', 'location' => 'body'],
                ],
                'success_rule' => 'code=200',
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('data.preview.content_type', 'query')
            ->assertJsonPath('data.preview.headers.X-Client-Version', 'v1')
            ->assertJsonPath('data.preview.query.name', '张三')
            ->assertJsonPath('data.preview.query.provider_ref', '<credential:api_key>')
            ->assertJsonPath('data.preview.body', []);
    }

    public function test_routes_can_be_scoped_to_the_product_opened_from_the_editor(): void
    {
        $admin = $this->createAdmin('route_scope_admin');
        $firstProduct = ApiProduct::query()->create([
            'code' => 'route.scope.first', 'name' => '路由范围一', 'version' => 'v1',
            'endpoint' => '/api/v1/route/first', 'http_method' => 'POST',
            'request_content_type' => 'application/json', 'default_retail_price' => '0.100000',
            'billing_mode' => 'balance_only', 'status' => 'active',
        ]);
        $secondProduct = ApiProduct::query()->create([
            'code' => 'route.scope.second', 'name' => '路由范围二', 'version' => 'v1',
            'endpoint' => '/api/v1/route/second', 'http_method' => 'POST',
            'request_content_type' => 'application/json', 'default_retail_price' => '0.100000',
            'billing_mode' => 'balance_only', 'status' => 'active',
        ]);
        $provider = Provider::query()->create([
            'code' => 'scope_supplier', 'name' => '范围供应商', 'adapter' => 'generic_http',
            'base_url' => 'https://supplier.example.com', 'default_content_type' => 'application/json',
            'timeout_ms' => 5000, 'status' => 'active', 'health_status' => 'unknown',
        ]);
        foreach ([$firstProduct, $secondProduct] as $product) {
            ApiProductProvider::query()->create([
                'product_id' => $product->id, 'provider_id' => $provider->id,
                'priority' => 10, 'cost_price' => '0.020000', 'timeout_ms' => 5000,
                'retry_limit' => 0, 'config' => ['adapter' => 'mock'], 'status' => 'active',
            ]);
        }

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/v1/routes?product_id='.$firstProduct->id)
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.product_id', $firstProduct->id);
    }

    private function createAdmin(string $username): User
    {
        $user = User::query()->create([
            'username' => $username,
            'email' => $username.'@example.com',
            'phone' => '136'.str_pad((string) random_int(1, 99999999), 8, '0', STR_PAD_LEFT),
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
