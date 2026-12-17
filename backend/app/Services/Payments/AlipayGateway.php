<?php

namespace App\Services\Payments;

use Alipay\EasySDK\Kernel\Config as AlipayConfig;
use Alipay\EasySDK\Kernel\MultipleFactory;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use RuntimeException;
use Throwable;

final class AlipayGateway implements PaymentGateway
{
    public function __construct(
        private readonly ?Closure $executor = null,
        private readonly ?Closure $notificationVerifier = null,
        private readonly ?array $settings = null,
    ) {
    }

    public function channel(): string
    {
        return 'alipay';
    }

    public function createNativePayment(string $outTradeNo, string $subject, string $amount, string $notifyUrl, CarbonImmutable $expiresAt): PaymentResult
    {
        $providerAmount = $this->providerAmount($amount);
        $minutes = max(1, (int) ceil(max(1, now()->diffInSeconds($expiresAt, false)) / 60));
        $data = $this->execute('create', [
            'out_trade_no' => $outTradeNo,
            'subject' => $subject,
            'amount' => $providerAmount,
            'notify_url' => $notifyUrl,
            'timeout_express' => $minutes.'m',
        ], true);
        $this->assertSuccessful($data);
        if ((string) ($data['out_trade_no'] ?? '') !== $outTradeNo || trim((string) ($data['qr_code'] ?? '')) === '') {
            throw $this->invalidResponse();
        }

        return new PaymentResult(
            status: 'pending',
            outTradeNo: $outTradeNo,
            amount: $this->normalizeAmount($providerAmount),
            payUrl: (string) $data['qr_code'],
            expiresAt: $expiresAt,
            summary: $this->summary($data, ['code', 'msg', 'sub_code', 'sub_msg', 'out_trade_no']),
            channel: 'alipay',
        );
    }

    /**
     * Create the signed HTML form used by支付宝电脑网站支付.
     * The SDK returns a complete form body which the console can load in an
     * isolated frame; it is intentionally kept separate from the QR flow.
     */
    public function createPagePayment(string $outTradeNo, string $subject, string $amount, string $notifyUrl, CarbonImmutable $expiresAt): PaymentResult
    {
        $providerAmount = $this->providerAmount($amount);
        $settings = $this->resolvedSettings();
        $returnUrl = trim((string) ($settings['return_url'] ?? config('apizes.payments.return_url', '')));
        if ($returnUrl === '') {
            throw new PaymentGatewayException('PAYMENT_CHANNEL_CONFIGURATION_INVALID', '支付宝电脑网站支付缺少同步跳转地址，请先在系统设置中配置');
        }
        $data = $this->execute('page', [
            'out_trade_no' => $outTradeNo,
            'subject' => $subject,
            'amount' => $providerAmount,
            'notify_url' => $notifyUrl,
            'return_url' => $returnUrl,
        ], true);
        $body = trim((string) ($data['body'] ?? ''));
        if ($body === '' || ! str_contains($body, '<form')) {
            throw $this->invalidResponse();
        }

        return new PaymentResult(
            status: 'pending',
            outTradeNo: $outTradeNo,
            amount: $this->normalizeAmount($providerAmount),
            payUrl: $body,
            expiresAt: $expiresAt,
            summary: ['payment_product' => 'alipay.page'],
            channel: 'alipay',
        );
    }

    public function queryPayment(string $outTradeNo): PaymentResult
    {
        $data = $this->execute('query', ['out_trade_no' => $outTradeNo], false);
        if (($data['sub_code'] ?? null) === 'ACQ.TRADE_NOT_EXIST') {
            return new PaymentResult('not_found', $outTradeNo, '0.000000', summary: $this->summary($data, ['code', 'msg', 'sub_code', 'sub_msg']), channel: 'alipay');
        }
        $this->assertSuccessful($data);
        if ((string) ($data['out_trade_no'] ?? '') !== $outTradeNo) {
            throw $this->invalidResponse();
        }

        return new PaymentResult(
            status: $this->paymentStatus((string) ($data['trade_status'] ?? '')),
            outTradeNo: $outTradeNo,
            amount: isset($data['total_amount']) ? $this->normalizeAmount((string) $data['total_amount']) : '0.000000',
            providerTradeNo: $this->nullableString($data['trade_no'] ?? null),
            occurredAt: $this->parseTime($data['send_pay_date'] ?? null),
            summary: $this->summary($data, ['code', 'msg', 'sub_code', 'sub_msg', 'out_trade_no', 'trade_no', 'trade_status', 'total_amount', 'send_pay_date']),
            channel: 'alipay',
        );
    }

    public function closePayment(string $outTradeNo): PaymentResult
    {
        $data = $this->execute('close', ['out_trade_no' => $outTradeNo], true);
        $this->assertSuccessful($data);
        if (isset($data['out_trade_no']) && (string) $data['out_trade_no'] !== $outTradeNo) {
            throw $this->invalidResponse();
        }

        return new PaymentResult(
            status: 'closed',
            outTradeNo: $outTradeNo,
            amount: '0.000000',
            providerTradeNo: $this->nullableString($data['trade_no'] ?? null),
            summary: $this->summary($data, ['code', 'msg', 'sub_code', 'sub_msg', 'out_trade_no', 'trade_no']),
            channel: 'alipay',
        );
    }

    public function refund(string $outTradeNo, string $outRefundNo, string $amount, string $reason, string $notifyUrl): RefundResult
    {
        $providerAmount = $this->providerAmount($amount);
        $data = $this->execute('refund', [
            'out_trade_no' => $outTradeNo,
            'out_refund_no' => $outRefundNo,
            'amount' => $providerAmount,
            'reason' => $reason,
            'notify_url' => $notifyUrl,
        ], true);
        $this->assertSuccessful($data);
        if ((string) ($data['out_trade_no'] ?? '') !== $outTradeNo) {
            throw $this->invalidResponse();
        }

        return new RefundResult(
            status: 'succeeded',
            outRefundNo: $outRefundNo,
            amount: isset($data['refund_fee']) ? $this->normalizeAmount((string) $data['refund_fee']) : $this->normalizeAmount($providerAmount),
            providerRefundNo: $this->nullableString($data['trade_no'] ?? null),
            occurredAt: $this->parseTime($data['gmt_refund_pay'] ?? null),
            summary: $this->summary($data, ['code', 'msg', 'sub_code', 'sub_msg', 'out_trade_no', 'trade_no', 'fund_change', 'refund_fee', 'gmt_refund_pay']),
            channel: 'alipay',
        );
    }

    public function queryRefund(string $outRefundNo, ?string $outTradeNo = null): RefundResult
    {
        if ($outTradeNo === null || trim($outTradeNo) === '') {
            throw new PaymentGatewayException('PAYMENT_REFUND_REFERENCE_REQUIRED', '查询支付宝退款时缺少原支付单号');
        }
        $data = $this->execute('query_refund', ['out_refund_no' => $outRefundNo, 'out_trade_no' => $outTradeNo], false);
        if (($data['sub_code'] ?? null) === 'ACQ.TRADE_NOT_EXIST') {
            return new RefundResult('not_found', $outRefundNo, '0.000000', summary: $this->summary($data, ['code', 'msg', 'sub_code', 'sub_msg']), channel: 'alipay');
        }
        $this->assertSuccessful($data);
        if ((string) ($data['out_request_no'] ?? '') !== $outRefundNo || (string) ($data['out_trade_no'] ?? '') !== $outTradeNo) {
            throw $this->invalidResponse();
        }

        return new RefundResult(
            status: $this->refundStatus((string) ($data['refund_status'] ?? '')),
            outRefundNo: $outRefundNo,
            amount: isset($data['refund_amount']) ? $this->normalizeAmount((string) $data['refund_amount']) : '0.000000',
            providerRefundNo: $this->nullableString($data['trade_no'] ?? null),
            occurredAt: $this->parseTime($data['gmt_refund_pay'] ?? null),
            summary: $this->summary($data, ['code', 'msg', 'sub_code', 'sub_msg', 'out_request_no', 'out_trade_no', 'trade_no', 'refund_amount', 'refund_status', 'gmt_refund_pay']),
            channel: 'alipay',
        );
    }

    public function parsePaymentNotification(Request $request): PaymentResult
    {
        $parameters = $request->request->all();
        $this->verifyNotification($parameters);
        $this->assertNotificationIdentity($parameters);
        $outTradeNo = trim((string) ($parameters['out_trade_no'] ?? ''));
        $tradeNo = trim((string) ($parameters['trade_no'] ?? ''));
        if ($outTradeNo === '' || $tradeNo === '') {
            throw new PaymentGatewayException('PAYMENT_NOTIFICATION_INVALID', '支付宝支付通知缺少订单标识');
        }

        return new PaymentResult(
            status: $this->paymentStatus((string) ($parameters['trade_status'] ?? '')),
            outTradeNo: $outTradeNo,
            amount: $this->notificationAmount($parameters['total_amount'] ?? null),
            providerTradeNo: $tradeNo,
            notificationId: $this->nullableString($parameters['notify_id'] ?? null),
            occurredAt: $this->parseTime($parameters['gmt_payment'] ?? null),
            summary: $this->summary($parameters, ['notify_id', 'out_trade_no', 'trade_no', 'trade_status', 'total_amount', 'gmt_payment']),
            channel: 'alipay',
        );
    }

    public function parseRefundNotification(Request $request): RefundResult
    {
        $parameters = $request->request->all();
        $this->verifyNotification($parameters);
        $this->assertNotificationIdentity($parameters);
        $outRefundNo = trim((string) ($parameters['out_biz_no'] ?? $parameters['out_request_no'] ?? ''));
        if ($outRefundNo === '') {
            throw new PaymentGatewayException('PAYMENT_NOTIFICATION_INVALID', '支付宝退款通知缺少退款单号');
        }

        return new RefundResult(
            status: $this->refundStatus((string) ($parameters['refund_status'] ?? '')),
            outRefundNo: $outRefundNo,
            amount: $this->notificationAmount($parameters['refund_fee'] ?? null),
            providerRefundNo: $this->nullableString($parameters['trade_no'] ?? null),
            notificationId: $this->nullableString($parameters['notify_id'] ?? null),
            occurredAt: $this->parseTime($parameters['gmt_refund'] ?? null),
            summary: $this->summary($parameters, ['notify_id', 'out_biz_no', 'out_request_no', 'out_trade_no', 'trade_no', 'refund_status', 'refund_fee', 'gmt_refund']),
            channel: 'alipay',
        );
    }

    /** @return array<string, mixed> */
    private function execute(string $operation, array $payload, bool $unknownResult): array
    {
        $settings = $this->resolvedSettings();
        $this->requireSettings($settings, ['app_id', 'seller_id', 'private_key', 'public_key', 'gateway_url']);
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
                '支付宝服务暂时不可用，请稍后查询支付结果',
                true,
                $unknownResult,
                $exception,
            );
        }
    }

    /** @return array<string, mixed> */
    private function executeSdk(string $operation, array $payload, array $settings): array
    {
        MultipleFactory::setOptions($this->sdkConfig($settings));
        $response = match ($operation) {
            'create' => MultipleFactory::payment()->faceToFace()
                ->asyncNotify((string) $payload['notify_url'])
                ->optional('seller_id', (string) $settings['seller_id'])
                ->optional('timeout_express', (string) $payload['timeout_express'])
                ->preCreate((string) $payload['subject'], (string) $payload['out_trade_no'], (string) $payload['amount']),
            'query' => MultipleFactory::payment()->common()->query((string) $payload['out_trade_no']),
            'close' => MultipleFactory::payment()->common()->close((string) $payload['out_trade_no']),
            'refund' => MultipleFactory::payment()->common()
                ->optional('out_request_no', (string) $payload['out_refund_no'])
                ->optional('refund_reason', (string) $payload['reason'])
                ->refund((string) $payload['out_trade_no'], (string) $payload['amount']),
            'query_refund' => MultipleFactory::payment()->common()->queryRefund((string) $payload['out_trade_no'], (string) $payload['out_refund_no']),
            'page' => MultipleFactory::payment()->page()
                ->asyncNotify((string) $payload['notify_url'])
                ->pay(
                    (string) $payload['subject'],
                    (string) $payload['out_trade_no'],
                    (string) $payload['amount'],
                    (string) $payload['return_url'],
                ),
            default => throw new RuntimeException('unsupported operation'),
        };

        return method_exists($response, 'toMap') ? $response->toMap() : throw new RuntimeException('invalid response');
    }

    private function verifyNotification(array $parameters): void
    {
        $settings = $this->resolvedSettings();
        $this->requireSettings($settings, ['app_id', 'seller_id', 'public_key']);
        try {
            if ($this->notificationVerifier !== null) {
                $valid = (bool) ($this->notificationVerifier)($parameters, $settings);
            } else {
                $this->requireSettings($settings, ['private_key', 'gateway_url']);
                MultipleFactory::setOptions($this->sdkConfig($settings));
                $valid = (bool) MultipleFactory::payment()->common()->verifyNotify($parameters);
            }
        } catch (Throwable $exception) {
            throw new PaymentGatewayException('PAYMENT_NOTIFICATION_SIGNATURE_INVALID', '支付宝通知签名校验失败', false, false, $exception);
        }
        if (! $valid) {
            throw new PaymentGatewayException('PAYMENT_NOTIFICATION_SIGNATURE_INVALID', '支付宝通知签名校验失败');
        }
    }

    private function assertNotificationIdentity(array $parameters): void
    {
        $settings = $this->resolvedSettings();
        if (! hash_equals((string) $settings['app_id'], (string) ($parameters['app_id'] ?? ''))
            || ! hash_equals((string) $settings['seller_id'], (string) ($parameters['seller_id'] ?? ''))) {
            throw new PaymentGatewayException('PAYMENT_NOTIFICATION_IDENTITY_MISMATCH', '支付宝通知的应用或商户身份不匹配');
        }
    }

    private function sdkConfig(array $settings): AlipayConfig
    {
        $url = parse_url((string) $settings['gateway_url']);
        if (! is_array($url) || empty($url['scheme']) || empty($url['host'])) {
            throw new PaymentGatewayException('PAYMENT_CHANNEL_CONFIGURATION_INVALID', '支付宝网关地址配置无效');
        }
        $config = new AlipayConfig;
        $config->protocol = (string) $url['scheme'];
        $config->gatewayHost = (string) $url['host'].(isset($url['port']) ? ':'.$url['port'] : '');
        $config->appId = (string) $settings['app_id'];
        $config->signType = (string) ($settings['sign_type'] ?? 'RSA2');
        $config->merchantPrivateKey = $this->stripPem((string) $settings['private_key']);
        $config->alipayPublicKey = $this->stripPem((string) $settings['public_key']);
        $config->notifyUrl = (string) ($settings['notify_url'] ?? '');

        return $config;
    }

    private function paymentStatus(string $status): string
    {
        return match ($status) {
            'TRADE_SUCCESS', 'TRADE_FINISHED' => 'paid',
            'WAIT_BUYER_PAY' => 'pending',
            'TRADE_CLOSED' => 'closed',
            default => 'unknown',
        };
    }

    private function refundStatus(string $status): string
    {
        return match ($status) {
            'REFUND_SUCCESS', 'SUCCESS' => 'succeeded',
            'REFUND_CLOSED', 'CLOSED' => 'closed',
            'REFUND_FAIL', 'FAILED' => 'failed',
            default => 'processing',
        };
    }

    private function assertSuccessful(array $data): void
    {
        if ((string) ($data['code'] ?? '') !== '10000') {
            throw new PaymentGatewayException('PAYMENT_GATEWAY_REJECTED', '支付宝拒绝了本次支付请求');
        }
    }

    private function providerAmount(string $amount): string
    {
        return bcdiv((string) PaymentAmount::toFen($amount), '100', 2);
    }

    private function normalizeAmount(string $amount): string
    {
        try {
            return PaymentAmount::fromFen(PaymentAmount::toFen($amount));
        } catch (Throwable $exception) {
            throw new PaymentGatewayException('PAYMENT_GATEWAY_RESPONSE_INVALID', '支付宝返回的金额格式无效', false, false, $exception);
        }
    }

    private function notificationAmount(mixed $amount): string
    {
        try {
            return PaymentAmount::fromFen(PaymentAmount::toFen((string) $amount));
        } catch (Throwable $exception) {
            throw new PaymentGatewayException('PAYMENT_NOTIFICATION_AMOUNT_INVALID', '支付宝通知的金额格式无效', false, false, $exception);
        }
    }

    private function invalidResponse(): PaymentGatewayException
    {
        return new PaymentGatewayException('PAYMENT_GATEWAY_RESPONSE_INVALID', '支付宝返回的数据无法校验');
    }

    private function parseTime(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }
        try {
            return CarbonImmutable::parse($value, config('app.timezone', 'Asia/Shanghai'));
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array<string, mixed> */
    private function resolvedSettings(): array
    {
        return $this->settings ?? (array) config('apizes.payments.alipay', []);
    }

    private function requireSettings(array $settings, array $keys): void
    {
        foreach ($keys as $key) {
            if (trim((string) ($settings[$key] ?? '')) === '') {
                throw new PaymentGatewayException('PAYMENT_CHANNEL_CONFIGURATION_INVALID', '支付宝配置不完整，请先在系统设置中补充');
            }
        }
    }

    private function stripPem(string $value): string
    {
        return preg_replace('/-----BEGIN [^-]+-----|-----END [^-]+-----|\s+/', '', $value) ?? '';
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
