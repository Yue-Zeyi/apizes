<?php

namespace App\Services\Auth\Sms;

use App\Exceptions\SmsException;
use App\Support\ProviderUrlSafety;

/**
 * Resolves and executes the SMS provider selected in System Settings.
 *
 * All provider credentials are read from Laravel's runtime config. The
 * SystemSettingService applies encrypted database values to those paths at
 * boot and immediately after an administrator saves a setting.
 */
class SmsService
{
    public const PROVIDER_ALIYUN = 'aliyun_sms';
    public const PROVIDER_TENCENT = 'tencent_sms';
    public const PROVIDER_CUSTOM = 'custom_http';

    /**
     * @return array<int, string>
     */
    public function providers(): array
    {
        return [self::PROVIDER_ALIYUN, self::PROVIDER_TENCENT, self::PROVIDER_CUSTOM];
    }

    public function providerCode(): string
    {
        return strtolower(trim((string) config('apizes.sms.provider', '')));
    }

    public function isEnabled(): bool
    {
        return (bool) config('apizes.sms.enabled', false);
    }

    /**
     * Validate configuration without making a network request.
     *
     * @return array<string, array<int, string>>
     */
    public function configErrors(): array
    {
        $provider = $this->providerCode();
        $errors = [];
        if (! $this->isEnabled()) {
            $errors['sms.enabled'][] = '请先启用短信验证码服务';
        }
        if (! in_array($provider, $this->providers(), true)) {
            $errors['sms.provider'][] = '请选择有效的短信服务商';
            return $errors;
        }

        $endpoint = trim((string) config('apizes.sms.endpoint', ''));
        if ($provider === self::PROVIDER_CUSTOM) {
            if ($endpoint === '') {
                $errors['sms.endpoint'][] = '自定义 HTTP 短信服务必须填写接口地址';
            } elseif (! $this->validEndpoint($endpoint)) {
                $errors['sms.endpoint'][] = '短信接口地址必须是有效的 HTTP 或 HTTPS 地址';
            }
            $method = strtoupper((string) config('apizes.sms.custom_method', 'POST'));
            if (! in_array($method, ['GET', 'POST', 'PUT', 'PATCH'], true)) {
                $errors['sms.custom_method'][] = '自定义 HTTP 请求方法仅支持 GET、POST、PUT 或 PATCH';
            }
            $this->validateJsonMap('sms.custom_headers', config('apizes.sms.custom_headers', []), $errors);
            $this->validateJsonMap('sms.custom_query', config('apizes.sms.custom_query', []), $errors);
            $this->validateJsonMap('sms.custom_body', config('apizes.sms.custom_body', []), $errors);
            return $errors;
        }

        if ($endpoint !== '' && ! $this->validEndpoint($endpoint)) {
            $errors['sms.endpoint'][] = '短信接口地址必须是有效的 HTTP 或 HTTPS 地址';
        }
        foreach (['access_key' => '访问密钥', 'secret_key' => '私密密钥', 'sign_name' => '短信签名', 'template_code' => '短信模板编码'] as $key => $label) {
            if (trim((string) config('apizes.sms.'.$key, '')) === '') {
                $errors['sms.'.$key][] = '请填写'.$label;
            }
        }
        if ($provider === self::PROVIDER_TENCENT && trim((string) config('apizes.sms.app_id', '')) === '') {
            $errors['sms.app_id'][] = '请填写腾讯云短信 SDKAppID';
        }
        if (trim((string) config('apizes.sms.region', '')) === '') {
            $errors['sms.region'][] = '请填写短信服务商地域';
        }

        return $errors;
    }

    public function configured(): bool
    {
        return $this->configErrors() === [];
    }

    /**
     * Return a safe status object suitable for the admin settings page.
     * No credentials or request bodies are included.
     *
     * @return array<string, mixed>
     */
    public function status(): array
    {
        $provider = $this->providerCode();
        $endpoint = trim((string) config('apizes.sms.endpoint', ''));
        if ($endpoint === '') {
            $endpoint = match ($provider) {
                self::PROVIDER_ALIYUN => 'https://dysmsapi.aliyuncs.com',
                self::PROVIDER_TENCENT => 'https://sms.tencentcloudapi.com',
                default => '',
            };
        }
        $errors = $this->configErrors();
        return [
            'status' => $errors === [] ? 'ready' : 'incomplete',
            'status_text' => $errors === [] ? '短信服务配置有效' : '短信服务配置不完整',
            'provider' => $provider,
            'provider_name' => match ($provider) {
                self::PROVIDER_ALIYUN => '阿里云短信',
                self::PROVIDER_TENCENT => '腾讯云短信',
                self::PROVIDER_CUSTOM => '自定义 HTTP 短信',
                default => '未选择',
            },
            'enabled' => $this->isEnabled(),
            'endpoint_host' => $endpoint !== '' ? parse_url($endpoint, PHP_URL_HOST) : null,
            'configured' => $errors === [],
            'errors' => $errors,
            'test_mode' => 'dry_run',
            'latency_ms' => 0,
            'checked_at' => now()->toISOString(),
        ];
    }

    /**
     * Send a registration code using the selected provider.
     *
     * @return array<string, mixed>
     */
    public function sendVerificationCode(string $phone, string $code, int $expiresInSeconds, string $purpose = 'register'): array
    {
        $errors = $this->configErrors();
        if ($errors !== []) {
            throw new SmsException('SMS_NOT_CONFIGURED', '短信验证码服务尚未配置完整，请先在系统配置中完成短信服务商设置', 503, ['errors' => $errors]);
        }

        try {
            return $this->provider()->send($phone, $code, $expiresInSeconds, $purpose);
        } catch (SmsException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            throw new SmsException('SMS_DELIVERY_FAILED', '短信发送失败，请稍后重试或检查供应商网络连接', 503, ['provider' => $this->providerCode()], $exception);
        }
    }

    /**
     * Probe configuration and optionally send one real test message.
     *
     * @return array<string, mixed>
     */
    public function test(?string $phone = null, bool $dryRun = true): array
    {
        $startedAt = hrtime(true);
        $status = $this->status();
        if ($status['errors'] !== []) {
            return $status + ['latency_ms' => round((hrtime(true) - $startedAt) / 1_000_000, 2)];
        }
        if ($dryRun) {
            return $status + [
                'status' => 'ready',
                'status_text' => '短信服务配置有效（未发送测试短信）',
                'test_mode' => 'dry_run',
                'latency_ms' => round((hrtime(true) - $startedAt) / 1_000_000, 2),
            ];
        }
        if ($phone === null || ! preg_match('/^1[3-9]\d{9}$/', $phone)) {
            throw new SmsException('SMS_TEST_PHONE_INVALID', '请输入有效的中国大陆手机号后再发送测试短信', 422);
        }
        $code = (string) random_int(100000, 999999);
        $result = $this->sendVerificationCode($phone, $code, (int) config('apizes.security.verification_code_ttl_seconds', 600), 'admin_test');
        return $status + [
            'status' => 'sent',
            'status_text' => '测试短信已提交发送',
            'test_mode' => 'send',
            'provider_request_id' => $result['provider_request_id'] ?? null,
            'latency_ms' => round((hrtime(true) - $startedAt) / 1_000_000, 2),
        ];
    }

    protected function provider(): SmsProvider
    {
        $config = [
            'provider' => $this->providerCode(),
            'endpoint' => trim((string) config('apizes.sms.endpoint', '')),
            'region' => trim((string) config('apizes.sms.region', '')),
            'access_key' => (string) config('apizes.sms.access_key', ''),
            'secret_key' => (string) config('apizes.sms.secret_key', ''),
            'app_id' => (string) config('apizes.sms.app_id', ''),
            'sign_name' => (string) config('apizes.sms.sign_name', ''),
            'template_code' => (string) config('apizes.sms.template_code', ''),
            'template_param' => trim((string) config('apizes.sms.template_param', 'code')) ?: 'code',
            'phone_param' => trim((string) config('apizes.sms.phone_param', 'phone')) ?: 'phone',
            'timeout' => max(1, min((int) config('apizes.sms.timeout', 8), 30)),
            'custom_method' => strtoupper((string) config('apizes.sms.custom_method', 'POST')),
            'custom_headers' => $this->mapValue(config('apizes.sms.custom_headers', [])),
            'custom_query' => $this->mapValue(config('apizes.sms.custom_query', [])),
            'custom_body' => $this->mapValue(config('apizes.sms.custom_body', [])),
        ];

        return match ($this->providerCode()) {
            self::PROVIDER_ALIYUN => new AliyunSmsProvider($config),
            self::PROVIDER_TENCENT => new TencentSmsProvider($config),
            self::PROVIDER_CUSTOM => new CustomHttpSmsProvider($config),
            default => throw new SmsException('SMS_NOT_CONFIGURED', '短信服务商未配置', 503),
        };
    }

    private function validEndpoint(string $endpoint): bool
    {
        if (ProviderUrlSafety::validate($endpoint) !== null) {
            return false;
        }
        $scheme = strtolower((string) parse_url($endpoint, PHP_URL_SCHEME));
        if (! in_array($scheme, ['http', 'https'], true)) {
            return false;
        }
        // A custom URL is administrator-controlled but still must not allow a
        // production panel to call loopback, link-local, or private networks.
        if ((string) config('app.env', 'production') !== 'production') {
            return true;
        }
        $host = strtolower((string) parse_url($endpoint, PHP_URL_HOST));
        if ($scheme !== 'https' || $host === '') {
            return false;
        }
        return true;
    }

    /**
     * @param  array<string, array<int, string>>  $errors
     */
    private function validateJsonMap(string $key, mixed $value, array &$errors): void
    {
        if ($value === null || $value === '') {
            return;
        }
        if (is_string($value)) {
            try {
                $value = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
            } catch (\Throwable) {
                $errors[$key][] = '请输入有效的 JSON 对象';
                return;
            }
        }
        if ($value === []) {
            return;
        }
        if (! is_array($value) || array_is_list($value)) {
            $errors[$key][] = '该配置必须是 JSON 对象';
        }
    }

    /** @return array<string, mixed> */
    private function mapValue(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (! is_string($value) || trim($value) === '') {
            return [];
        }
        try {
            $decoded = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
            return is_array($decoded) ? $decoded : [];
        } catch (\Throwable) {
            return [];
        }
    }
}
