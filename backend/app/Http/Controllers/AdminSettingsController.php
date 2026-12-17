<?php

namespace App\Http\Controllers;

use App\Exceptions\SmsException;
use App\Models\SystemSetting;
use App\Services\Auth\Sms\SmsService;
use App\Services\Audit\AuditService;
use App\Services\Settings\IntegrationCheckService;
use App\Services\Settings\SystemSettingService;
use App\Support\ApiResponse;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminSettingsController extends Controller
{
    public function index(SystemSettingService $settings)
    {
        $settings->seedDefaults();
        return ApiResponse::success($settings->active()->groupBy('group')->map(fn ($items, $group) => [
            'group' => $group,
            'items' => $items->map(fn (SystemSetting $setting) => $settings->serialize($setting))->values(),
        ])->values());
    }

    public function update(Request $request, string $key, SystemSettingService $settings, AuditService $audit)
    {
        $setting = SystemSetting::query()->where('key', $key)->firstOrFail();
        $data = $request->validate(['value' => ['present']]);
        $before = $settings->serialize($setting);
        $updated = $settings->set($setting, $data['value'], (int) $request->user()->id);
        $audit->record('system.settings.update', 'system_setting', $updated, $before);
        return ApiResponse::success($settings->serialize($updated));
    }

    public function batch(Request $request, SystemSettingService $settings, AuditService $audit)
    {
        $data = $request->validate(['settings' => ['required', 'array', 'max:100']]);
        $updated = DB::transaction(function () use ($audit, $data, $request, $settings): array {
            $rows = SystemSetting::query()
                ->whereIn('key', array_keys($data['settings']))
                ->lockForUpdate()
                ->get()
                ->keyBy('key');
            $updated = [];
            foreach ($data['settings'] as $key => $value) {
                $setting = $rows->get($key) ?? abort(404);
                $before = $settings->serialize($setting);
                $saved = $settings->set($setting, $value, (int) $request->user()->id, false);
                $audit->record('system.settings.update', 'system_setting', $saved, $before);
                $updated[] = $settings->serialize($saved);
            }
            return $updated;
        }, 3);

        $settings->applyToConfig();
        return ApiResponse::success($updated);
    }

    public function testStorage(IntegrationCheckService $checks, AuditService $audit)
    {
        $errors = $checks->storageErrors();
        if ($errors !== []) {
            $audit->record('system.settings.storage_test', 'system_setting', null, [
                'status' => 'invalid',
                'disk' => config('filesystems.default'),
            ], '存储连接测试失败：配置不完整');
            return ApiResponse::error('STORAGE_CONFIG_INCOMPLETE', '对象存储配置不完整', 422, ['errors' => $errors]);
        }

        try {
            $result = $checks->probeStorage();
            $audit->record('system.settings.storage_test', 'system_setting', null, $result, '存储连接测试成功');
            return ApiResponse::success($result);
        } catch (\Throwable $exception) {
            report($exception);
            $audit->record('system.settings.storage_test', 'system_setting', null, [
                'status' => 'failed',
                'disk' => config('filesystems.default'),
            ], '存储连接测试失败');
            return ApiResponse::error(
                'STORAGE_CONNECTION_FAILED',
                '存储连接测试失败，请检查 Endpoint、Bucket、地域、密钥权限和网络连接',
                502
            );
        }
    }

    public function testPayment(string $channel, IntegrationCheckService $checks, AuditService $audit)
    {
        $errors = $checks->paymentErrors($channel);
        $channelName = $channel === 'alipay' ? '支付宝' : '微信支付';
        if ($errors !== []) {
            $audit->record('system.settings.payment_test', 'system_setting', null, [
                'status' => 'invalid',
                'channel' => $channel,
            ], $channelName.'配置校验失败');
            return ApiResponse::error('PAYMENT_CONFIG_INCOMPLETE', $channelName.'配置不完整', 422, ['errors' => $errors]);
        }

        $result = $checks->paymentStatus($channel);
        $audit->record('system.settings.payment_test', 'system_setting', null, $result, $channelName.'配置校验成功');
        return ApiResponse::success($result);
    }

    /**
     * Validate the configured SMS provider, or explicitly send one real test
     * message when an administrator supplies a destination phone number.
     *
     * Dry-run is deliberately the default. The endpoint never records a
     * phone number, verification code, credentials, headers, or request body
     * in the audit log.
     */
    public function testSms(
        Request $request,
        SmsService $sms,
        AuditService $audit,
        RateLimiter $limiter,
    ): JsonResponse {
        $data = $request->validate([
            'dry_run' => ['sometimes', 'boolean'],
            'phone' => ['nullable', 'string', 'max:32'],
        ]);
        $dryRun = array_key_exists('dry_run', $data)
            ? filter_var($data['dry_run'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) !== false
            : true;
        $phone = isset($data['phone']) ? trim((string) $data['phone']) : null;

        $limit = config('apizes.limits.admin_sms_test', ['max_attempts' => 3, 'decay_seconds' => 600]);
        $userId = (int) ($request->user()?->getAuthIdentifier() ?? 0);
        $keys = [
            'admin:sms:test:user:'.$userId,
            'admin:sms:test:ip:'.hash('sha256', (string) $request->ip()),
        ];
        $retryAfter = 0;
        foreach ($keys as $key) {
            $maxAttempts = max(1, (int) ($limit['max_attempts'] ?? 3));
            if ($limiter->tooManyAttempts($key, $maxAttempts)) {
                $retryAfter = max($retryAfter, $limiter->availableIn($key));
            }
        }
        if ($retryAfter > 0) {
            return ApiResponse::error('SMS_RATE_LIMITED', '短信配置测试过于频繁，请稍后再试', 429, [
                'retry_after' => $retryAfter,
            ])->header('Retry-After', (string) $retryAfter);
        }
        foreach ($keys as $key) {
            $limiter->hit($key, max(1, (int) ($limit['decay_seconds'] ?? 600)));
        }

        if (! $dryRun && ($phone === null || ! preg_match('/^1[3-9]\d{9}$/', $phone))) {
            $audit->record('system.settings.sms_test', 'system_setting', null, [
                'status' => 'invalid',
                'test_mode' => 'send',
                'provider' => $sms->providerCode(),
                'dry_run' => false,
            ], '短信测试手机号格式无效');
            return ApiResponse::error('SMS_TEST_PHONE_INVALID', '请输入有效的中国大陆手机号后再发送测试短信', 422);
        }

        try {
            $result = $sms->test($phone, $dryRun);
        } catch (SmsException $exception) {
            $audit->record('system.settings.sms_test', 'system_setting', null, [
                'status' => 'failed',
                'test_mode' => $dryRun ? 'dry_run' : 'send',
                'provider' => $sms->providerCode(),
                'dry_run' => $dryRun,
                'error_code' => $exception->errorCode,
            ], '短信配置测试失败');
            $details = [];
            if (isset($exception->details['errors']) && is_array($exception->details['errors'])) {
                $details['errors'] = $exception->details['errors'];
            }
            return ApiResponse::error($exception->errorCode, $exception->getMessage(), $exception->status, $details);
        }

        $safeResult = [
            'status' => (string) ($result['status'] ?? 'incomplete'),
            'test_mode' => (string) ($result['test_mode'] ?? ($dryRun ? 'dry_run' : 'send')),
            'provider' => (string) ($result['provider'] ?? $sms->providerCode()),
            'endpoint_host' => $result['endpoint_host'] ?? null,
            'dry_run' => $dryRun,
            'latency_ms' => $result['latency_ms'] ?? null,
        ];
        $audit->record(
            'system.settings.sms_test',
            'system_setting',
            null,
            $safeResult,
            $safeResult['status'] === 'incomplete' ? '短信配置校验失败' : '短信配置测试完成',
        );

        if (($result['status'] ?? null) === 'incomplete' || ! ($result['configured'] ?? false)) {
            return ApiResponse::error(
                'SMS_CONFIG_INCOMPLETE',
                '短信配置不完整，请补齐服务商、签名、模板和凭证后重试',
                422,
                ['errors' => is_array($result['errors'] ?? null) ? $result['errors'] : []]
            );
        }

        return ApiResponse::success($result);
    }

    public function publicConfig(SystemSettingService $settings)
    {
        $values = $settings->publicValues();
        return ApiResponse::success([
            'name' => $values['site.name'] ?? config('app.name'),
            'icp_number' => $values['site.icp_number'] ?? '',
            'logo_url' => $values['site.logo_url'] ?? '',
            'support_email' => $values['site.support_email'] ?? '',
            'support_phone' => $values['site.support_phone'] ?? '',
        ]);
    }
}
