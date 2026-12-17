<?php

namespace App\Services\Auth\Sms;

use App\Exceptions\SmsException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

abstract class AbstractSmsProvider implements SmsProvider
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(protected readonly array $config)
    {
    }

    protected function request(): PendingRequest
    {
        return Http::timeout(max(1, (int) ($this->config['timeout'] ?? 8)))
            ->connectTimeout(max(1, min((int) ($this->config['timeout'] ?? 8), 10)))
            ->acceptJson();
    }

    protected function providerFailure(Response $response, string $providerCode = ''): SmsException
    {
        $safeCode = preg_replace('/[^A-Za-z0-9_.:-]/', '', substr($providerCode, 0, 64)) ?: null;

        return new SmsException(
            'SMS_PROVIDER_REJECTED',
            '短信供应商拒绝了发送请求，请检查签名、模板和账户状态',
            502,
            array_filter([
                'provider' => (string) ($this->config['provider'] ?? ''),
                'provider_code' => $safeCode,
                'http_status' => $response->status(),
            ], static fn (mixed $value): bool => $value !== null && $value !== ''),
        );
    }

    protected function transportFailure(\Throwable $exception): SmsException
    {
        return new SmsException(
            'SMS_DELIVERY_FAILED',
            '短信发送失败，请稍后重试或检查供应商网络连接',
            503,
            ['provider' => (string) ($this->config['provider'] ?? '')],
            $exception,
        );
    }

    /**
     * Alibaba/Tencent signatures use RFC3986 encoding, which differs from
     * PHP's urlencode() for spaces and a few reserved characters.
     */
    protected function percentEncode(string $value): string
    {
        return str_replace(['+', '*', '%7E'], ['%20', '%2A', '~'], rawurlencode($value));
    }

    /**
     * @param  array<string, mixed>  $values
     */
    protected function interpolateArray(array $values, array $variables): array
    {
        foreach ($values as $key => $value) {
            if (is_array($value)) {
                $values[$key] = $this->interpolateArray($value, $variables);
                continue;
            }
            if (is_string($value)) {
                $values[$key] = $this->interpolate($value, $variables);
            }
        }

        return $values;
    }

    /**
     * @param  array<string, scalar|null>  $variables
     */
    protected function interpolate(string $value, array $variables): string
    {
        foreach ($variables as $name => $replacement) {
            $value = str_replace(
                ['{{'.$name.'}}', '${'.$name.'}', ':'.$name],
                (string) ($replacement ?? ''),
                $value,
            );
        }

        return $value;
    }

    protected function endpoint(string $default): string
    {
        $endpoint = trim((string) ($this->config['endpoint'] ?? ''));
        return $endpoint !== '' ? $endpoint : $default;
    }
}
