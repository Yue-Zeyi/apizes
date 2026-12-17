<?php

namespace App\Services\Payments;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Throwable;
use WeChatPay\Builder;
use WeChatPay\Crypto\AesGcm;
use WeChatPay\Crypto\Rsa;
use WeChatPay\Formatter;

final class WechatPayGateway implements PaymentGateway
{
    public function __construct(
        private readonly ?Closure $executor = null,
        private readonly ?array $settings = null,
    ) {
    }

    public function channel(): string
    {
        return 'wechat';
    }

    public function createNativePayment(string $outTradeNo, string $subject, string $amount, string $notifyUrl, CarbonImmutable $expiresAt): PaymentResult
    {
        $total = PaymentAmount::toFen($amount);
        $data = $this->execute('create', [
            'mchid' => $this->setting('merchant_id'),
            'appid' => $this->setting('app_id'),
            'out_trade_no' => $outTradeNo,
            'description' => $subject,
            'notify_url' => $notifyUrl,
            'time_expire' => $expiresAt->toIso8601String(),
            'amount' => ['total' => $total, 'currency' => 'CNY'],
        ], true);
        $payUrl = trim((string) ($data['code_url'] ?? ''));
        if ($payUrl === '') {
            throw $this->invalidResponse();
        }

        return new PaymentResult(
            status: 'pending',
            outTradeNo: $outTradeNo,
            amount: PaymentAmount::fromFen($total),
            payUrl: $payUrl,
            expiresAt: $expiresAt,
            summary: $this->summary($data, ['prepay_id']),
            channel: 'wechat',
        );
    }

    public function queryPayment(string $outTradeNo): PaymentResult
    {
        $data = $this->execute('query', ['out_trade_no' => $outTradeNo, 'mchid' => $this->setting('merchant_id')], false);
        if ((string) ($data['out_trade_no'] ?? '') !== $outTradeNo) {
            throw $this->invalidResponse();
        }
        $amount = isset($data['amount']) ? $this->paymentAmount((array) $data['amount'], false) : '0.000000';

        return new PaymentResult(
            status: $this->paymentStatus((string) ($data['trade_state'] ?? '')),
            outTradeNo: $outTradeNo,
            amount: $amount,
            providerTradeNo: $this->nullableString($data['transaction_id'] ?? null),
            occurredAt: $this->parseTime($data['success_time'] ?? null),
            summary: $this->summary($data, ['out_trade_no', 'transaction_id', 'trade_state', 'trade_state_desc', 'success_time', 'amount']),
            channel: 'wechat',
        );
    }

    public function closePayment(string $outTradeNo): PaymentResult
    {
        $data = $this->execute('close', ['out_trade_no' => $outTradeNo, 'mchid' => $this->setting('merchant_id')], true);

        return new PaymentResult(
            status: 'closed',
            outTradeNo: $outTradeNo,
            amount: '0.000000',
            summary: $this->summary($data, ['code', 'message']),
            channel: 'wechat',
        );
    }

    public function refund(string $outTradeNo, string $outRefundNo, string $amount, string $reason, string $notifyUrl): RefundResult
    {
        $refund = PaymentAmount::toFen($amount);
        $data = $this->execute('refund', [
            'out_trade_no' => $outTradeNo,
            'out_refund_no' => $outRefundNo,
            'reason' => $reason,
            'notify_url' => $notifyUrl,
            'amount' => ['refund' => $refund, 'total' => $refund, 'currency' => 'CNY'],
        ], true);
        if ((string) ($data['out_refund_no'] ?? '') !== $outRefundNo) {
            throw $this->invalidResponse();
        }

        return new RefundResult(
            status: $this->refundStatus((string) ($data['status'] ?? '')),
            outRefundNo: $outRefundNo,
            amount: isset($data['amount']) ? $this->refundAmount((array) $data['amount'], false) : PaymentAmount::fromFen($refund),
            providerRefundNo: $this->nullableString($data['refund_id'] ?? null),
            occurredAt: $this->parseTime($data['success_time'] ?? null),
            summary: $this->summary($data, ['out_refund_no', 'refund_id', 'status', 'success_time', 'amount']),
            channel: 'wechat',
        );
    }

    public function queryRefund(string $outRefundNo, ?string $outTradeNo = null): RefundResult
    {
        $data = $this->execute('query_refund', ['out_refund_no' => $outRefundNo], false);
        if ((string) ($data['out_refund_no'] ?? '') !== $outRefundNo) {
            throw $this->invalidResponse();
        }

        return new RefundResult(
            status: $this->refundStatus((string) ($data['status'] ?? '')),
            outRefundNo: $outRefundNo,
            amount: isset($data['amount']) ? $this->refundAmount((array) $data['amount'], false) : '0.000000',
            providerRefundNo: $this->nullableString($data['refund_id'] ?? null),
            occurredAt: $this->parseTime($data['success_time'] ?? null),
            summary: $this->summary($data, ['out_refund_no', 'refund_id', 'status', 'success_time', 'amount']),
            channel: 'wechat',
        );
    }

    public function parsePaymentNotification(Request $request): PaymentResult
    {
        [$notification, $resource] = $this->decryptNotification($request);
        $this->assertPaymentIdentity($resource);
        $outTradeNo = trim((string) ($resource['out_trade_no'] ?? ''));
        $providerTradeNo = trim((string) ($resource['transaction_id'] ?? ''));
        if ($outTradeNo === '' || $providerTradeNo === '') {
            throw new PaymentGatewayException('PAYMENT_NOTIFICATION_INVALID', '微信支付通知缺少订单标识');
        }

        return new PaymentResult(
            status: $this->paymentStatus((string) ($resource['trade_state'] ?? '')),
            outTradeNo: $outTradeNo,
            amount: $this->paymentAmount((array) ($resource['amount'] ?? []), true),
            providerTradeNo: $providerTradeNo,
            notificationId: $this->nullableString($notification['id'] ?? null),
            occurredAt: $this->parseTime($resource['success_time'] ?? null),
            summary: $this->summary($resource, ['out_trade_no', 'transaction_id', 'trade_state', 'trade_state_desc', 'success_time', 'amount']),
            channel: 'wechat',
        );
    }

    public function parseRefundNotification(Request $request): RefundResult
    {
        [$notification, $resource] = $this->decryptNotification($request);
        $this->assertRefundIdentity($resource);
        $outRefundNo = trim((string) ($resource['out_refund_no'] ?? ''));
        if ($outRefundNo === '') {
            throw new PaymentGatewayException('PAYMENT_NOTIFICATION_INVALID', '微信退款通知缺少退款单号');
        }

        return new RefundResult(
            status: $this->refundStatus((string) ($resource['refund_status'] ?? '')),
            outRefundNo: $outRefundNo,
            amount: $this->refundAmount((array) ($resource['amount'] ?? []), true),
            providerRefundNo: $this->nullableString($resource['refund_id'] ?? null),
            notificationId: $this->nullableString($notification['id'] ?? null),
            occurredAt: $this->parseTime($resource['success_time'] ?? null),
            summary: $this->summary($resource, ['out_trade_no', 'transaction_id', 'out_refund_no', 'refund_id', 'refund_status', 'success_time', 'amount']),
            channel: 'wechat',
        );
    }

    /** @return array<string, mixed> */
    private function execute(string $operation, array $payload, bool $unknownResult): array
    {
        $settings = $this->resolvedSettings();
        $this->requireSettings($settings, ['app_id', 'merchant_id', 'serial_no', 'api_v3_key', 'private_key', 'platform_serial_no', 'platform_certificate', 'gateway_url']);
        try {
            $result = $this->executor !== null
                ? ($this->executor)($operation, $payload, $settings)
                : $this->executeSdk($operation, $payload, $settings);
            if (! is_array($result)) {
                throw new RuntimeException('invalid response');
            }

            return $result;
        } catch (PaymentGatewayException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new PaymentGatewayException(
                'PAYMENT_GATEWAY_UNAVAILABLE',
                '微信支付服务暂时不可用，请稍后查询支付结果',
                true,
                $unknownResult,
                $exception,
            );
        }
    }

    /** @return array<string, mixed> */
    private function executeSdk(string $operation, array $payload, array $settings): array
    {
        $client = Builder::factory([
            'mchid' => (string) $settings['merchant_id'],
            'serial' => (string) $settings['serial_no'],
            'privateKey' => Rsa::from((string) $settings['private_key'], Rsa::KEY_TYPE_PRIVATE),
            'certs' => [
                (string) $settings['platform_serial_no'] => Rsa::from((string) $settings['platform_certificate'], Rsa::KEY_TYPE_PUBLIC),
            ],
            'base_uri' => rtrim((string) $settings['gateway_url'], '/').'/',
            'connect_timeout' => max(1, (int) config('apizes.payments.connect_timeout_seconds', 3)),
            'timeout' => max(1, (int) config('apizes.payments.request_timeout_seconds', 10)),
        ]);
        $response = match ($operation) {
            'create' => $client->chain('v3/pay/transactions/native')->post(['json' => $payload]),
            'query' => $client->chain('v3/pay/transactions/out-trade-no')->chain('_out_trade_no_')->get([
                'out_trade_no' => (string) $payload['out_trade_no'],
                'query' => ['mchid' => (string) $payload['mchid']],
            ]),
            'close' => $client->chain('v3/pay/transactions/out-trade-no')->chain('_out_trade_no_')->chain('close')->post([
                'out_trade_no' => (string) $payload['out_trade_no'],
                'json' => ['mchid' => (string) $payload['mchid']],
            ]),
            'refund' => $client->chain('v3/refund/domestic/refunds')->post(['json' => $payload]),
            'query_refund' => $client->chain('v3/refund/domestic/refunds')->chain('_out_refund_no_')->get([
                'out_refund_no' => (string) $payload['out_refund_no'],
            ]),
            default => throw new RuntimeException('unsupported operation'),
        };

        return $this->decodeResponse($response);
    }

    /** @return array{array<string, mixed>, array<string, mixed>} */
    private function decryptNotification(Request $request): array
    {
        $settings = $this->resolvedSettings();
        $this->requireSettings($settings, ['app_id', 'merchant_id', 'api_v3_key', 'platform_serial_no', 'platform_certificate']);
        $serial = trim((string) $request->header('Wechatpay-Serial', ''));
        if ($serial === '' || ! hash_equals((string) $settings['platform_serial_no'], $serial)) {
            throw new PaymentGatewayException('PAYMENT_NOTIFICATION_CERTIFICATE_MISMATCH', '微信支付通知的平台证书序列号不匹配');
        }
        $timestamp = trim((string) $request->header('Wechatpay-Timestamp', ''));
        $nonce = trim((string) $request->header('Wechatpay-Nonce', ''));
        $signature = trim((string) $request->header('Wechatpay-Signature', ''));
        $body = $request->getContent();
        $tolerance = max(60, (int) config('apizes.payments.callback_tolerance_seconds', 300));
        if (! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > $tolerance || $nonce === '' || $signature === '' || $body === '') {
            throw new PaymentGatewayException('PAYMENT_NOTIFICATION_TIMESTAMP_INVALID', '微信支付通知时间戳或签名头无效');
        }
        try {
            $publicKey = Rsa::from((string) $settings['platform_certificate'], Rsa::KEY_TYPE_PUBLIC);
            $valid = Rsa::verify(Formatter::joinedByLineFeed($timestamp, $nonce, $body), $signature, $publicKey);
        } catch (Throwable $exception) {
            throw new PaymentGatewayException('PAYMENT_NOTIFICATION_SIGNATURE_INVALID', '微信支付通知签名校验失败', false, false, $exception);
        }
        if (! $valid) {
            throw new PaymentGatewayException('PAYMENT_NOTIFICATION_SIGNATURE_INVALID', '微信支付通知签名校验失败');
        }
        try {
            $notification = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
            $encrypted = (array) ($notification['resource'] ?? []);
            if (($encrypted['algorithm'] ?? null) !== 'AEAD_AES_256_GCM') {
                throw new RuntimeException('unsupported algorithm');
            }
            $plain = AesGcm::decrypt(
                (string) ($encrypted['ciphertext'] ?? ''),
                (string) $settings['api_v3_key'],
                (string) ($encrypted['nonce'] ?? ''),
                (string) ($encrypted['associated_data'] ?? ''),
            );
            $resource = json_decode($plain, true, 64, JSON_THROW_ON_ERROR);
            if (! is_array($notification) || ! is_array($resource)) {
                throw new RuntimeException('invalid notification');
            }

            return [$notification, $resource];
        } catch (Throwable $exception) {
            throw new PaymentGatewayException('PAYMENT_NOTIFICATION_DECRYPTION_FAILED', '微信支付通知解密失败', false, false, $exception);
        }
    }

    private function assertPaymentIdentity(array $resource): void
    {
        if (! hash_equals($this->setting('merchant_id'), (string) ($resource['mchid'] ?? ''))
            || ! hash_equals($this->setting('app_id'), (string) ($resource['appid'] ?? ''))) {
            throw new PaymentGatewayException('PAYMENT_NOTIFICATION_IDENTITY_MISMATCH', '微信支付通知的应用或商户身份不匹配');
        }
    }

    private function assertRefundIdentity(array $resource): void
    {
        if (! hash_equals($this->setting('merchant_id'), (string) ($resource['mchid'] ?? ''))) {
            throw new PaymentGatewayException('PAYMENT_NOTIFICATION_IDENTITY_MISMATCH', '微信退款通知的商户身份不匹配');
        }
    }

    private function paymentAmount(array $amount, bool $notification): string
    {
        $code = $notification ? 'PAYMENT_NOTIFICATION_AMOUNT_MISMATCH' : 'PAYMENT_GATEWAY_RESPONSE_INVALID';
        $message = $notification ? '微信支付通知的金额或币种无效' : '微信支付返回的金额或币种无效';
        $total = $amount['total'] ?? null;
        $currency = strtoupper((string) ($amount['currency'] ?? 'CNY'));
        $payerCurrency = strtoupper((string) ($amount['payer_currency'] ?? 'CNY'));
        if (! is_int($total) || $total <= 0 || $currency !== 'CNY' || $payerCurrency !== 'CNY') {
            throw new PaymentGatewayException($code, $message);
        }

        return PaymentAmount::fromFen($total);
    }

    private function refundAmount(array $amount, bool $notification): string
    {
        $code = $notification ? 'PAYMENT_NOTIFICATION_AMOUNT_MISMATCH' : 'PAYMENT_GATEWAY_RESPONSE_INVALID';
        $message = $notification ? '微信退款通知的金额无效' : '微信支付返回的退款金额无效';
        $refund = $amount['refund'] ?? null;
        $currency = strtoupper((string) ($amount['currency'] ?? 'CNY'));
        if (! is_int($refund) || $refund <= 0 || $currency !== 'CNY') {
            throw new PaymentGatewayException($code, $message);
        }

        return PaymentAmount::fromFen($refund);
    }

    /** @return array<string, mixed> */
    private function decodeResponse(ResponseInterface $response): array
    {
        $body = trim((string) $response->getBody());
        if ($body === '') {
            return [];
        }
        $decoded = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
        return is_array($decoded) ? $decoded : throw new RuntimeException('invalid response');
    }

    private function paymentStatus(string $status): string
    {
        return match ($status) {
            'SUCCESS' => 'paid',
            'NOTPAY', 'USERPAYING' => 'pending',
            'CLOSED', 'REVOKED' => 'closed',
            'PAYERROR' => 'failed',
            default => 'unknown',
        };
    }

    private function refundStatus(string $status): string
    {
        return match ($status) {
            'SUCCESS' => 'succeeded',
            'PROCESSING' => 'processing',
            'CLOSED' => 'closed',
            'ABNORMAL', 'FAILED' => 'failed',
            default => 'processing',
        };
    }

    private function invalidResponse(): PaymentGatewayException
    {
        return new PaymentGatewayException('PAYMENT_GATEWAY_RESPONSE_INVALID', '微信支付返回的数据无法校验');
    }

    private function parseTime(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }
        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }

    private function setting(string $key): string
    {
        return (string) ($this->resolvedSettings()[$key] ?? '');
    }

    /** @return array<string, mixed> */
    private function resolvedSettings(): array
    {
        return $this->settings ?? (array) config('apizes.payments.wechat', []);
    }

    private function requireSettings(array $settings, array $keys): void
    {
        foreach ($keys as $key) {
            if (trim((string) ($settings[$key] ?? '')) === '') {
                throw new PaymentGatewayException('PAYMENT_CHANNEL_CONFIGURATION_INVALID', '微信支付配置不完整，请先在系统设置中补充');
            }
        }
    }

    private function nullableString(mixed $value): ?string
    {
        $value = trim((string) $value);
        return $value === '' ? null : $value;
    }

    /** @return array<string, mixed> */
    private function summary(array $data, array $keys): array
    {
        return array_intersect_key($data, array_fill_keys($keys, true));
    }
}
