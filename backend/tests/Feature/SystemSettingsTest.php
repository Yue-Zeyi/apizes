<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

class SystemSettingsTest extends PlatformTestCase
{
    public function test_s3_runtime_driver_is_installed_for_configured_object_storage(): void
    {
        $this->assertTrue(
            class_exists(\League\Flysystem\AwsS3V3\AwsS3V3Adapter::class),
            '对象存储已暴露为可选配置时，必须安装 Laravel S3 运行时驱动。'
        );
    }

    public function test_super_admin_can_list_and_update_settings_with_auditing(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::query()->where('username', 'superadmin')->firstOrFail();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/v1/settings')
            ->assertOk()
            ->assertJsonPath('data.0.group', '基础设置');

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/admin/v1/settings/site.name', ['value' => '测试 API 平台'])
            ->assertOk()
            ->assertJsonPath('data.value', '测试 API 平台');

        $this->assertSame('测试 API 平台', config('app.name'));
        $this->assertDatabaseHas('audit_logs', [
            'operator_user_id' => $admin->id,
            'action' => 'system.settings.update',
            'target_type' => 'system_setting',
        ]);
    }

    public function test_sensitive_settings_are_encrypted_and_never_returned(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::query()->where('username', 'superadmin')->firstOrFail();

        $response = $this->actingAs($admin, 'sanctum')
            ->putJson('/api/admin/v1/settings/payment.callback_secret', ['value' => 'callback-secret-123'])
            ->assertOk()
            ->assertJsonPath('data.value', null)
            ->assertJsonPath('data.configured', true);

        $stored = SystemSetting::query()->where('key', 'payment.callback_secret')->value('value');
        $this->assertNotSame('callback-secret-123', $stored);
        $this->assertSame('callback-secret-123', Crypt::decryptString((string) $stored));
        $this->assertStringNotContainsString('callback-secret-123', $response->getContent());
    }

    public function test_batch_update_is_atomic_when_any_setting_is_invalid(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::query()->where('username', 'superadmin')->firstOrFail();
        $setting = SystemSetting::query()->where('key', 'site.name')->firstOrFail();
        $storedBefore = $setting->value;
        $runtimeBefore = config('app.name');
        $auditCountBefore = \App\Models\AuditLog::query()
            ->where('action', 'system.settings.update')
            ->count();

        $this->actingAs($admin, 'sanctum')->putJson('/api/admin/v1/settings', [
            'settings' => [
                'site.name' => '不应部分保存的平台名称',
                'payment.channel' => 'invalid-channel',
            ],
        ])->assertUnprocessable();

        $this->assertSame($storedBefore, $setting->fresh()->value);
        $this->assertSame($runtimeBefore, config('app.name'));
        $this->assertSame(
            $auditCountBefore,
            \App\Models\AuditLog::query()->where('action', 'system.settings.update')->count()
        );
    }

    public function test_non_system_user_cannot_manage_settings_but_public_site_config_is_readable(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::query()->where('username', 'developer')->firstOrFail();

        $this->actingAs($user, 'sanctum')->getJson('/api/admin/v1/settings')->assertForbidden();
        $this->getJson('/api/site-config')->assertOk()->assertJsonStructure(['data' => ['name', 'icp_number', 'logo_url']]);
    }

    public function test_payment_and_object_storage_settings_are_available_and_apply_runtime_config(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::query()->where('username', 'superadmin')->firstOrFail();

        $settings = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/v1/settings')
            ->assertOk()
            ->json('data');
        $keys = collect($settings)->flatMap(fn (array $group) => collect($group['items'])->pluck('key'));

        $this->assertTrue($keys->contains('payment.alipay.app_id'));
        $this->assertTrue($keys->contains('payment.alipay.native.enabled'));
        $this->assertTrue($keys->contains('payment.alipay.page.enabled'));
        $this->assertTrue($keys->contains('payment.alipay.wap.enabled'));
        $this->assertTrue($keys->contains('payment.alipay.seller_id'));
        $this->assertTrue($keys->contains('payment.wechat.native.enabled'));
        $this->assertTrue($keys->contains('payment.wechat.h5.enabled'));
        $this->assertTrue($keys->contains('payment.wechat.api_v3_key'));
        $this->assertTrue($keys->contains('payment.wechat.platform_serial_no'));
        $this->assertTrue($keys->contains('payment.wechat.platform_certificate'));
        $this->assertTrue($keys->contains('storage.s3_endpoint'));
        $this->assertTrue($keys->contains('storage.s3_secret_key'));

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/admin/v1/settings/storage.default_disk', ['value' => 's3'])
            ->assertOk();
        $this->assertSame('s3', config('filesystems.default'));
        $this->assertSame('s3', config('apizes.payload_archive_disk'));

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/admin/v1/settings/storage.s3_endpoint', ['value' => 'https://cos.ap-guangzhou.myqcloud.com'])
            ->assertOk();
        $this->assertSame('https://cos.ap-guangzhou.myqcloud.com', config('filesystems.disks.s3.endpoint'));

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/admin/v1/settings/payment.alipay.app_id', ['value' => '2021000000000000'])
            ->assertOk();
        $this->assertSame('2021000000000000', config('apizes.payments.alipay.app_id'));
    }

    public function test_alipay_seller_identity_is_required_for_notification_validation(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::query()->where('username', 'superadmin')->firstOrFail();
        config(['apizes.payments.alipay.seller_id' => '']);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/v1/settings/tests/payment/alipay')
            ->assertStatus(422)
            ->assertJsonPath('code', 'PAYMENT_CONFIG_INCOMPLETE')
            ->assertJsonFragment([
                'payment.alipay.seller_id' => ['请填写支付宝商户 PID'],
            ]);
    }

    public function test_wechat_platform_certificate_is_sensitive_and_required_by_validation(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::query()->where('username', 'superadmin')->firstOrFail();
        $certificate = "-----BEGIN CERTIFICATE-----\nlocal-test-certificate\n-----END CERTIFICATE-----";

        $response = $this->actingAs($admin, 'sanctum')
            ->putJson('/api/admin/v1/settings/payment.wechat.platform_certificate', ['value' => $certificate])
            ->assertOk()
            ->assertJsonPath('data.value', null)
            ->assertJsonPath('data.configured', true);

        $stored = SystemSetting::query()->where('key', 'payment.wechat.platform_certificate')->value('value');
        $this->assertNotSame($certificate, $stored);
        $this->assertSame($certificate, Crypt::decryptString((string) $stored));
        $this->assertStringNotContainsString('local-test-certificate', $response->getContent());

        config([
            'apizes.payments.wechat.platform_serial_no' => '',
            'apizes.payments.wechat.platform_certificate' => '',
        ]);
        $validation = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/v1/settings/tests/payment/wechat')
            ->assertStatus(422)
            ->assertJsonPath('code', 'PAYMENT_CONFIG_INCOMPLETE');
        $validation->assertJsonFragment([
            'payment.wechat.platform_serial_no' => ['请填写微信支付平台证书序列号'],
        ]);
        $validation->assertJsonFragment([
            'payment.wechat.platform_certificate' => ['请填写微信支付平台证书'],
        ]);
    }

    public function test_super_admin_can_probe_current_storage_without_leaving_a_test_object(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::query()->where('username', 'superadmin')->firstOrFail();

        config([
            'filesystems.default' => 's3',
            'filesystems.disks.s3.bucket' => 'apizes-test-bucket',
            'filesystems.disks.s3.region' => 'ap-guangzhou',
            'filesystems.disks.s3.key' => 'test-access-key',
            'filesystems.disks.s3.secret' => 'test-secret-key',
            'filesystems.disks.s3.endpoint' => 'https://cos.ap-guangzhou.myqcloud.com',
            'apizes.storage.object_provider' => 'tencent_cos',
            'apizes.storage.prefix' => 'platform-archive',
        ]);
        Storage::fake('s3');

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/v1/settings/tests/storage')
            ->assertOk()
            ->assertJsonPath('data.status', 'available')
            ->assertJsonPath('data.disk', 's3')
            ->assertJsonPath('data.provider', 'tencent_cos')
            ->assertJsonPath('data.bucket', 'apizes-test-bucket')
            ->assertJsonPath('data.read_verified', true)
            ->assertJsonPath('data.cleanup_verified', true);

        $this->assertSame([], Storage::disk('s3')->allFiles());
        $this->assertDatabaseHas('audit_logs', [
            'operator_user_id' => $admin->id,
            'action' => 'system.settings.storage_test',
            'target_type' => 'system_setting',
        ]);
    }

    public function test_storage_probe_rejects_incomplete_object_storage_configuration(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::query()->where('username', 'superadmin')->firstOrFail();
        config([
            'filesystems.default' => 's3',
            'filesystems.disks.s3.bucket' => '',
            'filesystems.disks.s3.key' => '',
            'filesystems.disks.s3.secret' => '',
        ]);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/v1/settings/tests/storage')
            ->assertStatus(422)
            ->assertJsonPath('code', 'STORAGE_CONFIG_INCOMPLETE')
            ->assertJsonPath('message', '对象存储配置不完整')
            ->assertJsonStructure(['meta' => ['errors']]);
    }

    public function test_aws_s3_probe_allows_an_empty_endpoint_and_serializes_it_as_null(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::query()->where('username', 'superadmin')->firstOrFail();
        config([
            'filesystems.default' => 's3',
            'filesystems.disks.s3.bucket' => 'apizes-test-bucket',
            'filesystems.disks.s3.region' => 'us-east-1',
            'filesystems.disks.s3.key' => 'test-access-key',
            'filesystems.disks.s3.secret' => 'test-secret-key',
            'filesystems.disks.s3.endpoint' => null,
            'apizes.storage.object_provider' => 'aws_s3',
            'apizes.storage.prefix' => '',
        ]);
        Storage::fake('s3');

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/v1/settings/tests/storage')
            ->assertOk()
            ->assertJsonPath('data.provider', 'aws_s3')
            ->assertJsonPath('data.endpoint_host', null);
    }

    public function test_storage_probe_rejects_an_unsafe_archive_prefix_before_writing(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::query()->where('username', 'superadmin')->firstOrFail();
        config([
            'filesystems.default' => 'local',
            'apizes.storage.prefix' => '../outside',
        ]);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/v1/settings/tests/storage')
            ->assertStatus(422)
            ->assertJsonPath('code', 'STORAGE_CONFIG_INCOMPLETE')
            ->assertJsonFragment([
                'storage.s3_prefix' => ['对象存储目录前缀不能包含相对路径或控制字符'],
            ]);
    }

    public function test_unsafe_archive_prefix_cannot_be_saved(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::query()->where('username', 'superadmin')->firstOrFail();
        $setting = SystemSetting::query()->where('key', 'storage.s3_prefix')->firstOrFail();
        $before = $setting->value;

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/admin/v1/settings/storage.s3_prefix', ['value' => '../outside'])
            ->assertStatus(422)
            ->assertJsonPath('errors.value.0', '对象存储目录前缀不能包含相对路径或控制字符');

        $this->assertSame($before, $setting->fresh()->value);
    }

    public function test_payment_configuration_validation_reports_missing_items_in_chinese(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::query()->where('username', 'superadmin')->firstOrFail();
        config([
            'apizes.payments.alipay.app_id' => '',
            'apizes.payments.alipay.private_key' => '',
            'apizes.payments.alipay.public_key' => '',
        ]);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/v1/settings/tests/payment/alipay')
            ->assertStatus(422)
            ->assertJsonPath('code', 'PAYMENT_CONFIG_INCOMPLETE')
            ->assertJsonPath('message', '支付宝配置不完整')
            ->assertJsonStructure(['meta' => ['errors']]);
    }

    public function test_valid_alipay_configuration_can_be_checked_without_creating_a_transaction(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::query()->where('username', 'superadmin')->firstOrFail();
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        $this->assertNotFalse($key);
        openssl_pkey_export($key, $privateKey);
        $details = openssl_pkey_get_details($key);
        $this->assertIsArray($details);

        config([
            'apizes.payments.alipay.app_id' => '2021000000000000',
            'apizes.payments.alipay.private_key' => $privateKey,
            'apizes.payments.alipay.public_key' => $details['key'],
            'apizes.payments.alipay.gateway_url' => 'https://openapi.alipay.com/gateway.do',
            'apizes.payments.alipay.notify_url' => 'https://api.example.com/api/payment/callback/alipay',
            'apizes.payments.callback_secret' => 'platform-callback-secret',
        ]);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/v1/settings/tests/payment/alipay')
            ->assertOk()
            ->assertJsonPath('data.status', 'ready')
            ->assertJsonPath('data.channel', 'alipay')
            ->assertJsonPath('data.channel_name', '支付宝')
            ->assertJsonPath('data.transaction_created', false)
            ->assertJsonPath('data.credentials_exposed', false);

        $this->assertDatabaseHas('audit_logs', [
            'operator_user_id' => $admin->id,
            'action' => 'system.settings.payment_test',
            'target_type' => 'system_setting',
        ]);
    }

    public function test_non_system_user_cannot_run_integration_checks(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::query()->where('username', 'developer')->firstOrFail();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/admin/v1/settings/tests/storage')
            ->assertForbidden();
        $this->actingAs($user, 'sanctum')
            ->postJson('/api/admin/v1/settings/tests/payment/wechat')
            ->assertForbidden();
    }
}
