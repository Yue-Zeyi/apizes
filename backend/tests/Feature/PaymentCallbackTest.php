<?php

namespace Tests\Feature;

use App\Models\ApiPackage;
use App\Models\ApiProduct;
use App\Models\Role;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class PaymentCallbackTest extends PlatformTestCase
{
    public function test_signed_package_callback_is_idempotent_and_rejects_amount_tampering(): void
    {
        config(['apizes.payments.callback_secret' => 'callback-secret']);
        $user = $this->createUser('callback_package');
        $product = $this->createProduct('callback.package');
        $package = ApiPackage::query()->create([
            'code' => 'CALLBACK100', 'product_id' => $product->id, 'name' => '回调套餐',
            'sale_price' => '2.000000', 'total_units' => 100, 'validity_days' => 30, 'status' => 'active',
        ]);
        $order = $this->actingAs($user, 'sanctum')->withHeaders(['Idempotency-Key' => 'callback-package-order'])
            ->postJson('/api/console/v1/package-orders/external', [
                'package_id' => $package->id, 'quantity' => 1, 'payment_method' => 'alipay',
            ])->assertCreated()->json('data');

        $timestamp = now()->timestamp;
        $payload = [
            'type' => 'package', 'order_no' => $order['order_no'], 'external_trade_no' => 'ALI_CALLBACK_1',
            'amount' => '2.000000', 'payment_fee' => '0.010000', 'timestamp' => $timestamp,
        ];
        $payload['signature'] = $this->signature('alipay', $payload);
        $this->postJson('/api/payment/callback/alipay', $payload)
            ->assertOk()->assertJsonPath('data.status', 'paid');
        $this->postJson('/api/payment/callback/alipay', $payload)
            ->assertOk()->assertJsonPath('data.status', 'paid');
        $this->assertDatabaseCount('user_packages', 1);

        $payload['amount'] = '3.000000';
        $payload['signature'] = $this->signature('alipay', $payload);
        $this->postJson('/api/payment/callback/alipay', $payload)
            ->assertStatus(422)->assertJsonPath('code', 'PAYMENT_CALLBACK_MISMATCH');
    }

    public function test_signed_recharge_callback_credits_wallet_once(): void
    {
        config(['apizes.payments.callback_secret' => 'callback-secret']);
        $user = $this->createUser('callback_recharge');
        $order = $this->actingAs($user, 'sanctum')->withHeaders(['Idempotency-Key' => 'callback-recharge-order'])
            ->postJson('/api/console/v1/recharges/external', [
                'amount' => '12.500000', 'payment_method' => 'wechat',
            ])->assertCreated()->json('data');
        $timestamp = now()->timestamp;
        $payload = [
            'type' => 'recharge', 'order_no' => $order['order_no'], 'external_trade_no' => 'WX_CALLBACK_1',
            'amount' => '12.500000', 'payment_fee' => '0.020000', 'timestamp' => $timestamp,
        ];
        $payload['signature'] = $this->signature('wechat', $payload);
        $this->postJson('/api/payment/callback/wechat', $payload)->assertOk()->assertJsonPath('data.status', 'paid');
        $this->postJson('/api/payment/callback/wechat', $payload)->assertOk()->assertJsonPath('data.status', 'paid');
        $this->assertSame('12.500000', Wallet::query()->where('user_id', $user->id)->value('balance'));
        $this->assertDatabaseCount('wallet_ledger', 1);
    }

    public function test_invalid_callback_signature_and_stale_timestamp_are_rejected(): void
    {
        config(['apizes.payments.callback_secret' => 'callback-secret']);
        $payload = [
            'type' => 'recharge', 'order_no' => 'RO_UNKNOWN', 'external_trade_no' => 'WX_BAD',
            'amount' => '1.000000', 'payment_fee' => '0.000000', 'timestamp' => now()->subHour()->timestamp,
            'signature' => 'invalid',
        ];
        $this->postJson('/api/payment/callback/wechat', $payload)
            ->assertUnauthorized()->assertJsonPath('code', 'PAYMENT_SIGNATURE_INVALID');
    }

    public function test_runtime_config_command_fails_closed_for_production(): void
    {
        config([
            'app.debug' => true, 'app.url' => 'http://example.test', 'app.key' => '',
            'apizes.payments.demo_enabled' => true, 'apizes.providers.mock_enabled' => true,
            'apizes.payments.callback_secret' => '',
        ]);
        $this->artisan('apizes:check-config', ['--environment' => 'production'])->assertExitCode(1);

        config([
            'app.debug' => false, 'app.url' => 'https://example.test', 'app.key' => 'base64:configured',
            'apizes.payments.demo_enabled' => false, 'apizes.providers.mock_enabled' => false,
            'apizes.demo_seed_enabled' => false,
            'apizes.payments.enabled' => false,
            'apizes.payments.bridge_enabled' => false,
            'apizes.payments.callback_secret' => 'secret',
            'session.driver' => 'database',
            'session.encrypt' => true,
            'session.secure' => true,
            'session.http_only' => true,
            'cors.allowed_origins' => ['https://console.example.test'],
            'cors.supports_credentials' => true,
            'sanctum.stateful' => ['console.example.test'],
            'cache.default' => 'redis',
            'queue.default' => 'redis',
            'apizes.health.heartbeat_enabled' => true,
            'apizes.health.heartbeat_fresh_seconds' => 180,
            'apizes.health.heartbeat_ttl_seconds' => 900,
            'apizes.security.password.min_length' => 12,
        ]);
        $this->artisan('apizes:check-config', ['--environment' => 'production'])->assertSuccessful();
    }

    public function test_runtime_config_command_requires_redis_background_runtime_and_valid_heartbeat_window(): void
    {
        config([
            'app.debug' => false,
            'app.url' => 'https://api.example.com',
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'apizes.payments.demo_enabled' => false,
            'apizes.providers.mock_enabled' => false,
            'apizes.demo_seed_enabled' => false,
            'apizes.payments.callback_secret' => 'production-callback-secret',
            'session.driver' => 'database',
            'session.encrypt' => true,
            'session.secure' => true,
            'session.http_only' => true,
            'cors.allowed_origins' => ['https://console.example.com'],
            'cors.supports_credentials' => true,
            'sanctum.stateful' => ['console.example.com'],
            'cache.default' => 'file',
            'queue.default' => 'sync',
            'apizes.health.heartbeat_enabled' => false,
            'apizes.health.heartbeat_fresh_seconds' => 30,
            'apizes.health.heartbeat_ttl_seconds' => 30,
        ]);

        $this->artisan('apizes:check-config', ['--environment' => 'production'])
            ->expectsOutputToContain('CACHE_STORE must be redis in production.')
            ->expectsOutputToContain('QUEUE_CONNECTION must be redis in production.')
            ->expectsOutputToContain('APIZES_RUNTIME_HEARTBEAT_ENABLED must be true in production.')
            ->expectsOutputToContain('APIZES_RUNTIME_HEARTBEAT_FRESH_SECONDS must be between 60 and 600 in production.')
            ->expectsOutputToContain('APIZES_RUNTIME_HEARTBEAT_TTL_SECONDS must be greater than the freshness window in production.')
            ->assertFailed();
    }

    public function test_runtime_config_command_requires_strong_passwords_in_production(): void
    {
        config([
            'app.debug' => false,
            'app.url' => 'https://api.example.com',
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'apizes.payments.demo_enabled' => false,
            'apizes.providers.mock_enabled' => false,
            'apizes.demo_seed_enabled' => false,
            'apizes.payments.callback_secret' => 'production-callback-secret',
            'apizes.security.password.min_length' => 8,
            'apizes.security.password.max_length' => 128,
            'session.driver' => 'database',
            'session.encrypt' => true,
            'session.secure' => true,
            'session.http_only' => true,
            'cors.allowed_origins' => ['https://console.example.com'],
            'cors.supports_credentials' => true,
            'sanctum.stateful' => ['console.example.com'],
            'cache.default' => 'redis',
            'queue.default' => 'redis',
            'apizes.health.heartbeat_enabled' => true,
            'apizes.health.heartbeat_fresh_seconds' => 180,
            'apizes.health.heartbeat_ttl_seconds' => 900,
        ]);

        $this->artisan('apizes:check-config', ['--environment' => 'production'])
            ->expectsOutputToContain('APIZES_PASSWORD_MIN_LENGTH must be at least 12 in production.')
            ->assertFailed();
    }

    public function test_runtime_config_command_rejects_payment_bridge_and_missing_native_channel_in_production(): void
    {
        config([
            'app.debug' => false,
            'app.url' => 'https://api.example.com',
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'apizes.payments.enabled' => true,
            'apizes.payments.demo_enabled' => false,
            'apizes.payments.bridge_enabled' => true,
            'apizes.payments.alipay.enabled' => false,
            'apizes.payments.wechat.enabled' => false,
            'apizes.providers.mock_enabled' => false,
            'apizes.demo_seed_enabled' => false,
            'apizes.payments.callback_secret' => 'production-callback-secret',
            'apizes.security.password.min_length' => 12,
            'session.driver' => 'database',
            'session.encrypt' => true,
            'session.secure' => true,
            'session.http_only' => true,
            'cors.allowed_origins' => ['https://console.example.com'],
            'cors.supports_credentials' => true,
            'sanctum.stateful' => ['console.example.com'],
            'cache.default' => 'redis',
            'queue.default' => 'redis',
            'apizes.health.heartbeat_enabled' => true,
            'apizes.health.heartbeat_fresh_seconds' => 180,
            'apizes.health.heartbeat_ttl_seconds' => 900,
        ]);

        $this->artisan('apizes:check-config', ['--environment' => 'production'])
            ->expectsOutputToContain('APIZES_PAYMENT_BRIDGE_ENABLED must be false when native payments are enabled in production.')
            ->expectsOutputToContain('At least one native payment channel must be enabled when APIZES_PAYMENTS_ENABLED is true in production.')
            ->assertFailed();
    }

    public function test_runtime_config_command_rejects_insecure_cookie_and_wildcard_console_origin(): void
    {
        config([
            'app.debug' => false,
            'app.url' => 'https://api.example.com',
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'apizes.payments.demo_enabled' => false,
            'apizes.providers.mock_enabled' => false,
            'apizes.demo_seed_enabled' => false,
            'apizes.payments.callback_secret' => 'production-callback-secret',
            'session.driver' => 'database',
            'session.secure' => false,
            'session.http_only' => true,
            'cors.allowed_origins' => ['*'],
            'cors.supports_credentials' => true,
            'sanctum.stateful' => ['console.example.com'],
        ]);

        $this->artisan('apizes:check-config', ['--environment' => 'production'])
            ->expectsOutputToContain('SESSION_SECURE_COOKIE must be true in production.')
            ->expectsOutputToContain('APIZES_CORS_ALLOWED_ORIGINS must explicitly list allowed HTTPS origins in production.')
            ->assertFailed();
    }

    public function test_runtime_config_command_rejects_non_https_origin_and_missing_stateful_console_domain(): void
    {
        config([
            'app.debug' => false,
            'app.url' => 'https://api.example.com',
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'apizes.payments.demo_enabled' => false,
            'apizes.providers.mock_enabled' => false,
            'apizes.demo_seed_enabled' => false,
            'apizes.payments.callback_secret' => 'production-callback-secret',
            'session.driver' => 'database',
            'session.secure' => true,
            'session.http_only' => true,
            'cors.allowed_origins' => ['http://console.example.com'],
            'cors.supports_credentials' => true,
            'sanctum.stateful' => [],
        ]);

        $this->artisan('apizes:check-config', ['--environment' => 'production'])
            ->expectsOutputToContain('All APIZES_CORS_ALLOWED_ORIGINS entries must use HTTPS in production.')
            ->expectsOutputToContain('SANCTUM_STATEFUL_DOMAINS must explicitly list the trusted console hosts in production.')
            ->assertFailed();
    }

    public function test_runtime_config_command_rejects_unsafe_browser_session_configuration(): void
    {
        config([
            'app.debug' => false,
            'app.url' => 'https://api.example.com',
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'apizes.payments.demo_enabled' => false,
            'apizes.providers.mock_enabled' => false,
            'apizes.demo_seed_enabled' => false,
            'apizes.payments.callback_secret' => 'production-callback-secret',
            'session.driver' => 'file',
            'session.encrypt' => false,
            'session.secure' => true,
            'session.http_only' => false,
            'cors.allowed_origins' => ['https://console.example.com'],
            'cors.supports_credentials' => false,
        ]);

        $this->artisan('apizes:check-config', ['--environment' => 'production'])
            ->expectsOutputToContain('SESSION_DRIVER must be database in production.')
            ->expectsOutputToContain('SESSION_ENCRYPT must be true in production.')
            ->expectsOutputToContain('SESSION_HTTP_ONLY must be true in production.')
            ->expectsOutputToContain('Credentialed CORS must be enabled for the console in production.')
            ->assertFailed();
    }

    public function test_runtime_config_command_rejects_demo_seeding_in_production(): void
    {
        config([
            'app.debug' => false,
            'app.url' => 'https://api.example.com',
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'session.secure' => true,
            'session.driver' => 'database',
            'session.http_only' => true,
            'cors.allowed_origins' => ['https://console.example.com'],
            'cors.supports_credentials' => true,
            'apizes.payments.demo_enabled' => false,
            'apizes.providers.mock_enabled' => false,
            'apizes.payments.callback_secret' => 'production-callback-secret',
            'apizes.demo_seed_enabled' => true,
        ]);

        $this->artisan('apizes:check-config', ['--environment' => 'production'])
            ->expectsOutputToContain('APIZES_DEMO_SEED_ENABLED must be false in production.')
            ->assertFailed();
    }

    public function test_demo_recharge_is_rejected_when_demo_payments_are_disabled(): void
    {
        config(['apizes.payments.demo_enabled' => false]);
        $user = $this->createUser('demo_recharge_disabled');
        $this->actingAs($user, 'sanctum')->postJson('/api/console/v1/recharges', [
            'amount' => '1.000000',
        ])->assertStatus(503)->assertJsonPath('code', 'PAYMENT_NOT_CONFIGURED');
        $this->assertDatabaseCount('recharge_orders', 0);
    }

    private function signature(string $channel, array $data): string
    {
        $canonical = implode('|', [
            $channel, $data['type'], $data['order_no'], $data['external_trade_no'],
            (string) $data['amount'], (string) ($data['payment_fee'] ?? '0.000000'), (string) $data['timestamp'],
        ]);
        return hash_hmac('sha256', $canonical, 'callback-secret');
    }

    private function createUser(string $username): User
    {
        $user = User::query()->create([
            'username' => $username, 'email' => $username.'@example.com', 'password' => Hash::make('Secret123!'),
            'referral_code' => strtoupper($username), 'status' => 'active',
        ]);
        $user->roles()->attach(Role::query()->where('code', 'user')->value('id'), ['created_at' => now()]);
        Wallet::query()->create(['user_id' => $user->id, 'balance' => 0, 'frozen_balance' => 0, 'currency' => 'CNY', 'status' => 'active']);
        return $user;
    }

    private function createProduct(string $code): ApiProduct
    {
        return ApiProduct::query()->create([
            'code' => $code, 'name' => $code, 'version' => 'v1', 'endpoint' => '/api/v1/'.$code,
            'default_retail_price' => '0.030000', 'billing_mode' => 'package_only', 'status' => 'active',
        ]);
    }
}
