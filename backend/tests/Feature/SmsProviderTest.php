<?php

namespace Tests\Feature;

use App\Models\AuthVerificationCode;
use App\Services\Auth\Sms\SmsService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

class SmsProviderTest extends PlatformTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.env' => 'testing',
            'apizes.sms.enabled' => false,
            'apizes.sms.provider' => 'aliyun_sms',
            'apizes.sms.endpoint' => '',
            'apizes.sms.region' => 'cn-hangzhou',
            'apizes.sms.access_key' => '',
            'apizes.sms.secret_key' => '',
            'apizes.sms.app_id' => '',
            'apizes.sms.sign_name' => '',
            'apizes.sms.template_code' => '',
            'apizes.sms.template_param' => 'code',
            'apizes.sms.phone_param' => 'phone',
            'apizes.sms.timeout' => 8,
            'apizes.sms.custom_method' => 'POST',
            'apizes.sms.custom_headers' => [],
            'apizes.sms.custom_query' => [],
            'apizes.sms.custom_body' => [],
        ]);
        Notification::fake();
    }

    public function test_sms_settings_are_seeded_and_sensitive_values_are_encrypted(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = \App\Models\User::query()->where('username', 'superadmin')->firstOrFail();
        $settings = $this->actingAs($admin, 'sanctum')->getJson('/api/admin/v1/settings')->assertOk()->json('data');
        $keys = collect($settings)->flatMap(fn (array $group) => collect($group['items'])->pluck('key'));

        foreach (['sms.enabled', 'sms.provider', 'sms.endpoint', 'sms.access_key', 'sms.secret_key', 'sms.app_id', 'sms.sign_name', 'sms.template_code', 'sms.template_param', 'sms.phone_param', 'sms.custom_body'] as $key) {
            $this->assertTrue($keys->contains($key), '缺少短信配置项 '.$key);
        }

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/admin/v1/settings/sms.secret_key', ['value' => 'sms-test-secret'])
            ->assertOk()
            ->assertJsonPath('data.value', null)
            ->assertJsonPath('data.configured', true);
        $stored = \App\Models\SystemSetting::query()->where('key', 'sms.secret_key')->value('value');
        $this->assertNotSame('sms-test-secret', $stored);
        $this->assertSame('sms-test-secret', Crypt::decryptString((string) $stored));
    }

    public function test_custom_http_provider_replaces_variables_and_sends_json(): void
    {
        Http::fake(['example.com/*' => Http::response(['success' => true], 200)]);
        config([
            'apizes.sms.enabled' => true,
            'apizes.sms.provider' => 'custom_http',
            'apizes.sms.endpoint' => 'https://example.com/sms',
            'apizes.sms.custom_method' => 'POST',
            'apizes.sms.custom_headers' => ['Authorization' => 'Bearer ${code}'],
            'apizes.sms.custom_query' => ['source' => 'apizes'],
            'apizes.sms.custom_body' => [
                'mobile' => '${phone}',
                'verify_code' => '${code}',
                'ttl' => '${expires_in}',
            ],
            'apizes.sms.template_param' => 'code',
            'apizes.sms.phone_param' => 'phone',
        ]);

        $result = app(SmsService::class)->sendVerificationCode('13800138000', '123456', 600);
        $this->assertSame('custom_http', $result['provider']);
        $this->assertSame('sent', $result['status']);
        Http::assertSent(function (\Illuminate\Http\Client\Request $request): bool {
            $body = json_decode($request->body(), true);
            return $request->url() === 'https://example.com/sms?source=apizes'
                && ($body['mobile'] ?? null) === '13800138000'
                && ($body['verify_code'] ?? null) === '123456'
                && ($body['ttl'] ?? null) === '600'
                && $request->header('Authorization') === ['Bearer 123456'];
        });
    }

    public function test_custom_http_provider_allows_empty_optional_json_maps(): void
    {
        config([
            'apizes.sms.enabled' => true,
            'apizes.sms.provider' => 'custom_http',
            'apizes.sms.endpoint' => 'https://example.com/sms',
            'apizes.sms.custom_method' => 'POST',
            'apizes.sms.custom_headers' => [],
            'apizes.sms.custom_query' => [],
            'apizes.sms.custom_body' => [],
        ]);

        $this->assertSame([], app(SmsService::class)->configErrors());
    }

    public function test_aliyun_provider_builds_signed_request_without_exposing_credentials(): void
    {
        Http::fake(['https://dysmsapi.aliyuncs.com*' => Http::response(['Code' => 'OK', 'RequestId' => 'request-1'], 200)]);
        config([
            'apizes.sms.enabled' => true,
            'apizes.sms.provider' => 'aliyun_sms',
            'apizes.sms.endpoint' => 'https://dysmsapi.aliyuncs.com',
            'apizes.sms.access_key' => 'access-key-test',
            'apizes.sms.secret_key' => 'secret-key-test',
            'apizes.sms.sign_name' => 'Apizes',
            'apizes.sms.template_code' => 'SMS_100',
        ]);

        $result = app(SmsService::class)->sendVerificationCode('13800138000', '654321', 600);
        $this->assertSame('request-1', $result['provider_request_id']);
        Http::assertSent(function (\Illuminate\Http\Client\Request $request): bool {
            $query = parse_url($request->url(), PHP_URL_QUERY) ?: '';
            return str_contains($query, 'AccessKeyId=access-key-test')
                && str_contains($query, 'Signature=')
                && ! str_contains($request->url(), 'secret-key-test');
        });
    }

    public function test_tencent_provider_builds_tc3_request_and_custom_template_parameters(): void
    {
        Http::fake(['https://sms.tencentcloudapi.com*' => Http::response(['Response' => ['SendStatusSet' => [['Code' => 'Ok', 'SerialNo' => 'serial-1']]]], 200)]);
        config([
            'apizes.sms.enabled' => true,
            'apizes.sms.provider' => 'tencent_sms',
            'apizes.sms.endpoint' => 'https://sms.tencentcloudapi.com',
            'apizes.sms.region' => 'ap-guangzhou',
            'apizes.sms.access_key' => 'secret-id-test',
            'apizes.sms.secret_key' => 'secret-key-test',
            'apizes.sms.app_id' => '1400000000',
            'apizes.sms.sign_name' => 'Apizes',
            'apizes.sms.template_code' => '1001',
            'apizes.sms.template_param' => 'code,expire',
        ]);

        $result = app(SmsService::class)->sendVerificationCode('13800138000', '654321', 600);
        $this->assertSame('serial-1', $result['provider_request_id']);
        Http::assertSent(function (\Illuminate\Http\Client\Request $request): bool {
            $body = json_decode($request->body(), true);
            return ($body['SmsSdkAppId'] ?? null) === '1400000000'
                && ($body['TemplateParamSet'] ?? []) === ['654321', '10']
                && str_starts_with((string) ($request->header('Authorization')[0] ?? ''), 'TC3-HMAC-SHA256 ')
                && ! str_contains($request->body(), 'secret-key-test');
        });
    }

    public function test_sms_service_reports_not_configured_without_sending(): void
    {
        try {
            app(SmsService::class)->sendVerificationCode('13800138000', '123456', 600);
        } catch (\App\Exceptions\SmsException $exception) {
            $this->assertSame('SMS_NOT_CONFIGURED', $exception->errorCode);
            $this->assertArrayHasKey('sms.enabled', $exception->details['errors'] ?? []);
            return;
        }
        $this->fail('未配置短信服务时应抛出 SMS_NOT_CONFIGURED');
    }

}
