<?php

namespace Tests\Unit;

use App\Services\Payments\PaymentGatewayException;
use App\Services\Payments\WechatPayGateway;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use RuntimeException;
use Tests\TestCase;
use WeChatPay\Crypto\AesGcm;
use WeChatPay\Crypto\Rsa;
use WeChatPay\Formatter;

class WechatPayGatewayTest extends TestCase
{
    private mixed $platformPrivateKey;

    private string $platformPublicKey;

    private string $apiV3Key = '12345678901234567890123456789012';

    protected function setUp(): void
    {
        parent::setUp();
        $this->platformPrivateKey = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->assertNotFalse($this->platformPrivateKey);
        $details = openssl_pkey_get_details($this->platformPrivateKey);
        $this->assertIsArray($details);
        $this->platformPublicKey = (string) $details['key'];
    }

    public function test_it_maps_native_query_close_refund_and_refund_query_results(): void
    {
        $calls = [];
        $executor = function (string $operation, array $payload) use (&$calls): array {
            $calls[] = [$operation, $payload];

            return match ($operation) {
                'create' => ['code_url' => 'weixin://wxpay/bizpayurl?pr=PAY_1'],
                'query' => [
                    'out_trade_no' => 'PAY_1', 'transaction_id' => 'WX_1', 'trade_state' => 'SUCCESS',
                    'success_time' => '2026-08-30T10:11:12+08:00',
                    'amount' => ['total' => 1001, 'payer_total' => 1001, 'currency' => 'CNY'],
                ],
                'close' => [],
                'refund' => [
                    'out_refund_no' => 'REF_1', 'refund_id' => 'WX_REF_1', 'status' => 'PROCESSING',
                    'amount' => ['refund' => 1001, 'total' => 1001, 'currency' => 'CNY'],
                ],
                'query_refund' => [
                    'out_refund_no' => 'REF_1', 'refund_id' => 'WX_REF_1', 'status' => 'SUCCESS',
                    'success_time' => '2026-08-30T10:12:13+08:00',
                    'amount' => ['refund' => 1001, 'total' => 1001, 'currency' => 'CNY'],
                ],
                default => throw new RuntimeException('unexpected operation'),
            };
        };
        $gateway = $this->gateway($executor);
        $expiresAt = CarbonImmutable::parse('2026-08-30T10:20:00+08:00');

        $created = $gateway->createNativePayment('PAY_1', '接口套餐', '10.010000', 'https://api.example.test/notify', $expiresAt);
        $paid = $gateway->queryPayment('PAY_1');
        $closed = $gateway->closePayment('PAY_1');
        $refund = $gateway->refund('PAY_1', 'REF_1', '10.010000', '管理员退款', 'https://api.example.test/refund-notify');
        $refundQuery = $gateway->queryRefund('REF_1', 'PAY_1');

        $this->assertSame('pending', $created->status);
        $this->assertSame('weixin://wxpay/bizpayurl?pr=PAY_1', $created->payUrl);
        $this->assertSame('paid', $paid->status);
        $this->assertSame('10.010000', $paid->amount);
        $this->assertSame('WX_1', $paid->providerTradeNo);
        $this->assertSame('closed', $closed->status);
        $this->assertSame('processing', $refund->status);
        $this->assertSame('succeeded', $refundQuery->status);
        $this->assertSame(['create', 'query', 'close', 'refund', 'query_refund'], array_column($calls, 0));
        $this->assertSame(1001, $calls[0][1]['amount']['total']);
        $this->assertSame('PAY_1', $calls[2][1]['out_trade_no']);
        $this->assertSame('REF_1', $calls[3][1]['out_refund_no']);
    }

    public function test_it_verifies_decrypts_and_maps_payment_and_refund_notifications(): void
    {
        $gateway = $this->gateway(static fn (): array => throw new RuntimeException('not used'));
        $paymentRequest = $this->signedNotification([
            'mchid' => '1900000001', 'appid' => 'wx-app-1', 'out_trade_no' => 'PAY_1',
            'transaction_id' => 'WX_1', 'trade_state' => 'SUCCESS', 'success_time' => '2026-08-30T10:11:12+08:00',
            'amount' => ['total' => 1001, 'payer_total' => 1001, 'currency' => 'CNY', 'payer_currency' => 'CNY'],
        ]);
        $refundRequest = $this->signedNotification([
            'mchid' => '1900000001', 'out_trade_no' => 'PAY_1', 'transaction_id' => 'WX_1',
            'out_refund_no' => 'REF_1', 'refund_id' => 'WX_REF_1', 'refund_status' => 'SUCCESS',
            'success_time' => '2026-08-30T10:12:13+08:00',
            'amount' => ['total' => 1001, 'refund' => 1001, 'payer_total' => 1001, 'payer_refund' => 1001],
        ], 'REFUND.SUCCESS');

        $payment = $gateway->parsePaymentNotification($paymentRequest);
        $refund = $gateway->parseRefundNotification($refundRequest);

        $this->assertSame('paid', $payment->status);
        $this->assertSame('PAY_1', $payment->outTradeNo);
        $this->assertSame('10.010000', $payment->amount);
        $this->assertSame('WX_NOTICE_1', $payment->notificationId);
        $this->assertSame('succeeded', $refund->status);
        $this->assertSame('REF_1', $refund->outRefundNo);
        $this->assertSame('10.010000', $refund->amount);
    }

    public function test_it_rejects_certificate_identity_amount_and_timestamp_mismatches(): void
    {
        $gateway = $this->gateway(static fn (): array => throw new RuntimeException('not used'));
        $base = [
            'mchid' => '1900000001', 'appid' => 'wx-app-1', 'out_trade_no' => 'PAY_1',
            'transaction_id' => 'WX_1', 'trade_state' => 'SUCCESS',
            'amount' => ['total' => 1001, 'payer_total' => 1001, 'currency' => 'CNY', 'payer_currency' => 'CNY'],
        ];

        $this->assertGatewayError('PAYMENT_NOTIFICATION_CERTIFICATE_MISMATCH', fn () => $gateway->parsePaymentNotification($this->signedNotification($base, serial: 'OTHER_SERIAL')));
        $this->assertGatewayError('PAYMENT_NOTIFICATION_IDENTITY_MISMATCH', fn () => $gateway->parsePaymentNotification($this->signedNotification([...$base, 'mchid' => 'other-merchant'])));
        $this->assertGatewayError('PAYMENT_NOTIFICATION_IDENTITY_MISMATCH', fn () => $gateway->parsePaymentNotification($this->signedNotification([...$base, 'appid' => 'other-app'])));
        $this->assertGatewayError('PAYMENT_NOTIFICATION_AMOUNT_MISMATCH', fn () => $gateway->parsePaymentNotification($this->signedNotification([...$base, 'amount' => ['total' => 1001, 'payer_total' => 999, 'currency' => 'USD', 'payer_currency' => 'CNY']])));
        $this->assertGatewayError('PAYMENT_NOTIFICATION_TIMESTAMP_INVALID', fn () => $gateway->parsePaymentNotification($this->signedNotification($base, timestamp: time() - 601)));
    }

    public function test_write_timeout_is_wrapped_as_retryable_unknown_result_without_sdk_details(): void
    {
        $gateway = $this->gateway(static fn (): array => throw new RuntimeException('socket timeout api-v3-secret'));

        try {
            $gateway->refund('PAY_1', 'REF_1', '10.010000', '管理员退款', 'https://api.example.test/refund-notify');
            $this->fail('预期抛出支付网关异常');
        } catch (PaymentGatewayException $exception) {
            $this->assertSame('PAYMENT_GATEWAY_UNAVAILABLE', $exception->errorCode);
            $this->assertTrue($exception->retryable);
            $this->assertTrue($exception->unknownResult);
            $this->assertSame('微信支付服务暂时不可用，请稍后查询支付结果', $exception->getMessage());
            $this->assertStringNotContainsString('api-v3-secret', $exception->getMessage());
        }
    }

    private function gateway(Closure $executor): WechatPayGateway
    {
        return new WechatPayGateway(
            executor: $executor,
            settings: [
                'app_id' => 'wx-app-1', 'merchant_id' => '1900000001', 'serial_no' => 'MERCHANT_SERIAL_1',
                'api_v3_key' => $this->apiV3Key, 'private_key' => 'test-private-key',
                'platform_serial_no' => 'PLATFORM_SERIAL_1', 'platform_certificate' => $this->platformPublicKey,
                'gateway_url' => 'https://api.mch.weixin.qq.com', 'notify_url' => 'https://api.example.test/notify',
                'refund_notify_url' => 'https://api.example.test/refund-notify',
            ],
        );
    }

    private function signedNotification(array $resource, string $eventType = 'TRANSACTION.SUCCESS', ?string $serial = null, ?int $timestamp = null): Request
    {
        $resourceNonce = 'resource1234';
        $associatedData = 'transaction';
        $ciphertext = AesGcm::encrypt(
            json_encode($resource, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            $this->apiV3Key,
            $resourceNonce,
            $associatedData,
        );
        $body = json_encode([
            'id' => 'WX_NOTICE_1', 'create_time' => '2026-08-30T10:11:13+08:00',
            'event_type' => $eventType, 'resource_type' => 'encrypt-resource',
            'resource' => [
                'algorithm' => 'AEAD_AES_256_GCM', 'ciphertext' => $ciphertext,
                'nonce' => $resourceNonce, 'associated_data' => $associatedData,
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $timestamp ??= time();
        $headerNonce = 'header-nonce-1';
        $signature = Rsa::sign(Formatter::joinedByLineFeed((string) $timestamp, $headerNonce, $body), $this->platformPrivateKey);

        return Request::create('/notify', 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_WECHATPAY_SIGNATURE' => $signature,
            'HTTP_WECHATPAY_TIMESTAMP' => (string) $timestamp,
            'HTTP_WECHATPAY_NONCE' => $headerNonce,
            'HTTP_WECHATPAY_SERIAL' => $serial ?? 'PLATFORM_SERIAL_1',
        ], $body);
    }

    private function assertGatewayError(string $expectedCode, callable $operation): void
    {
        try {
            $operation();
            $this->fail('预期抛出支付网关异常');
        } catch (PaymentGatewayException $exception) {
            $this->assertSame($expectedCode, $exception->errorCode);
        }
    }
}
