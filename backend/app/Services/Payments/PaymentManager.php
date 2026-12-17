<?php

namespace App\Services\Payments;

final class PaymentManager
{
    /** @var array<string, PaymentGateway> */
    private array $gateways;

    /** @param array<string, PaymentGateway> $gateways */
    public function __construct(array $gateways = [])
    {
        $this->gateways = $gateways;
    }

    public function gateway(string $channel): PaymentGateway
    {
        $channel = strtolower(trim($channel));
        if (! in_array($channel, ['alipay', 'wechat'], true)) {
            throw new PaymentGatewayException('PAYMENT_CHANNEL_UNSUPPORTED', '不支持该支付渠道');
        }
        if (! (bool) config("apizes.payments.{$channel}.enabled", false)) {
            throw new PaymentGatewayException('PAYMENT_CHANNEL_DISABLED', $channel === 'alipay' ? '支付宝支付尚未启用' : '微信支付尚未启用');
        }

        $gateway = $this->gateways[$channel] ?? match ($channel) {
            'alipay' => app(AlipayGateway::class),
            'wechat' => app(WechatPayGateway::class),
        };
        if ($gateway->channel() !== $channel) {
            throw new PaymentGatewayException('PAYMENT_CHANNEL_CONFIGURATION_INVALID', '支付渠道配置不正确');
        }

        return $gateway;
    }

    /** @return array{code:string,channel:string,label:string,enabled:bool,implemented:bool,credential_keys:array<int,string>}|null */
    public function product(string $productCode): ?array
    {
        $productCode = strtolower(trim($productCode));
        foreach ((array) config('apizes.payments.products', []) as $channel => $products) {
            foreach ((array) $products as $product) {
                if (($product['code'] ?? '') === $productCode) {
                    return [
                        'code' => $productCode,
                        'channel' => (string) $channel,
                        'label' => (string) ($product['label'] ?? $productCode),
                        'enabled' => (bool) ($product['enabled'] ?? false),
                        'implemented' => (bool) ($product['implemented'] ?? false),
                        'credential_keys' => array_values(array_map(
                            static fn (mixed $key): string => (string) $key,
                            is_array($product['credential_keys'] ?? null)
                                ? $product['credential_keys']
                                : array_keys($this->channelCredentialRequirements((string) $channel))
                        )),
                    ];
                }
            }
        }

        return null;
    }

    public function isProductEnabled(string $productCode): bool
    {
        $product = $this->product($productCode);
        return $product !== null
            && $product['implemented']
            && $product['enabled']
            && (bool) config("apizes.payments.{$product['channel']}.enabled", false)
            && (bool) config('apizes.payments.enabled', true);
    }

    /**
     * Return the payment capability matrix consumed by the console.
     * Product availability is deliberately derived in one place so every
     * checkout surface hides products that cannot be ordered.
     *
     * @return array{enabled:bool,default_channel:string,demo_enabled:bool,channels:array<int,array<string,mixed>>}
     */
    public function capabilities(): array
    {
        $globalEnabled = (bool) config('apizes.payments.enabled', true);
        $channels = [];
        foreach ((array) config('apizes.payments.products', []) as $channel => $products) {
            $channelEnabled = (bool) config("apizes.payments.{$channel}.enabled", false);
            $credential = $this->credentialState((string) $channel);
            $channelProducts = [];
            foreach ((array) $products as $product) {
                $code = strtolower(trim((string) ($product['code'] ?? '')));
                if ($code === '') {
                    continue;
                }
                $implemented = (bool) ($product['implemented'] ?? false);
                $enabled = (bool) ($product['enabled'] ?? false);
                $credentialKeys = is_array($product['credential_keys'] ?? null)
                    ? array_values(array_map(static fn (mixed $key): string => (string) $key, $product['credential_keys']))
                    : array_keys($this->channelCredentialRequirements((string) $channel));
                $productCredential = $this->credentialState((string) $channel, $credentialKeys);
                // `available` is kept as the backwards-compatible permission
                // signal. `orderable` additionally proves that all merchant
                // credentials required by the selected native product exist.
                $available = $globalEnabled && $channelEnabled && $implemented && $enabled;
                $orderable = $available && $productCredential['ready'];
                $channelProducts[] = [
                    'code' => $code,
                    'label' => (string) ($product['label'] ?? $code),
                    'enabled' => $enabled,
                    'implemented' => $implemented,
                    'available' => $available,
                    'orderable' => $orderable,
                    'credential_ready' => $productCredential['ready'],
                    'missing_credentials' => $productCredential['missing'],
                    'status_text' => ! $implemented
                        ? '暂未接入'
                        : (! $globalEnabled ? '在线支付已关闭' : (! $channelEnabled ? '渠道未启用' : (! $enabled ? '产品未授权' : (! $productCredential['ready'] ? '商户凭证待完善' : '可下单')))),
                ];
            }
            $channels[] = [
                'code' => (string) $channel,
                'name' => $channel === 'alipay' ? '支付宝' : '微信支付',
                'enabled' => $channelEnabled,
                'credential_ready' => $credential['ready'],
                'credential_status_text' => $credential['status_text'],
                'missing_credentials' => $credential['missing'],
                'products' => $channelProducts,
            ];
        }

        return [
            'enabled' => $globalEnabled,
            'default_channel' => (string) config('apizes.payments.default_channel', 'alipay'),
            'demo_enabled' => (bool) config('apizes.payments.demo_enabled', false),
            'channels' => $channels,
        ];
    }

    /** @throws PaymentGatewayException */
    public function assertProductAvailable(string $productCode): array
    {
        $product = $this->product($productCode);
        if ($product === null) {
            throw new PaymentGatewayException('PAYMENT_PRODUCT_UNSUPPORTED', '不支持该支付产品');
        }
        if (! $product['implemented']) {
            throw new PaymentGatewayException('PAYMENT_PRODUCT_UNSUPPORTED', $product['label'].'暂未接入');
        }
        if (! (bool) config('apizes.payments.enabled', true)) {
            throw new PaymentGatewayException('PAYMENT_NOT_CONFIGURED', '在线支付已关闭');
        }
        if (! (bool) config("apizes.payments.{$product['channel']}.enabled", false)) {
            throw new PaymentGatewayException('PAYMENT_CHANNEL_DISABLED', $product['channel'] === 'alipay' ? '支付宝支付尚未启用' : '微信支付尚未启用');
        }
        if (! $product['enabled']) {
            throw new PaymentGatewayException('PAYMENT_PRODUCT_DISABLED', $product['label'].'尚未启用');
        }
        // Keep the API fail-closed when a caller bypasses the console UI. Test
        // and injected gateways may intentionally provide their own transport
        // and therefore do not need production merchant credentials.
        if (! $this->credentialState($product['channel'], $product['credential_keys'])['ready']
            && ! array_key_exists($product['channel'], $this->gateways)) {
            throw new PaymentGatewayException(
                'PAYMENT_CHANNEL_NOT_CONFIGURED',
                ($product['channel'] === 'alipay' ? '支付宝' : '微信支付').'商户凭证未完整配置'
            );
        }

        return $product;
    }

    public function gatewayForProduct(string $productCode): PaymentGateway
    {
        $product = $this->assertProductAvailable($productCode);
        return $this->gateway($product['channel']);
    }

    /**
     * Check only whether a channel has the credentials needed by its native
     * gateway. Values are never returned, only labels for missing fields.
     *
     * @return array{ready:bool,status_text:string,missing:array<int,string>}
     */
    private function credentialState(string $channel, ?array $keys = null): array
    {
        $required = $this->channelCredentialRequirements($channel);
        if ($keys !== null) {
            $required = array_intersect_key($required, array_flip($keys));
            if (in_array('return_url', $keys, true) && $channel === 'alipay') {
                $required['return_url'] = '同步跳转地址';
            }
        }
        $missing = [];
        foreach ($required as $key => $label) {
            $value = $key === 'return_url' && $channel === 'alipay'
                ? config('apizes.payments.return_url', '')
                : config("apizes.payments.{$channel}.{$key}", '');
            if (trim((string) $value) === '') {
                $missing[] = $label;
            }
        }

        return [
            'ready' => $missing === [],
            'status_text' => $missing === [] ? '商户凭证已完整配置' : '待补全：'.implode('、', $missing),
            'missing' => $missing,
        ];
    }

    /** @return array<string, string> */
    private function channelCredentialRequirements(string $channel): array
    {
        return $channel === 'alipay'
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
            ];
    }
}
