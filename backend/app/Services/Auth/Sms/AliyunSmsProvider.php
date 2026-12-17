<?php

namespace App\Services\Auth\Sms;

use App\Exceptions\SmsException;
use Illuminate\Http\Client\Response;

class AliyunSmsProvider extends AbstractSmsProvider
{
    public function send(string $phone, string $code, int $expiresInSeconds, string $purpose = 'register'): array
    {
        $secret = (string) ($this->config['secret_key'] ?? '');
        $accessKey = (string) ($this->config['access_key'] ?? '');
        $signName = (string) ($this->config['sign_name'] ?? '');
        $templateCode = (string) ($this->config['template_code'] ?? '');
        if ($secret === '' || $accessKey === '' || $signName === '' || $templateCode === '') {
            throw new SmsException('SMS_NOT_CONFIGURED', '短信服务尚未配置完整，请填写阿里云短信凭证、签名和模板', 503);
        }

        $timestamp = gmdate('Y-m-d\\TH:i:s\\Z');
        $templateParam = trim((string) ($this->config['template_param'] ?? 'code')) ?: 'code';
        $templateNames = array_values(array_filter(array_map('trim', explode(',', $templateParam))));
        $templateVariables = [];
        foreach ($templateNames ?: ['code'] as $index => $name) {
            $templateVariables[$name] = $index === 0
                ? $code
                : max(1, (int) ceil($expiresInSeconds / 60));
        }
        $parameters = [
            'AccessKeyId' => $accessKey,
            'Action' => 'SendSms',
            'Format' => 'JSON',
            'PhoneNumbers' => $phone,
            'RegionId' => (string) ($this->config['region'] ?? 'cn-hangzhou'),
            'SignName' => $signName,
            'SignatureMethod' => 'HMAC-SHA1',
            'SignatureNonce' => bin2hex(random_bytes(16)),
            'SignatureVersion' => '1.0',
            'Signature' => '',
            'TemplateCode' => $templateCode,
            'TemplateParam' => json_encode($templateVariables, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'Timestamp' => $timestamp,
            'Version' => '2017-05-25',
        ];
        unset($parameters['Signature']);
        ksort($parameters);
        $canonical = collect($parameters)
            ->map(fn (mixed $value, string|int $key): string => $this->percentEncode((string) $key).'='.$this->percentEncode((string) $value))
            ->implode('&');
        $stringToSign = 'GET&%2F&'.$this->percentEncode($canonical);
        $signature = base64_encode(hash_hmac('sha1', $stringToSign, $secret.'&', true));
        $parameters['Signature'] = $signature;

        try {
            /** @var Response $response */
            $response = $this->request()->get($this->endpoint('https://dysmsapi.aliyuncs.com/'), $parameters);
        } catch (\Throwable $exception) {
            throw $this->transportFailure($exception);
        }

        $payload = $response->json();
        $providerCode = is_array($payload) ? (string) ($payload['Code'] ?? '') : '';
        if (! $response->successful() || strtoupper($providerCode) !== 'OK') {
            throw $this->providerFailure($response, $providerCode);
        }

        return [
            'provider' => 'aliyun_sms',
            'status' => 'sent',
            'provider_request_id' => is_array($payload) ? (string) ($payload['RequestId'] ?? '') : '',
        ];
    }
}
