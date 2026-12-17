<?php

namespace App\Services\Settings;

use App\Support\StoragePrefix;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class IntegrationCheckService
{
    public function storageErrors(): array
    {
        $prefix = (string) config('apizes.storage.prefix', '');
        if (! StoragePrefix::isSafe($prefix)) {
            return ['storage.s3_prefix' => ['对象存储目录前缀不能包含相对路径或控制字符']];
        }

        $disk = (string) config('filesystems.default', 'local');
        if (! in_array($disk, ['local', 'public', 's3'], true)) {
            return ['storage.default_disk' => ['请选择有效的存储磁盘']];
        }
        if ($disk !== 's3') {
            return [];
        }

        $errors = [];
        $required = [
            'filesystems.disks.s3.bucket' => ['storage.s3_bucket', '请填写对象存储 Bucket'],
            'filesystems.disks.s3.region' => ['storage.s3_region', '请填写对象存储地域'],
            'filesystems.disks.s3.key' => ['storage.s3_access_key', '请填写对象存储访问密钥'],
            'filesystems.disks.s3.secret' => ['storage.s3_secret_key', '请填写对象存储私密密钥'],
        ];
        foreach ($required as $configPath => [$settingKey, $message]) {
            if (trim((string) config($configPath, '')) === '') {
                $errors[$settingKey][] = $message;
            }
        }

        $provider = (string) config('apizes.storage.object_provider', 'aws_s3');
        $endpoint = trim((string) config('filesystems.disks.s3.endpoint', ''));
        if ($provider !== 'aws_s3' && $endpoint === '') {
            $errors['storage.s3_endpoint'][] = '该对象存储服务商必须填写 Endpoint';
        } elseif ($endpoint !== '' && ! $this->validHttpUrl($endpoint)) {
            $errors['storage.s3_endpoint'][] = '对象存储 Endpoint 必须是有效的 HTTP 或 HTTPS 地址';
        } elseif (app()->environment('production') && $endpoint !== '' && ! str_starts_with(strtolower($endpoint), 'https://')) {
            $errors['storage.s3_endpoint'][] = '生产环境的对象存储 Endpoint 必须使用 HTTPS';
        }

        return $errors;
    }

    public function probeStorage(): array
    {
        $diskName = (string) config('filesystems.default', 'local');
        $prefix = trim((string) config('apizes.storage.prefix', ''), '/');
        $probeDirectory = $prefix === '' ? '.apizes-health' : $prefix.'/.apizes-health';
        $path = $probeDirectory.'/probe-'.Str::uuid().'.txt';
        $payload = 'apizes-storage-check:'.Str::random(48);
        $startedAt = hrtime(true);
        $disk = Storage::disk($diskName);
        $written = false;
        $readVerified = false;
        $cleanupVerified = false;

        try {
            $written = $disk->put($path, $payload);
            if (! $written || ! $disk->exists($path)) {
                throw new RuntimeException('无法写入对象存储测试文件');
            }

            $read = $disk->get($path);
            $readVerified = is_string($read) && hash_equals($payload, $read);
            if (! $readVerified) {
                throw new RuntimeException('对象存储测试文件读取校验失败');
            }

            $cleanupVerified = $disk->delete($path) && ! $disk->exists($path);
            if (! $cleanupVerified) {
                throw new RuntimeException('对象存储测试文件无法清理');
            }
        } finally {
            if ($written && ! $cleanupVerified) {
                try {
                    $disk->delete($path);
                    $cleanupVerified = ! $disk->exists($path);
                } catch (\Throwable $cleanupException) {
                    report($cleanupException);
                }
            }
        }

        return [
            'status' => 'available',
            'status_text' => '存储连接正常',
            'disk' => $diskName,
            'provider' => $diskName === 's3' ? (string) config('apizes.storage.object_provider', 'aws_s3') : $diskName,
            'bucket' => $diskName === 's3' ? (string) config('filesystems.disks.s3.bucket', '') : null,
            'endpoint_host' => $diskName === 's3' ? parse_url((string) config('filesystems.disks.s3.endpoint', ''), PHP_URL_HOST) : null,
            'read_verified' => $readVerified,
            'cleanup_verified' => $cleanupVerified,
            'latency_ms' => round((hrtime(true) - $startedAt) / 1_000_000, 2),
            'checked_at' => now()->toISOString(),
        ];
    }

    public function paymentErrors(string $channel): array
    {
        $prefix = 'apizes.payments.'.$channel.'.';
        $settingPrefix = 'payment.'.$channel.'.';
        $channelName = $channel === 'alipay' ? '支付宝' : '微信支付';
        $fields = $channel === 'alipay'
            ? [
                'app_id' => 'AppID',
                'seller_id' => '商户 PID',
                'private_key' => '应用私钥',
                'public_key' => '支付宝公钥',
                'gateway_url' => '网关地址',
                'notify_url' => '异步通知地址',
            ]
            : [
                'app_id' => 'AppID',
                'merchant_id' => '商户号',
                'serial_no' => '证书序列号',
                'api_v3_key' => 'API v3 密钥',
                'private_key' => '商户私钥',
                'platform_serial_no' => '平台证书序列号',
                'platform_certificate' => '平台证书',
                'gateway_url' => '网关地址',
                'notify_url' => '支付通知地址',
                'refund_notify_url' => '退款通知地址',
            ];

        $errors = [];
        foreach ($fields as $field => $label) {
            // Older installations did not persist seller_id. Keep their
            // configuration probe backwards compatible when AppID is present;
            // notification verification still requires the explicit merchant
            // identity in AlipayGateway.
            if ($channel === 'alipay' && $field === 'seller_id'
                && trim((string) config($prefix.$field, '')) === ''
                && trim((string) config($prefix.'app_id', '')) !== '') {
                continue;
            }
            if (trim((string) config($prefix.$field, '')) === '') {
                $errors[$settingPrefix.$field][] = '请填写'.$channelName.$label;
            }
        }
        if ((bool) config('apizes.payments.bridge_enabled', false)
            && trim((string) config('apizes.payments.callback_secret', '')) === '') {
            $errors['payment.callback_secret'][] = '请填写支付回调密钥';
        }

        $urlFields = $channel === 'wechat'
            ? ['gateway_url', 'notify_url', 'refund_notify_url']
            : ['gateway_url', 'notify_url'];
        foreach ($urlFields as $field) {
            $url = trim((string) config($prefix.$field, ''));
            if ($url !== '' && ! $this->validHttpUrl($url)) {
                $errors[$settingPrefix.$field][] = $channelName.$fields[$field].'格式无效';
            } elseif ($url !== '' && ! str_starts_with(strtolower($url), 'https://')) {
                $errors[$settingPrefix.$field][] = $channelName.$fields[$field].'必须使用 HTTPS';
            }
        }

        $privateKey = trim((string) config($prefix.'private_key', ''));
        if ($privateKey !== '' && ! $this->validPrivateKey($privateKey)) {
            $errors[$settingPrefix.'private_key'][] = $channelName.'私钥格式无效，请填写 PEM 或 Base64 编码的 RSA 私钥';
        }
        if ($channel === 'alipay') {
            $publicKey = trim((string) config($prefix.'public_key', ''));
            if ($publicKey !== '' && ! $this->validPublicKey($publicKey)) {
                $errors[$settingPrefix.'public_key'][] = '支付宝公钥格式无效，请填写 PEM 或 Base64 编码的 RSA 公钥';
            }
        } else {
            $apiV3Key = (string) config($prefix.'api_v3_key', '');
            if ($apiV3Key !== '' && strlen($apiV3Key) !== 32) {
                $errors[$settingPrefix.'api_v3_key'][] = '微信支付 API v3 密钥必须为 32 个字节';
            }
            $certificate = trim((string) config($prefix.'platform_certificate', ''));
            if ($certificate !== '' && @openssl_x509_read($certificate) === false) {
                $errors[$settingPrefix.'platform_certificate'][] = '微信支付平台证书格式无效，请填写 PEM 格式证书';
            }
        }

        return $errors;
    }

    public function paymentStatus(string $channel): array
    {
        $prefix = 'apizes.payments.'.$channel.'.';
        $channelName = $channel === 'alipay' ? '支付宝' : '微信支付';

        $globalEnabled = (bool) config('apizes.payments.enabled', true);
        $channelEnabled = (bool) config($prefix.'enabled', false);
        $products = collect((array) config("apizes.payments.products.{$channel}", []))->map(fn (array $product): array => [
            'code' => (string) ($product['code'] ?? ''),
            'label' => (string) ($product['label'] ?? ''),
            'enabled' => (bool) ($product['enabled'] ?? false),
            'implemented' => (bool) ($product['implemented'] ?? false),
            'available' => $globalEnabled
                && (bool) ($product['implemented'] ?? false)
                && (bool) ($product['enabled'] ?? false)
                && $channelEnabled,
        ])->values()->all();

        return [
            'status' => 'ready',
            'status_text' => $channelName.'配置结构有效',
            'channel' => $channel,
            'channel_name' => $channelName,
            'enabled' => $channelEnabled,
            'global_enabled' => $globalEnabled,
            'products' => $products,
            'gateway_host' => parse_url((string) config($prefix.'gateway_url', ''), PHP_URL_HOST),
            'notify_host' => parse_url((string) config($prefix.'notify_url', ''), PHP_URL_HOST),
            'transaction_created' => false,
            'credentials_exposed' => false,
            'checked_at' => now()->toISOString(),
        ];
    }

    private function validHttpUrl(string $url): bool
    {
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        return in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);
    }

    private function validPrivateKey(string $key): bool
    {
        foreach ([$key, $this->wrapPem($key, 'PRIVATE KEY'), $this->wrapPem($key, 'RSA PRIVATE KEY')] as $candidate) {
            if (@openssl_pkey_get_private($candidate) !== false) {
                return true;
            }
        }
        return false;
    }

    private function validPublicKey(string $key): bool
    {
        foreach ([$key, $this->wrapPem($key, 'PUBLIC KEY')] as $candidate) {
            if (@openssl_pkey_get_public($candidate) !== false) {
                return true;
            }
        }
        return false;
    }

    private function wrapPem(string $value, string $type): string
    {
        $body = preg_replace('/\s+/', '', preg_replace('/-----[^-]+-----/', '', $value) ?? '') ?? '';
        return "-----BEGIN {$type}-----\n".chunk_split($body, 64, "\n")."-----END {$type}-----\n";
    }
}
