<?php

namespace Tests\Feature;

use App\Models\ApiCallLog;
use App\Models\ApiPackage;
use App\Models\ApiProduct;
use App\Models\Provider;
use App\Models\ApiProductPrice;
use App\Models\Role;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Billing\ApiKeyService;
use App\Services\Billing\PackageOrderService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

class CommerceGatewayTest extends PlatformTestCase
{
    public function test_wallet_purchase_is_atomic_and_grants_package_quota(): void
    {
        [$user, $wallet] = $this->createUserWithWallet('buyer', '5.000000');
        $product = $this->createProduct('logistics.package', 'package_only', '0.030000', '/api/v1/logistics/package');
        $package = ApiPackage::query()->create([
            'code' => 'LOG100', 'product_id' => $product->id, 'name' => '物流 100 次',
            'sale_price' => '1.000000', 'total_units' => 100, 'validity_days' => 30, 'status' => 'active',
        ]);

        $order = app(PackageOrderService::class)->purchaseWithWallet($user, $package, 2, 'buy_once');

        $wallet->refresh();
        $this->assertSame('3.000000', $wallet->balance);
        $this->assertSame('paid', $order->status);
        $this->assertDatabaseHas('user_packages', ['order_id' => $order->id, 'total_units' => 200, 'available_units' => 200]);
        $this->assertDatabaseHas('package_quota_ledger', ['order_id' => $order->id, 'entry_type' => 'grant', 'units' => 200]);

        $sameOrder = app(PackageOrderService::class)->purchaseWithWallet($user, $package, 2, 'buy_once');
        $this->assertSame($order->id, $sameOrder->id);
        $this->assertSame('3.000000', $wallet->fresh()->balance);

        $otherPackage = ApiPackage::query()->create([
            'code' => 'LOG200', 'product_id' => $product->id, 'name' => '物流 200 次',
            'sale_price' => '1.500000', 'total_units' => 200, 'validity_days' => 30, 'status' => 'active',
        ]);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('REQUEST_DUPLICATED');
        app(PackageOrderService::class)->purchaseWithWallet($user, $otherPackage, 1, 'buy_once');
    }

    public function test_gateway_uses_wallet_and_creates_actual_consumption_commission(): void
    {
        [$referrer] = $this->createUserWithWallet('referrer', '0.000000');
        [$user, $wallet] = $this->createUserWithWallet('consumer', '1.000000');
        DB::table('user_referrals')->insert([
            'referrer_user_id' => $referrer->id, 'referred_user_id' => $user->id,
            'level' => 1, 'status' => 'active', 'bound_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $product = $this->createProduct('logistics.query', 'balance_only', '0.030000', '/api/v1/logistics/query');
        $this->attachMockProvider($product, '0.010000');
        $key = app(ApiKeyService::class)->create($user, '测试 Key');

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$key['plaintext'],
            'Idempotency-Key' => 'call_balance_1',
        ])->postJson('/api/v1/logistics/query', ['tracking_no' => 'SF1234567890']);

        $response->assertOk()->assertJsonPath('code', 'OK')->assertJsonPath('data.status', 'in_transit');
        $this->assertSame('0.970000', $wallet->fresh()->balance);
        $callId = DB::table('api_call_logs')->where('idempotency_key', 'call_balance_1')->value('id');
        $this->assertDatabaseHas('commission_ledger', [
            'source_call_id' => $callId, 'beneficiary_user_id' => $referrer->id,
            'base_amount' => '0.020000', 'amount' => '0.004000', 'status' => 'frozen',
        ]);

        $repeat = $this->withHeaders([
            'Authorization' => 'Bearer '.$key['plaintext'], 'Idempotency-Key' => 'call_balance_1',
        ])->postJson('/api/v1/logistics/query', ['tracking_no' => 'SF1234567890']);
        $repeat->assertOk()->assertJsonPath('meta.idempotent_replay', true);
        $this->assertSame('0.970000', $wallet->fresh()->balance);
    }

    public function test_package_first_consumes_package_and_package_only_rejects_without_quota(): void
    {
        [$user] = $this->createUserWithWallet('package_user', '1.000000');
        $product = $this->createProduct('identity.verify', 'package_first', '0.100000', '/api/v1/identity/verify');
        $this->attachMockProvider($product, '0.020000');
        $package = ApiPackage::query()->create([
            'code' => 'ID10', 'product_id' => $product->id, 'name' => '认证 10 次',
            'sale_price' => '0.500000', 'total_units' => 10, 'validity_days' => 30, 'status' => 'active',
        ]);
        $order = app(PackageOrderService::class)->purchaseWithWallet($user, $package, 1, 'buy_identity');
        $key = app(ApiKeyService::class)->create($user, '套餐 Key');

        $this->withHeaders([
            'Authorization' => 'Bearer '.$key['plaintext'], 'Idempotency-Key' => 'call_pkg_1',
        ])->postJson('/api/v1/identity/verify', ['name' => '张三', 'id_no' => 'masked'])
            ->assertOk()->assertJsonPath('meta.billing_source', 'package');
        $this->assertDatabaseHas('user_packages', ['order_id' => $order->id, 'available_units' => 9, 'consumed_units' => 1]);

        $only = $this->createProduct('ai.extract', 'package_only', '0.200000', '/api/v1/ai/extract');
        $this->attachMockProvider($only, '0.050000');
        $this->withHeaders([
            'Authorization' => 'Bearer '.$key['plaintext'], 'Idempotency-Key' => 'call_pkg_missing',
        ])->postJson('/api/v1/ai/extract', ['text' => 'hello'])
            ->assertStatus(402)->assertJsonPath('code', 'PACKAGE_QUOTA_INSUFFICIENT');
    }

    public function test_unknown_upstream_timeout_keeps_package_reservation_for_reconciliation(): void
    {
        [$user] = $this->createUserWithWallet('timeout_user', '1.000000');
        $product = $this->createProduct('timeout.query', 'package_only', '0.100000', '/api/v1/timeout/query');
        $this->attachMockProvider($product, '0.020000');
        $package = ApiPackage::query()->create([
            'code' => 'TIME10', 'product_id' => $product->id, 'name' => '超时测试 10 次',
            'sale_price' => '0.500000', 'total_units' => 10, 'validity_days' => 30, 'status' => 'active',
        ]);
        $order = app(PackageOrderService::class)->purchaseWithWallet($user, $package, 1, 'buy_timeout');
        $key = app(ApiKeyService::class)->create($user, '超时 Key');

        $this->withHeaders([
            'Authorization' => 'Bearer '.$key['plaintext'], 'Idempotency-Key' => 'call_timeout_1',
        ])->postJson('/api/v1/timeout/query', ['scenario' => 'timeout'])
            ->assertStatus(504)->assertJsonPath('code', 'UPSTREAM_TIMEOUT');

        $this->assertDatabaseHas('user_packages', [
            'order_id' => $order->id, 'available_units' => 9, 'reserved_units' => 1, 'consumed_units' => 0,
        ]);
        $this->assertDatabaseHas('api_call_logs', [
            'idempotency_key' => 'call_timeout_1', 'status' => 'pending', 'result_code' => 'UPSTREAM_TIMEOUT',
        ]);
    }

    public function test_explicit_business_failure_is_logged_and_releases_reserved_quota(): void
    {
        [$user] = $this->createUserWithWallet('failure_user', '1.000000');
        $product = $this->createProduct('failure.query', 'package_only', '0.100000', '/api/v1/failure/query');
        $this->attachMockProvider($product, '0.020000');
        $package = ApiPackage::query()->create([
            'code' => 'FAIL10', 'product_id' => $product->id, 'name' => '失败测试 10 次',
            'sale_price' => '0.500000', 'total_units' => 10, 'validity_days' => 30, 'status' => 'active',
        ]);
        $order = app(PackageOrderService::class)->purchaseWithWallet($user, $package, 1, 'buy_failure');
        $key = app(ApiKeyService::class)->create($user, '失败 Key');

        $headers = ['Authorization' => 'Bearer '.$key['plaintext'], 'Idempotency-Key' => 'call_failure_1'];
        $this->withHeaders($headers)->postJson('/api/v1/failure/query', ['scenario' => 'business_error'])
            ->assertStatus(422)->assertJsonPath('code', 'UPSTREAM_BUSINESS_ERROR');
        $this->withHeaders($headers)->postJson('/api/v1/failure/query', ['scenario' => 'business_error'])
            ->assertStatus(422)->assertJsonPath('meta.idempotent_replay', true);

        $this->assertDatabaseHas('user_packages', [
            'order_id' => $order->id, 'available_units' => 10, 'reserved_units' => 0, 'consumed_units' => 0,
        ]);
        $this->assertSame(1, DB::table('api_call_logs')->where('idempotency_key', 'call_failure_1')->count());
        $this->assertDatabaseHas('api_call_logs', [
            'idempotency_key' => 'call_failure_1', 'status' => 'failed', 'result_code' => 'UPSTREAM_BUSINESS_ERROR',
        ]);
    }

    public function test_generic_http_adapter_calls_upstream_and_normalizes_response(): void
    {
        Http::fake([
            'https://upstream.example.com/query' => Http::response([
                'code' => '0',
                'request_id' => 'upstream_request_001',
                'data' => ['matched' => true, 'score' => 98],
            ], 200, [
                'Content-Type' => ['application/json'],
                'Authorization' => ['Bearer supplier-secret'],
                'Set-Cookie' => ['session=supplier-secret; HttpOnly'],
            ]),
        ]);
        [$user] = $this->createUserWithWallet('http_adapter_user', '1.000000');
        $product = $this->createProduct('http.adapter.query', 'balance_only', '0.100000', '/api/v1/http/adapter');
        $provider = Provider::query()->create([
            'code' => 'generic_http', 'name' => '通用 HTTP 上游', 'base_url' => 'https://upstream.example.com',
            'status' => 'active', 'health_status' => 'healthy',
        ]);
        DB::table('api_product_providers')->insert([
            'product_id' => $product->id, 'provider_id' => $provider->id,
            'priority' => 1, 'cost_price' => '0.020000', 'timeout_ms' => 3000, 'retry_limit' => 0,
            'config' => json_encode([
                'adapter' => 'generic_http', 'method' => 'POST', 'path' => '/query',
                'response_code_field' => 'code', 'response_success_value' => '0',
                'response_data_field' => 'data', 'provider_request_id_field' => 'request_id',
            ]),
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $key = app(ApiKeyService::class)->create($user, 'HTTP 适配器 Key');

        $this->withHeaders([
            'Authorization' => 'Bearer '.$key['plaintext'], 'Idempotency-Key' => 'call_http_adapter_1',
        ])->postJson('/api/v1/http/adapter', ['name' => '张三', 'api_key' => 'secret-value'])
            ->assertOk()->assertJsonPath('data.matched', true)->assertJsonPath('data.score', 98);

        Http::assertSent(fn ($request) => $request->url() === 'https://upstream.example.com/query'
            && $request['name'] === '张三');
        $this->assertDatabaseHas('api_call_logs', [
            'idempotency_key' => 'call_http_adapter_1', 'provider_request_id' => 'upstream_request_001', 'status' => 'success',
        ]);
        $call = ApiCallLog::query()->where('idempotency_key', 'call_http_adapter_1')->firstOrFail();
        $payload = $call->payload()->firstOrFail();
        $this->assertSame(200, $payload->upstream_http_status);
        $this->assertSame(['application/json'], $payload->upstream_response_headers['Content-Type'] ?? null);
        $this->assertSame(['***'], $payload->upstream_response_headers['Authorization'] ?? null);
        $this->assertSame(['***'], $payload->upstream_response_headers['Set-Cookie'] ?? null);
        $this->assertStringContainsString('"matched":true', (string) $payload->upstream_response_body);
        $this->assertTrue($payload->upstream_response_is_json);
        $this->assertGreaterThan(0, $payload->upstream_response_size_bytes);
        $this->assertSame('***', $payload->upstream_request_snapshot['body']['api_key'] ?? null);
    }

    public function test_oversized_upstream_response_is_bounded_in_hot_storage_with_original_size(): void
    {
        config(['apizes.payload_limits.response_bytes' => 1024]);
        $body = str_repeat('x', 2048);
        Http::fake(['https://large.example.com/query' => Http::response($body, 200)]);
        [$user] = $this->createUserWithWallet('large_response_user', '1.000000');
        $product = $this->createProduct('large.response', 'balance_only', '0.100000', '/api/v1/large/response');
        $provider = Provider::query()->create([
            'code' => 'large_http', 'name' => '大响应上游', 'adapter' => 'generic_http',
            'base_url' => 'https://large.example.com', 'status' => 'active', 'health_status' => 'healthy',
        ]);
        DB::table('api_product_providers')->insert([
            'product_id' => $product->id, 'provider_id' => $provider->id,
            'priority' => 1, 'cost_price' => '0.020000', 'timeout_ms' => 3000, 'retry_limit' => 0,
            'config' => json_encode(['adapter' => 'generic_http', 'method' => 'POST', 'path' => '/query']),
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $key = app(ApiKeyService::class)->create($user, '大响应 Key');

        $this->withHeaders([
            'Authorization' => 'Bearer '.$key['plaintext'], 'Idempotency-Key' => 'large_response_1',
        ])->postJson('/api/v1/large/response', ['value' => 'x'])->assertOk();

        $call = ApiCallLog::query()->where('idempotency_key', 'large_response_1')->firstOrFail();
        $payload = $call->payload()->firstOrFail();
        $this->assertSame(2048, $payload->upstream_response_size_bytes);
        $this->assertSame(1024, strlen((string) $payload->upstream_response_body));
        $this->actingAs($user, 'sanctum')->getJson('/api/console/v1/calls/'.$call->id)
            ->assertOk()
            ->assertJsonMissingPath('data.payload.upstream_response_truncated')
            ->assertJsonMissingPath('data.payload.upstream_response_body')
            ->assertJsonMissingPath('data.payload.upstream_request_snapshot');
    }

    public function test_query_content_type_preserves_body_and_credential_mappings_in_query(): void
    {
        Http::fake([
            'https://query.example.com/verify*' => function ($request) {
                $query = [];
                parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
                $this->assertSame('secret-query-key', $query['key'] ?? null);
                $this->assertSame('张三', $query['name'] ?? null);

                return Http::response([
                    'code' => 0,
                    'data' => ['verified' => true],
                ]);
            },
        ]);
        [$user] = $this->createUserWithWallet('query_content_type_user', '1.000000');
        $product = $this->createProduct('query.content.type', 'balance_only', '0.100000', '/api/v1/query/content-type');
        $provider = Provider::query()->create([
            'code' => 'query_content_type_provider',
            'name' => 'Query 协议供应商',
            'adapter' => 'generic_http',
            'base_url' => 'https://query.example.com',
            'default_content_type' => 'query',
            'status' => 'active',
            'health_status' => 'healthy',
        ]);
        $credential = \App\Models\ProviderCredential::query()->create([
            'provider_id' => $provider->id,
            'name' => 'Query 凭证',
            'status' => 'active',
            'credentials_encrypted' => [
                'ciphertext' => \Illuminate\Support\Facades\Crypt::encryptString(json_encode(['key' => 'secret-query-key'])),
                'keys' => ['key'],
            ],
        ]);
        DB::table('api_product_providers')->insert([
            'product_id' => $product->id,
            'provider_id' => $provider->id,
            'credential_id' => $credential->id,
            'priority' => 1,
            'cost_price' => '0.020000',
            'timeout_ms' => 3000,
            'retry_limit' => 0,
            'config' => json_encode([
                'adapter' => 'generic_http',
                'upstream_method' => 'POST',
                'upstream_path' => '/verify',
                'response_mode' => 'mapped',
                'request_mappings' => [
                    ['source' => 'name', 'target' => 'name', 'location' => 'body'],
                ],
                'credential_mappings' => [
                    ['credential_key' => 'key', 'target' => 'key', 'location' => 'body'],
                ],
                'response_mappings' => [
                    ['source_path' => 'data.verified', 'target' => 'verified'],
                ],
                'success_rule' => 'code=0',
                'business_code_path' => 'code',
            ]),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $key = app(ApiKeyService::class)->create($user, 'Query 协议 Key');

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$key['plaintext'],
            'Idempotency-Key' => 'query_content_type_1',
        ])->postJson('/api/v1/query/content-type', ['name' => '张三']);
        $response->assertOk()
            ->assertJsonPath('data.verified', true);

        $call = ApiCallLog::query()->where('idempotency_key', 'query_content_type_1')->firstOrFail();
        $this->assertSame('***', $call->payload->upstream_request_snapshot['query']['key'] ?? null);
        $this->assertSame('张三', $call->payload->upstream_request_snapshot['query']['name'] ?? null);
        $this->assertSame([], $call->payload->upstream_request_snapshot['body'] ?? []);
    }

    public function test_hemorn_two_factor_route_sends_post_json_with_query_key_and_maps_isok_false(): void
    {
        Http::fake([
            'https://api.hemorn.com/*' => function ($request) {
                $this->assertSame('POST', $request->method());
                $query = [];
                parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
                $this->assertSame('35kj5jnlj53453kl5j43nj5', $query['key'] ?? null);
                $this->assertSame('application/json', strtolower((string) ($request->header('Content-Type')[0] ?? '')));
                $this->assertSame(['realName' => '张三', 'cardNo' => '110101200109239570'], $request->data());

                return Http::response([
                    'error_code' => 0,
                    'reason' => 'Success',
                    'result' => [
                        'realname' => '张*',
                        'idcard' => '110101***********',
                        'isok' => false,
                        'IdCardInfor' => ['province' => '浙江省'],
                    ],
                ]);
            },
        ]);
        [$user, $wallet] = $this->createUserWithWallet('hemorn_two_factor_user', '1.000000');
        $product = $this->createProduct('hemorn.eys', 'balance_only', '0.100000', '/api/v1/hemorn/eys');
        $provider = Provider::query()->create([
            'code' => 'hemorn_http', 'name' => '禾墨 HTTP', 'adapter' => 'generic_http',
            'base_url' => 'https://api.hemorn.com', 'default_content_type' => 'application/json',
            'status' => 'active', 'health_status' => 'healthy',
        ]);
        $credential = \App\Models\ProviderCredential::query()->create([
            'provider_id' => $provider->id, 'name' => '禾墨密钥', 'status' => 'active',
            'credentials_encrypted' => [
                'ciphertext' => \Illuminate\Support\Facades\Crypt::encryptString(json_encode(['key' => '35kj5jnlj53453kl5j43nj5'])),
                'keys' => ['key'],
            ],
        ]);
        DB::table('api_product_providers')->insert([
            'product_id' => $product->id, 'provider_id' => $provider->id, 'credential_id' => $credential->id,
            'priority' => 1, 'cost_price' => '0.030000', 'timeout_ms' => 3000, 'retry_limit' => 0,
            'config' => json_encode([
                'adapter' => 'generic_http', 'upstream_method' => 'POST', 'upstream_path' => '/api/sfyz/eysjs',
                'response_mode' => 'mapped',
                'request_mappings' => [
                    ['source' => 'credential.key', 'target' => 'key', 'location' => 'query'],
                    ['source' => 'realName', 'target' => 'realName', 'location' => 'body'],
                    ['source' => 'cardNo', 'target' => 'cardNo', 'location' => 'body'],
                ],
                'response_mappings' => [
                    ['source_path' => 'result.realname', 'target' => 'realname'],
                    ['source_path' => 'result.idcard', 'target' => 'idcard'],
                    ['source_path' => 'result.isok', 'target' => 'isok'],
                    ['source_path' => 'result.IdCardInfor', 'target' => 'id_card_info'],
                ],
                'success_rule' => 'error_code=0', 'billable_rule' => 'error_code=0',
                'business_code_path' => 'error_code', 'message_path' => 'reason',
            ]),
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $key = app(ApiKeyService::class)->create($user, '禾墨二要素 Key');

        $this->withHeaders([
            'Authorization' => 'Bearer '.$key['plaintext'], 'Idempotency-Key' => 'hemorn_two_factor_1',
        ])->postJson('/api/v1/hemorn/eys', [
            'realName' => '张三', 'cardNo' => '110101200109239570',
        ])->assertOk()
            ->assertJsonPath('data.realname', '张*')
            ->assertJsonPath('data.idcard', '110101***********')
            ->assertJsonPath('data.isok', false)
            ->assertJsonPath('data.id_card_info.province', '浙江省');

        $this->assertSame('0.900000', $wallet->fresh()->balance);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'key=35kj5jnlj53453kl5j43nj5'));
        $snapshot = DB::table('api_call_payloads')
            ->where('call_id', DB::table('api_call_logs')->where('idempotency_key', 'hemorn_two_factor_1')->value('id'))
            ->value('request_snapshot');
        $this->assertStringContainsString('110101200109239570', (string) $snapshot);
        $this->assertStringNotContainsString('***', (string) $snapshot);
    }

    public function test_generic_http_preserves_supplier_msg_when_error_envelope_differs(): void
    {
        Http::fake([
            'https://api.hemorn.com/*' => Http::response([
                'code' => 403,
                'msg' => '请求密钥KEY不正确！',
                'data' => null,
            ], 200),
        ]);
        [$user] = $this->createUserWithWallet('hemorn_invalid_key_user', '1.000000');
        $product = $this->createProduct('hemorn.invalid.key', 'balance_only', '0.100000', '/api/v1/hemorn/invalid-key');
        $provider = Provider::query()->create([
            'code' => 'hemorn_invalid_key', 'name' => '禾墨凭证错误测试', 'adapter' => 'generic_http',
            'base_url' => 'https://api.hemorn.com', 'default_content_type' => 'application/json',
            'status' => 'active', 'health_status' => 'healthy',
        ]);
        DB::table('api_product_providers')->insert([
            'product_id' => $product->id, 'provider_id' => $provider->id,
            'priority' => 1, 'cost_price' => '0.030000', 'timeout_ms' => 3000, 'retry_limit' => 0,
            'config' => json_encode([
                'adapter' => 'generic_http', 'upstream_method' => 'POST', 'upstream_path' => '/api/sfyz/eysjs',
                'response_mode' => 'mapped', 'success_rule' => 'error_code=0',
                'request_mappings' => [
                    ['source' => 'realName', 'target' => 'realName', 'location' => 'body'],
                    ['source' => 'cardNo', 'target' => 'cardNo', 'location' => 'body'],
                ],
                'business_code_path' => 'error_code', 'message_path' => 'reason',
            ]),
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $key = app(ApiKeyService::class)->create($user, '禾墨错误 Key');

        $this->withHeaders([
            'Authorization' => 'Bearer '.$key['plaintext'], 'Idempotency-Key' => 'hemorn_invalid_key_1',
        ])->postJson('/api/v1/hemorn/invalid-key', [
            'realName' => '张三', 'cardNo' => '110101200109239570',
        ])->assertStatus(422)
            ->assertJsonPath('code', '403')
            ->assertJsonPath('message', '请求密钥KEY不正确！');

        $this->assertDatabaseHas('api_call_logs', [
            'idempotency_key' => 'hemorn_invalid_key_1',
            'result_code' => '403',
            'error_message' => '请求密钥KEY不正确！',
            'status' => 'failed',
        ]);
    }

    public function test_balance_only_gateway_returns_payment_required_when_wallet_is_insufficient(): void
    {
        [$user] = $this->createUserWithWallet('insufficient_balance_user', '0.000000');
        $product = $this->createProduct('insufficient.balance', 'balance_only', '0.100000', '/api/v1/insufficient/balance');
        $this->attachMockProvider($product, '0.020000');
        $key = app(ApiKeyService::class)->create($user, '余额不足 Key');

        $this->withHeaders([
            'Authorization' => 'Bearer '.$key['plaintext'], 'Idempotency-Key' => 'insufficient_balance_1',
        ])->postJson('/api/v1/insufficient/balance', [])
            ->assertPaymentRequired()
            ->assertJsonPath('code', 'INSUFFICIENT_BALANCE')
            ->assertJsonPath('message', '余额不足，请先充值后再调用');
    }

    public function test_generic_http_adapter_rejects_private_upstream_even_when_route_was_inserted_directly(): void
    {
        [$user, $wallet] = $this->createUserWithWallet('ssrf_runtime_user', '1.000000');
        $product = $this->createProduct('ssrf.runtime', 'balance_only', '0.100000', '/api/v1/ssrf/runtime');
        $provider = Provider::query()->create([
            'code' => 'ssrf_runtime_provider', 'name' => '不安全上游', 'adapter' => 'generic_http',
            'base_url' => 'http://127.0.0.1:8080', 'status' => 'active', 'health_status' => 'healthy',
        ]);
        DB::table('api_product_providers')->insert([
            'product_id' => $product->id, 'provider_id' => $provider->id,
            'priority' => 1, 'cost_price' => '0.020000', 'timeout_ms' => 3000, 'retry_limit' => 0,
            'config' => json_encode(['adapter' => 'generic_http', 'method' => 'POST', 'path' => '/query']),
            'status' => 'active',
        ]);
        $key = app(ApiKeyService::class)->create($user, 'SSRF Key');

        $this->withHeaders([
            'Authorization' => 'Bearer '.$key['plaintext'], 'Idempotency-Key' => 'ssrf_runtime_call',
        ])->postJson('/api/v1/ssrf/runtime', ['value' => 'x'])
            ->assertStatus(422)->assertJsonPath('code', 'UPSTREAM_URL_INVALID');
        $this->assertSame('1.000000', $wallet->fresh()->balance);
    }

    public function test_gateway_rate_limit_is_scoped_to_api_key_and_product(): void
    {
        [$user] = $this->createUserWithWallet('rate_limit_user', '1.000000');
        $product = $this->createProduct('limited.query', 'balance_only', '0.030000', '/api/v1/limited/query');
        $this->attachMockProvider($product, '0.010000');
        $key = app(ApiKeyService::class)->create($user, '限流 Key');
        $limitKey = 'gateway:key:'.$key['key']->id.':product:'.$product->id;
        foreach (range(1, 300) as $attempt) {
            RateLimiter::hit($limitKey, 60);
        }

        $this->withHeaders([
            'Authorization' => 'Bearer '.$key['plaintext'], 'Idempotency-Key' => 'rate_limited_call_1',
        ])->postJson('/api/v1/limited/query', [])->assertStatus(429)->assertJsonPath('code', 'RATE_LIMITED');
        $this->assertDatabaseMissing('api_call_logs', ['idempotency_key' => 'rate_limited_call_1']);
    }

    public function test_half_open_provider_circuit_allows_the_probe_request(): void
    {
        [$user, $wallet] = $this->createUserWithWallet('half_open_user', '1.000000');
        $product = $this->createProduct('half.open.query', 'balance_only', '0.100000', '/api/v1/half/open');
        $this->attachMockProvider($product, '0.020000');
        $provider = Provider::query()->where('code', 'mock')->firstOrFail();
        Cache::put('apizes:circuit:provider:'.$provider->id.':open', 1, 60);
        $key = app(ApiKeyService::class)->create($user, '半开探针 Key');

        $this->withHeaders([
            'Authorization' => 'Bearer '.$key['plaintext'], 'Idempotency-Key' => 'half_open_call_1',
        ])->postJson('/api/v1/half/open', [])
            ->assertOk()->assertJsonPath('code', 'OK');

        $this->assertSame('0.900000', $wallet->fresh()->balance);
        $this->assertDatabaseHas('api_call_logs', [
            'idempotency_key' => 'half_open_call_1', 'status' => 'success', 'provider_id' => $provider->id,
        ]);
    }

    public function test_persisted_unhealthy_provider_still_allows_one_probe_when_redis_open_key_is_missing(): void
    {
        [$user, $wallet] = $this->createUserWithWallet('persisted_unhealthy_user', '1.000000');
        $product = $this->createProduct('persisted.unhealthy', 'balance_only', '0.100000', '/api/v1/persisted/unhealthy');
        $this->attachMockProvider($product, '0.020000');
        $provider = Provider::query()->where('code', 'mock')->firstOrFail();
        $provider->forceFill(['health_status' => 'unhealthy'])->save();
        Cache::forget('apizes:circuit:provider:'.$provider->id.':open');
        Cache::forget('apizes:circuit:provider:'.$provider->id.':open:probe');
        $key = app(ApiKeyService::class)->create($user, '持久熔断 Key');

        $this->withHeaders([
            'Authorization' => 'Bearer '.$key['plaintext'], 'Idempotency-Key' => 'persisted_unhealthy_call_1',
        ])->postJson('/api/v1/persisted/unhealthy', [])
            ->assertOk()->assertJsonPath('code', 'OK');

        $this->assertSame('healthy', $provider->fresh()->health_status);
        $this->assertSame('0.900000', $wallet->fresh()->balance);
    }

    public function test_idempotent_replay_bypasses_entry_rate_limits(): void
    {
        [$user, $wallet] = $this->createUserWithWallet('idempotent_rate_user', '1.000000');
        $product = $this->createProduct('idempotent.rate', 'balance_only', '0.100000', '/api/v1/idempotent/rate');
        $this->attachMockProvider($product, '0.020000');
        $key = app(ApiKeyService::class)->create($user, '幂等限流 Key');
        $headers = ['Authorization' => 'Bearer '.$key['plaintext'], 'Idempotency-Key' => 'idempotent_rate_call'];

        $this->withHeaders($headers)->postJson('/api/v1/idempotent/rate', ['value' => 'same'])->assertOk();
        foreach (range(1, (int) config('apizes.limits.api_key.max_attempts')) as $_attempt) {
            RateLimiter::hit('gateway:key:'.$key['key']->id, 60);
        }
        foreach (range(1, (int) config('apizes.limits.user.max_attempts')) as $_attempt) {
            RateLimiter::hit('gateway:user:'.$user->id, 60);
        }

        $this->withHeaders($headers)->postJson('/api/v1/idempotent/rate', ['value' => 'same'])
            ->assertOk()->assertJsonPath('meta.idempotent_replay', true);
        $this->assertSame('0.900000', $wallet->fresh()->balance);
    }

    public function test_idempotency_key_length_is_rejected_before_billing(): void
    {
        [$user, $wallet] = $this->createUserWithWallet('long_idempotency_user', '1.000000');
        $product = $this->createProduct('long.idempotency', 'balance_only', '0.100000', '/api/v1/long/idempotency');
        $this->attachMockProvider($product, '0.020000');
        $key = app(ApiKeyService::class)->create($user, '长幂等 Key');

        $this->withHeaders([
            'Authorization' => 'Bearer '.$key['plaintext'],
            'Idempotency-Key' => str_repeat('x', 97),
        ])->postJson('/api/v1/long/idempotency', [])
            ->assertStatus(422)->assertJsonPath('code', 'REQUEST_INVALID');

        $this->assertSame('1.000000', $wallet->fresh()->balance);
        $this->assertDatabaseMissing('api_call_logs', ['product_id' => $product->id]);
    }

    public function test_channel_user_uses_effective_channel_price_and_skips_retail_commission(): void
    {
        [$referrer] = $this->createUserWithWallet('channel_referrer', '0.000000');
        [$user, $wallet] = $this->createUserWithWallet('channel_consumer', '1.000000');
        $user->roles()->attach(Role::query()->where('code', 'channel')->value('id'));
        DB::table('user_referrals')->insert([
            'referrer_user_id' => $referrer->id, 'referred_user_id' => $user->id,
            'level' => 1, 'status' => 'active', 'bound_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $product = $this->createProduct('channel.price', 'balance_only', '0.100000', '/api/v1/channel/price');
        ApiProductPrice::query()->create([
            'product_id' => $product->id, 'customer_type' => 'channel', 'unit_price' => '0.060000',
            'effective_from' => now()->subMinute(), 'status' => 'active',
        ]);
        $this->attachMockProvider($product, '0.010000');
        $key = app(ApiKeyService::class)->create($user, '渠道 Key');

        $this->withHeaders([
            'Authorization' => 'Bearer '.$key['plaintext'], 'Idempotency-Key' => 'channel_price_1',
        ])->postJson('/api/v1/channel/price', [])
            ->assertOk()->assertJsonPath('meta.customer_type', 'channel')
            ->assertJsonPath('meta.selling_amount', '0.060000');

        $this->assertSame('0.940000', $wallet->fresh()->balance);
        $this->assertDatabaseMissing('commission_ledger', ['source_user_id' => $user->id]);
        $this->assertDatabaseHas('api_call_logs', [
            'idempotency_key' => 'channel_price_1', 'customer_type' => 'channel', 'selling_amount' => '0.060000',
        ]);
    }

    public function test_package_consumption_allocates_exact_paid_amount_on_terminal_unit(): void
    {
        [$user] = $this->createUserWithWallet('tail_package_user', '1.000000');
        $product = $this->createProduct('tail.package', 'package_only', '0.500000', '/api/v1/tail/package');
        $this->attachMockProvider($product, '0.010000');
        $package = ApiPackage::query()->create([
            'code' => 'TAIL3', 'product_id' => $product->id, 'name' => '尾差测试',
            'sale_price' => '1.000000', 'total_units' => 3, 'validity_days' => 30, 'status' => 'active',
        ]);
        $order = app(PackageOrderService::class)->purchaseWithWallet($user, $package, 1, 'tail_buy');
        $key = app(ApiKeyService::class)->create($user, '尾差 Key');

        foreach (range(1, 3) as $attempt) {
            $this->withHeaders([
                'Authorization' => 'Bearer '.$key['plaintext'], 'Idempotency-Key' => 'tail_call_'.$attempt,
        ])->postJson('/api/v1/tail/package', [])->assertOk();
        }

        $this->assertSame('1.000000', (string) DB::table('package_quota_ledger')->where('order_id', $order->id)->where('entry_type', 'consume')->sum('allocated_revenue'));
        $this->assertSame('0.000000', (string) DB::table('package_quota_ledger')->where('order_id', $order->id)->where('entry_type', 'consume')->sum('allocated_payment_fee'));
        $this->assertDatabaseHas('user_packages', ['order_id' => $order->id, 'available_units' => 0, 'consumed_units' => 3, 'status' => 'exhausted']);
    }

    public function test_retryable_upstream_failure_fails_over_to_next_priority_provider(): void
    {
        Http::fake([
            'https://first.example.com/query' => Http::response(['code' => 'E500', 'message' => '暂时不可用'], 500),
            'https://second.example.com/query' => Http::response(['code' => '0', 'request_id' => 'second-req', 'data' => ['ok' => true]], 200),
        ]);
        [$user, $wallet] = $this->createUserWithWallet('failover_user', '1.000000');
        $product = $this->createProduct('failover.query', 'balance_only', '0.100000', '/api/v1/failover/query');
        $first = Provider::query()->create(['code' => 'first_http', 'name' => '第一上游', 'base_url' => 'https://first.example.com', 'status' => 'active', 'health_status' => 'healthy']);
        $second = Provider::query()->create(['code' => 'second_http', 'name' => '第二上游', 'base_url' => 'https://second.example.com', 'status' => 'active', 'health_status' => 'healthy']);
        foreach ([[$first, 1, '/query'], [$second, 2, '/query']] as [$provider, $priority, $path]) {
            DB::table('api_product_providers')->insert([
                'product_id' => $product->id, 'provider_id' => $provider->id, 'priority' => $priority,
                'cost_price' => '0.020000', 'timeout_ms' => 1000, 'retry_limit' => 0,
                'config' => json_encode(['adapter' => 'generic_http', 'method' => 'POST', 'path' => $path, 'response_code_field' => 'code', 'response_success_value' => '0', 'response_data_field' => 'data', 'provider_request_id_field' => 'request_id']),
                'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $key = app(ApiKeyService::class)->create($user, 'Failover Key');

        $this->withHeaders(['Authorization' => 'Bearer '.$key['plaintext'], 'Idempotency-Key' => 'failover_1'])
            ->postJson('/api/v1/failover/query', ['q' => 'ok'])
            ->assertOk()->assertJsonPath('data.ok', true);

        $this->assertDatabaseHas('api_call_logs', ['idempotency_key' => 'failover_1', 'provider_id' => $second->id, 'status' => 'success']);
        $this->assertSame('0.900000', $wallet->fresh()->balance);
        Http::assertSentCount(2);
    }

    public function test_unknown_balance_result_keeps_wallet_frozen_until_reconciliation(): void
    {
        [$user, $wallet] = $this->createUserWithWallet('unknown_balance_user', '1.000000');
        $product = $this->createProduct('unknown.balance', 'balance_only', '0.100000', '/api/v1/unknown/balance');
        $this->attachMockProvider($product, '0.020000');
        $key = app(ApiKeyService::class)->create($user, 'Unknown Balance Key');

        $this->withHeaders(['Authorization' => 'Bearer '.$key['plaintext'], 'Idempotency-Key' => 'unknown_balance_1'])
            ->postJson('/api/v1/unknown/balance', ['scenario' => 'timeout'])
            ->assertStatus(504)->assertJsonPath('code', 'UPSTREAM_TIMEOUT');
        $this->assertSame('0.100000', $wallet->fresh()->frozen_balance);
        $this->assertSame('1.000000', $wallet->fresh()->balance);

        $this->artisan('apizes:reconcile-pending', ['--minutes' => 0])->assertExitCode(0);
        $this->assertSame('0.000000', $wallet->fresh()->frozen_balance);
    }

    public function test_unknown_generic_upstream_is_left_pending_for_manual_reconciliation(): void
    {
        [$user, $wallet] = $this->createUserWithWallet('unknown_generic_user', '1.000000');
        $product = $this->createProduct('unknown.generic', 'balance_only', '0.100000', '/api/v1/unknown/generic');
        $provider = Provider::query()->create([
            'code' => 'unknown_generic_provider', 'name' => '未知结果通用供应商',
            'adapter' => 'generic_http', 'base_url' => 'https://upstream.example.com',
            'status' => 'active', 'health_status' => 'healthy',
        ]);
        DB::table('api_product_providers')->insert([
            'product_id' => $product->id, 'provider_id' => $provider->id, 'priority' => 1,
            'cost_price' => '0.020000', 'timeout_ms' => 5000, 'retry_limit' => 0, 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $key = app(ApiKeyService::class)->create($user, 'Unknown Generic Key');

        Http::fake(['https://upstream.example.com/*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('timed out')]);
        $this->withHeaders(['Authorization' => 'Bearer '.$key['plaintext'], 'Idempotency-Key' => 'unknown_generic_1'])
            ->postJson('/api/v1/unknown/generic', ['scenario' => 'timeout'])
            ->assertStatus(504)->assertJsonPath('code', 'UPSTREAM_TIMEOUT');

        $this->artisan('apizes:reconcile-pending', ['--minutes' => 0])->assertExitCode(0);
        $this->assertDatabaseHas('api_call_logs', [
            'idempotency_key' => 'unknown_generic_1', 'status' => 'pending', 'result_code' => 'UPSTREAM_TIMEOUT',
        ]);
        $this->assertSame('0.100000', $wallet->fresh()->frozen_balance);
    }

    public function test_visual_route_applies_request_response_credentials_and_billable_rules(): void
    {
        Http::fake([
            'https://visual.example.com/v2/verify' => Http::response([
                'status' => 'ok',
                'orderNo' => 'VISUAL-001',
                'result' => ['matched' => true],
                'billable' => false,
            ]),
        ]);
        [$user, $wallet] = $this->createUserWithWallet('visual_gateway_user', '1.000000');
        $product = $this->createProduct('visual.gateway', 'balance_only', '0.100000', '/api/v1/visual/gateway');
        $provider = Provider::query()->create([
            'code' => 'visual_supplier', 'name' => '可视化供应商', 'adapter' => 'generic_http',
            'base_url' => 'https://visual.example.com', 'default_content_type' => 'application/json',
            'default_headers' => ['X-Source' => 'visual'], 'status' => 'active', 'health_status' => 'healthy',
        ]);
        $credential = \App\Models\ProviderCredential::query()->create([
            'provider_id' => $provider->id, 'name' => '视觉凭证', 'status' => 'active',
            'credentials_encrypted' => ['ciphertext' => \Illuminate\Support\Facades\Crypt::encryptString(json_encode(['api_key' => 'secret-123'])), 'keys' => ['api_key']],
        ]);
        DB::table('api_product_providers')->insert([
            'product_id' => $product->id, 'provider_id' => $provider->id, 'credential_id' => $credential->id,
            'priority' => 1, 'cost_price' => '0.020000', 'timeout_ms' => 1000, 'retry_limit' => 0,
            'config' => json_encode([
                'adapter' => 'generic_http', 'upstream_method' => 'POST', 'upstream_path' => '/v2/verify',
                'response_mode' => 'mapped',
                'request_mappings' => [
                    ['source' => 'mobile', 'target' => 'phone', 'location' => 'body'],
                ],
                'credential_mappings' => [
                    ['credential_key' => 'api_key', 'target' => 'key', 'location' => 'header'],
                ],
                'response_mappings' => [
                    ['source_path' => 'result.matched', 'target' => 'matched'],
                ],
                'success_rule' => 'status=ok', 'billable_rule' => 'billable=true',
                'provider_order_path' => 'orderNo', 'business_code_path' => 'status', 'message_path' => 'message',
            ]),
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $key = app(ApiKeyService::class)->create($user, '可视化 Key');

        $this->withHeaders([
            'Authorization' => 'Bearer '.$key['plaintext'], 'Idempotency-Key' => 'visual_call_1',
        ])->postJson('/api/v1/visual/gateway', ['mobile' => '13800138000'])
            ->assertOk()->assertJsonPath('data.matched', true)
            ->assertJsonPath('meta.selling_amount', '0.000000');

        $wallet->refresh();
        $this->assertSame('1.000000', $wallet->balance);
        $this->assertDatabaseHas('api_call_logs', [
            'idempotency_key' => 'visual_call_1', 'provider_request_id' => 'VISUAL-001',
            'status' => 'success', 'selling_amount' => '0.000000', 'provider_cost' => '0.020000',
        ]);
        $this->assertDatabaseMissing('wallet_ledger', ['idempotency_key' => 'gateway:'.$key['key']->id.':visual_call_1:commit']);
        Http::assertSent(fn ($request) => $request->url() === 'https://visual.example.com/v2/verify');
        Http::assertSent(fn ($request) => in_array('visual', (array) $request->header('X-Source'), true));
        Http::assertSent(fn ($request) => in_array('secret-123', (array) $request->header('key'), true));
        Http::assertSent(fn ($request) => $request['phone'] === '13800138000' && ! isset($request['mobile']));
    }

    public function test_non_billable_balance_result_releases_the_reserved_wallet_amount(): void
    {
        Http::fake([
            'https://nonbillable.example.com/query' => Http::response([
                'code' => '0', 'data' => ['matched' => false], 'billable' => false,
            ]),
        ]);
        [$user, $wallet] = $this->createUserWithWallet('nonbillable_balance_user', '1.000000');
        $product = $this->createProduct('nonbillable.balance', 'balance_only', '0.100000', '/api/v1/nonbillable/balance');
        $provider = Provider::query()->create([
            'code' => 'nonbillable_http', 'name' => '不可计费上游', 'adapter' => 'generic_http',
            'base_url' => 'https://nonbillable.example.com', 'default_content_type' => 'application/json',
            'status' => 'active', 'health_status' => 'healthy',
        ]);
        DB::table('api_product_providers')->insert([
            'product_id' => $product->id, 'provider_id' => $provider->id,
            'priority' => 1, 'cost_price' => '0.020000', 'timeout_ms' => 1000, 'retry_limit' => 0,
            'config' => json_encode([
                'adapter' => 'generic_http', 'method' => 'POST', 'path' => '/query',
                'response_code_field' => 'code', 'response_success_value' => '0',
                'response_data_field' => 'data', 'billable_rule' => 'billable=true',
            ]),
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $key = app(ApiKeyService::class)->create($user, '不可计费 Key');

        $this->withHeaders([
            'Authorization' => 'Bearer '.$key['plaintext'], 'Idempotency-Key' => 'nonbillable_balance_1',
        ])->postJson('/api/v1/nonbillable/balance', ['value' => 'test'])
            ->assertOk()->assertJsonPath('meta.selling_amount', '0.000000');

        $wallet->refresh();
        $this->assertSame('1.000000', $wallet->balance);
        $this->assertSame('0.000000', $wallet->frozen_balance);
        $this->assertDatabaseHas('wallet_ledger', [
            'idempotency_key' => 'gateway:'.$key['key']->id.':nonbillable_balance_1:release',
            'entry_type' => 'release',
        ]);
    }

    public function test_idempotency_reuse_with_different_payload_is_rejected_before_rate_limit_or_billing(): void
    {
        [$user, $wallet] = $this->createUserWithWallet('duplicate_payload_user', '1.000000');
        $product = $this->createProduct('duplicate.payload', 'balance_only', '0.100000', '/api/v1/duplicate/payload');
        $this->attachMockProvider($product, '0.020000');
        $key = app(ApiKeyService::class)->create($user, '重复 Key');
        $headers = ['Authorization' => 'Bearer '.$key['plaintext'], 'Idempotency-Key' => 'duplicate_payload_1'];
        $this->withHeaders($headers)->postJson('/api/v1/duplicate/payload', ['value' => 'one'])->assertOk();
        $this->withHeaders($headers)->postJson('/api/v1/duplicate/payload', ['value' => 'two'])
            ->assertStatus(409)->assertJsonPath('code', 'REQUEST_DUPLICATED');
        $this->assertSame('0.900000', $wallet->fresh()->balance);
        $this->assertSame(1, DB::table('api_call_logs')->where('idempotency_key', 'duplicate_payload_1')->count());
    }

    public function test_product_http_method_and_request_schema_are_enforced_at_gateway(): void
    {
        [$user, $wallet] = $this->createUserWithWallet('schema_gateway_user', '1.000000');
        $product = $this->createProduct('schema.gateway', 'balance_only', '0.100000', '/api/v1/schema/gateway');
        $product->forceFill([
            'http_method' => 'GET',
            'request_schema' => ['type' => 'object', 'required' => ['tracking_no'], 'properties' => [
                'tracking_no' => ['type' => 'string', 'minLength' => 5],
            ]],
        ])->save();
        $this->attachMockProvider($product, '0.020000');
        $key = app(ApiKeyService::class)->create($user, 'Schema Key');
        $headers = ['Authorization' => 'Bearer '.$key['plaintext'], 'Idempotency-Key' => 'schema_method_1'];
        $this->withHeaders($headers)->postJson('/api/v1/schema/gateway', ['tracking_no' => '12345'])
            ->assertStatus(405)->assertJsonPath('code', 'REQUEST_INVALID');
        $this->withHeaders(['Authorization' => 'Bearer '.$key['plaintext'], 'Idempotency-Key' => 'schema_invalid_1'])
            ->getJson('/api/v1/schema/gateway?tracking_no=12')
            ->assertStatus(422)->assertJsonPath('code', 'REQUEST_INVALID');
        $this->assertSame('1.000000', $wallet->fresh()->balance);
        $this->assertDatabaseMissing('api_call_logs', ['idempotency_key' => 'schema_method_1']);
    }

    public function test_get_upstream_mapping_moves_default_body_values_to_query_string(): void
    {
        Http::fake([
            'https://get.example.com/query*' => Http::response([
                'code' => '0', 'data' => ['ok' => true],
            ]),
        ]);
        [$user, $wallet] = $this->createUserWithWallet('get_mapping_user', '1.000000');
        $product = $this->createProduct('get.mapping', 'balance_only', '0.100000', '/api/v1/get/mapping');
        $product->forceFill(['http_method' => 'GET'])->save();
        $provider = Provider::query()->create([
            'code' => 'get_mapping_provider', 'name' => 'GET 映射供应商', 'adapter' => 'generic_http',
            'base_url' => 'https://get.example.com', 'default_content_type' => 'application/json',
            'status' => 'active', 'health_status' => 'healthy',
        ]);
        DB::table('api_product_providers')->insert([
            'product_id' => $product->id, 'provider_id' => $provider->id, 'priority' => 1,
            'cost_price' => '0.020000', 'timeout_ms' => 1000, 'retry_limit' => 0,
            'config' => json_encode([
                'adapter' => 'generic_http', 'upstream_method' => 'GET', 'upstream_path' => '/query',
                'response_mode' => 'raw', 'request_mappings' => [
                    ['source' => 'tracking_no', 'target' => 'trackingNo', 'location' => 'body'],
                ],
                'success_rule' => 'code=0', 'business_code_path' => 'code',
            ]),
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $key = app(ApiKeyService::class)->create($user, 'GET 映射 Key');

        $this->withHeaders([
            'Authorization' => 'Bearer '.$key['plaintext'], 'Idempotency-Key' => 'get_mapping_1',
        ])->getJson('/api/v1/get/mapping?tracking_no=SF12345')->assertOk();

        Http::assertSent(fn ($request) => $request->url() === 'https://get.example.com/query?trackingNo=SF12345');
        $this->assertSame('0.900000', $wallet->fresh()->balance);
    }

    public function test_console_debug_uses_owned_active_scoped_key_and_real_gateway_billing(): void
    {
        [$user, $wallet] = $this->createUserWithWallet('debug_console_user', '1.000000');
        [$otherUser] = $this->createUserWithWallet('debug_console_other', '1.000000');
        $product = $this->createProduct('debug.console', 'balance_only', '0.100000', '/api/v1/debug/console');
        $otherProduct = $this->createProduct('debug.other', 'balance_only', '0.100000', '/api/v1/debug/other');
        $this->attachMockProvider($product, '0.020000');
        $foreignKey = app(ApiKeyService::class)->create($otherUser, '其他账户密钥');
        $expiredKey = app(ApiKeyService::class)->create($user, '过期密钥');
        $expiredKey['key']->forceFill(['expires_at' => now()->subMinute()])->save();
        $scopedKey = app(ApiKeyService::class)->create($user, '限定密钥', null, [$otherProduct->code]);
        $validKey = app(ApiKeyService::class)->create($user, '调试密钥', null, [$product->code]);

        $this->actingAs($user, 'sanctum')->postJson("/api/console/v1/products/{$product->id}/debug", [
            'api_key_id' => $foreignKey['key']->id,
            'payload' => ['value' => 'test'],
        ])->assertUnprocessable();
        $this->actingAs($user, 'sanctum')->postJson("/api/console/v1/products/{$product->id}/debug", [
            'api_key_id' => $expiredKey['key']->id,
            'payload' => ['value' => 'test'],
        ])->assertUnprocessable()->assertJsonPath('code', 'DEBUG_API_KEY_UNAVAILABLE');
        $this->actingAs($user, 'sanctum')->postJson("/api/console/v1/products/{$product->id}/debug", [
            'api_key_id' => $scopedKey['key']->id,
            'payload' => ['value' => 'test'],
        ])->assertForbidden()->assertJsonPath('code', 'AUTH_FORBIDDEN');

        $response = $this->actingAs($user, 'sanctum')->postJson("/api/console/v1/products/{$product->id}/debug", [
            'api_key_id' => $validKey['key']->id,
            'payload' => ['value' => 'test'],
        ])->assertOk()
            ->assertJsonPath('data.status', 'success')
            ->assertJsonPath('data.billing_source', 'balance')
            ->assertJsonPath('data.selling_amount', '0.100000')
            ->assertJsonStructure(['data' => ['request_id', 'latency_ms', 'created_at', 'idempotency_key']]);

        $this->assertStringStartsWith('debug_', $response->json('data.idempotency_key'));
        $this->assertSame('0.900000', $wallet->fresh()->balance);
        $this->assertDatabaseHas('api_call_logs', [
            'request_id' => $response->json('data.request_id'),
            'user_id' => $user->id,
            'product_id' => $product->id,
            'selling_amount' => '0.100000',
        ]);
    }

    public function test_console_debug_exposes_actionable_upstream_error_instead_of_generic_unavailable(): void
    {
        Http::fake([
            'https://api.hemorn.com/*' => Http::response([
                'code' => 403,
                'msg' => '请求密钥KEY不正确！',
                'data' => null,
            ], 200),
        ]);
        [$user] = $this->createUserWithWallet('debug_upstream_error_user', '1.000000');
        $product = $this->createProduct('debug.upstream.error', 'balance_only', '0.100000', '/api/v1/debug/upstream-error');
        $provider = Provider::query()->create([
            'code' => 'debug_upstream_error', 'name' => '禾墨错误调试', 'adapter' => 'generic_http',
            'base_url' => 'https://api.hemorn.com', 'default_content_type' => 'application/json',
            'status' => 'active', 'health_status' => 'healthy',
        ]);
        DB::table('api_product_providers')->insert([
            'product_id' => $product->id, 'provider_id' => $provider->id,
            'priority' => 1, 'cost_price' => '0.030000', 'timeout_ms' => 3000, 'retry_limit' => 0,
            'config' => json_encode([
                'adapter' => 'generic_http', 'upstream_method' => 'POST', 'upstream_path' => '/api/sfyz/eysjs',
                'response_mode' => 'mapped', 'success_rule' => 'error_code=0',
                'request_mappings' => [
                    ['source' => 'realName', 'target' => 'realName', 'location' => 'body'],
                    ['source' => 'cardNo', 'target' => 'cardNo', 'location' => 'body'],
                ],
                'business_code_path' => 'error_code', 'message_path' => 'reason',
            ]),
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $key = app(ApiKeyService::class)->create($user, '调试错误密钥');

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/console/v1/products/{$product->id}/debug", [
                'api_key_id' => $key['key']->id,
                'payload' => ['realName' => '张三', 'cardNo' => '110101200109239570'],
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', '403')
            ->assertJsonPath('message', '请求密钥KEY不正确！')
            ->assertJsonPath('meta.debug_result.result_code', '403')
            ->assertJsonPath('meta.debug_result.error_message', '请求密钥KEY不正确！');
    }

    public function test_console_debug_for_package_only_product_never_falls_back_to_balance(): void
    {
        [$user, $wallet] = $this->createUserWithWallet('debug_package_only_user', '10.000000');
        $product = $this->createProduct(
            'debug.package.only',
            'package_only',
            '0.100000',
            '/api/v1/debug/package-only'
        );
        $this->attachMockProvider($product, '0.020000');
        $key = app(ApiKeyService::class)->create($user, '仅套餐调试密钥', null, [$product->code]);

        $this->actingAs($user, 'sanctum')->postJson("/api/console/v1/products/{$product->id}/debug", [
            'api_key_id' => $key['key']->id,
            'payload' => ['value' => 'test'],
        ])->assertPaymentRequired()->assertJsonPath('code', 'PACKAGE_QUOTA_INSUFFICIENT');

        $this->assertSame('10.000000', $wallet->fresh()->balance);
    }

    public function test_console_debug_history_is_user_product_scoped_bounded_and_newest_first(): void
    {
        [$user] = $this->createUserWithWallet('debug_history_user', '1.000000');
        [$otherUser] = $this->createUserWithWallet('debug_history_other', '1.000000');
        $product = $this->createProduct('debug.history', 'balance_only', '0.100000', '/api/v1/debug/history');
        $otherProduct = $this->createProduct('debug.history.other', 'balance_only', '0.100000', '/api/v1/debug/history-other');
        $key = app(ApiKeyService::class)->create($user, '历史密钥')['key'];

        foreach (range(0, 24) as $index) {
            ApiCallLog::query()->create([
                'request_id' => 'req_debug_history_'.$index,
                'idempotency_key' => 'debug_history_'.$index,
                'request_fingerprint' => hash('sha256', (string) $index),
                'user_id' => $user->id,
                'api_key_id' => $key->id,
                'product_id' => $product->id,
                'customer_type' => 'retail',
                'billing_source' => 'balance',
                'http_status' => 200,
                'result_code' => 'OK',
                'status' => 'success',
                'selling_amount' => '0.100000',
                'provider_cost' => '0.020000',
                'payment_fee' => '0.000000',
                'platform_profit' => '0.080000',
                'refund_amount' => '0.000000',
                'latency_ms' => 10 + $index,
                'details_status' => 'hot',
                'created_at' => now()->addSeconds($index),
                'updated_at' => now()->addSeconds($index),
            ]);
        }
        foreach ([
            ['request_id' => 'req_normal_call', 'idempotency_key' => 'normal_call', 'user_id' => $user->id, 'product_id' => $product->id],
            ['request_id' => 'req_other_product', 'idempotency_key' => 'debug_other_product', 'user_id' => $user->id, 'product_id' => $otherProduct->id],
            ['request_id' => 'req_other_user', 'idempotency_key' => 'debug_other_user', 'user_id' => $otherUser->id, 'product_id' => $product->id],
        ] as $extra) {
            ApiCallLog::query()->create($extra + [
                'api_key_id' => null,
                'customer_type' => 'retail',
                'billing_source' => 'balance',
                'http_status' => 200,
                'result_code' => 'OK',
                'status' => 'success',
                'selling_amount' => '0.000000',
                'provider_cost' => '0.000000',
                'payment_fee' => '0.000000',
                'platform_profit' => '0.000000',
                'refund_amount' => '0.000000',
                'details_status' => 'none',
            ]);
        }

        $response = $this->actingAs($user, 'sanctum')
            ->getJson("/api/console/v1/products/{$product->id}/debug-history")
            ->assertOk()->assertJsonCount(20, 'data');

        $this->assertSame('req_debug_history_24', $response->json('data.0.request_id'));
        $requestIds = collect($response->json('data'))->pluck('request_id');
        $this->assertFalse($requestIds->contains('req_normal_call'));
        $this->assertFalse($requestIds->contains('req_other_product'));
        $this->assertFalse($requestIds->contains('req_other_user'));
        $response->assertJsonStructure(['data' => [['request_id', 'result_code', 'status', 'billing_source', 'selling_amount', 'latency_ms', 'created_at']]]);
    }

    private function createUserWithWallet(string $username, string $balance): array
    {
        $user = User::query()->create([
            'username' => $username, 'email' => $username.'@example.com',
            'password' => Hash::make('Secret123!'), 'referral_code' => strtoupper($username), 'status' => 'active',
        ]);
        $wallet = Wallet::query()->create([
            'user_id' => $user->id, 'balance' => $balance, 'frozen_balance' => 0, 'currency' => 'CNY', 'status' => 'active',
        ]);
        return [$user, $wallet];
    }

    private function createProduct(string $code, string $mode, string $price, string $endpoint): ApiProduct
    {
        return ApiProduct::query()->create([
            'code' => $code, 'name' => $code, 'version' => 'v1', 'endpoint' => $endpoint,
            'default_retail_price' => $price, 'billing_mode' => $mode, 'status' => 'active',
        ]);
    }

    private function attachMockProvider(ApiProduct $product, string $cost): void
    {
        $provider = Provider::query()->firstOrCreate(
            ['code' => 'mock'], ['name' => 'Mock 上游', 'base_url' => null, 'status' => 'active', 'health_status' => 'healthy']
        );
        DB::table('api_product_providers')->insert([
            'product_id' => $product->id, 'provider_id' => $provider->id,
            'priority' => 1, 'cost_price' => $cost, 'timeout_ms' => 1000,
            'retry_limit' => 0, 'config' => json_encode(['adapter' => 'mock']), 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
