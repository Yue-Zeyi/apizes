<?php

namespace App\Services\Auth\Sms;

use App\Exceptions\SmsException;
use Illuminate\Http\Client\Response;

class CustomHttpSmsProvider extends AbstractSmsProvider
{
    public function send(string $phone, string $code, int $expiresInSeconds, string $purpose = 'register'): array
    {
        $endpoint = trim((string) ($this->config['endpoint'] ?? ''));
        if ($endpoint === '') {
            throw new SmsException('SMS_NOT_CONFIGURED', '短信服务尚未配置，请填写自定义 HTTP 接口地址', 503);
        }

        $variables = [
            'phone' => $phone,
            'code' => $code,
            'expires_in' => $expiresInSeconds,
            'purpose' => $purpose,
            'sign_name' => (string) ($this->config['sign_name'] ?? ''),
            'template_code' => (string) ($this->config['template_code'] ?? ''),
        ];
        $method = strtoupper((string) ($this->config['custom_method'] ?? 'POST'));
        $headers = $this->interpolateArray((array) ($this->config['custom_headers'] ?? []), $variables);
        $headers['Accept'] = $headers['Accept'] ?? 'application/json';
        $query = $this->interpolateArray((array) ($this->config['custom_query'] ?? []), $variables);
        $body = $this->interpolateArray((array) ($this->config['custom_body'] ?? []), $variables);
        $phoneParam = trim((string) ($this->config['phone_param'] ?? 'phone')) ?: 'phone';
        $templateParam = trim((string) ($this->config['template_param'] ?? 'code')) ?: 'code';
        if ($method === 'GET' && $query === []) {
            $query = [$phoneParam => $phone, $templateParam => $code, 'template_code' => $variables['template_code']];
        }
        if ($body === [] && $method !== 'GET') {
            $body = [
                $phoneParam => $phone,
                $templateParam => $code,
                'template_code' => $variables['template_code'],
                'sign_name' => $variables['sign_name'],
            ];
        }

        try {
            $request = $this->request()->withHeaders($headers)->withOptions(['query' => $query]);
            /** @var Response $response */
            $response = match ($method) {
                'GET' => $request->get($endpoint),
                'POST' => $request->withBody(json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), 'application/json')->post($endpoint),
                'PUT' => $request->withBody(json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), 'application/json')->put($endpoint),
                'PATCH' => $request->withBody(json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), 'application/json')->patch($endpoint),
                default => throw new SmsException('SMS_CONFIG_INVALID', '自定义短信接口请求方法不支持', 422),
            };
        } catch (SmsException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            throw $this->transportFailure($exception);
        }

        $payload = $response->json();
        $failed = is_array($payload) && (
            ($payload['success'] ?? null) === false
            || ($payload['status'] ?? null) === 'error'
            || ($payload['ok'] ?? null) === false
        );
        if (! $response->successful() || $failed) {
            $providerCode = is_array($payload) ? (string) ($payload['code'] ?? $payload['error_code'] ?? '') : '';
            throw $this->providerFailure($response, $providerCode);
        }

        return [
            'provider' => 'custom_http',
            'status' => 'sent',
            'http_status' => $response->status(),
        ];
    }
}
