<?php

namespace App\Services\Auth\Sms;

use App\Exceptions\SmsException;
use Illuminate\Http\Client\Response;

class TencentSmsProvider extends AbstractSmsProvider
{
    public function send(string $phone, string $code, int $expiresInSeconds, string $purpose = 'register'): array
    {
        $secretId = (string) ($this->config['access_key'] ?? '');
        $secretKey = (string) ($this->config['secret_key'] ?? '');
        $sdkAppId = (string) ($this->config['app_id'] ?? '');
        $signName = (string) ($this->config['sign_name'] ?? '');
        $templateId = (string) ($this->config['template_code'] ?? '');
        if ($secretId === '' || $secretKey === '' || $sdkAppId === '' || $signName === '' || $templateId === '') {
            throw new SmsException('SMS_NOT_CONFIGURED', '短信服务尚未配置完整，请填写腾讯云短信凭证、应用、签名和模板', 503);
        }

        $endpoint = $this->endpoint('https://sms.tencentcloudapi.com');
        $host = (string) parse_url($endpoint, PHP_URL_HOST);
        if ($host === '') {
            $host = 'sms.tencentcloudapi.com';
        }
        $timestamp = time();
        $date = gmdate('Y-m-d', $timestamp);
        $templateParam = trim((string) ($this->config['template_param'] ?? 'code')) ?: 'code';
        $templateNames = array_values(array_filter(array_map('trim', explode(',', $templateParam))));
        // Tencent's API accepts positional template values. The first value is
        // always the verification code; a second value is the validity period
        // when the template declares one. Additional names are ignored safely.
        $templateValues = [];
        foreach ($templateNames ?: ['code'] as $index => $name) {
            $templateValues[] = $index === 0
                ? $code
                : (string) max(1, (int) ceil($expiresInSeconds / 60));
        }
        $providerPhone = str_starts_with($phone, '+') ? $phone : '+86'.$phone;
        $payload = json_encode([
            'SmsSdkAppId' => $sdkAppId,
            'SignName' => $signName,
            'TemplateId' => $templateId,
            'TemplateParamSet' => $templateValues,
            'PhoneNumberSet' => [$providerPhone],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $service = 'sms';
        $canonicalHeaders = "content-type:application/json\n".'host:'.$host."\n";
        $signedHeaders = 'content-type;host';
        $canonicalRequest = "POST\n/\n\n".$canonicalHeaders."\n".$signedHeaders."\n".hash('sha256', $payload);
        $credentialScope = $date.'/'.$service.'/tc3_request';
        $stringToSign = "TC3-HMAC-SHA256\n".$timestamp."\n".$credentialScope."\n".hash('sha256', $canonicalRequest);
        $secretDate = hash_hmac('sha256', $date, 'TC3'.$secretKey, true);
        $secretService = hash_hmac('sha256', $service, $secretDate, true);
        $secretSigning = hash_hmac('sha256', 'tc3_request', $secretService, true);
        $signature = hash_hmac('sha256', $stringToSign, $secretSigning);
        $authorization = 'TC3-HMAC-SHA256 Credential='.$secretId.'/'.$credentialScope.', SignedHeaders='.$signedHeaders.', Signature='.$signature;

        try {
            /** @var Response $response */
            $response = $this->request()
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'Host' => $host,
                    'X-TC-Action' => 'SendSms',
                    'X-TC-Version' => '2021-01-11',
                    'X-TC-Region' => (string) ($this->config['region'] ?? 'ap-guangzhou'),
                    'X-TC-Timestamp' => (string) $timestamp,
                    'Authorization' => $authorization,
                ])
                ->withBody($payload, 'application/json')
                ->post($endpoint);
        } catch (\Throwable $exception) {
            throw $this->transportFailure($exception);
        }

        $data = $response->json();
        $error = is_array($data) ? ($data['Response']['Error'] ?? null) : null;
        $status = is_array($data) ? ($data['Response']['SendStatusSet'][0] ?? null) : null;
        $providerCode = is_array($error)
            ? (string) ($error['Code'] ?? '')
            : (is_array($status) ? (string) ($status['Code'] ?? '') : '');
        if (! $response->successful() || $error !== null || ! is_array($status) || ! in_array(strtolower($providerCode), ['ok', 'requestok'], true)) {
            throw $this->providerFailure($response, $providerCode);
        }

        return [
            'provider' => 'tencent_sms',
            'status' => 'sent',
            'provider_request_id' => is_array($status) ? (string) ($status['SerialNo'] ?? '') : '',
        ];
    }
}
