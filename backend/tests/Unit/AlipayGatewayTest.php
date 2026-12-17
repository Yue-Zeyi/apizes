<?php

namespace Tests\Unit;

use App\Services\Payments\AlipayGateway;
use App\Services\Payments\PaymentGatewayException;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use RuntimeException;
use Tests\TestCase;

class AlipayGatewayTest extends TestCase
{
    public function test_it_maps_precreate_query_close_refund_and_refund_query_results(): void
    {
        $calls = [];
        $executor = function (string $operation, array $payload) use (&$calls): array {
            $calls[] = [$operation, $payload];

            return match ($operation) {
                'create' => ['code' => '10000', 'out_trade_no' => 'PAY_1', 'qr_code' => 'https://qr.alipay.test/PAY_1'],
                'query' => [
                    'code' => '10000', 'out_trade_no' => 'PAY_1', 'trade_no' => 'ALI_1',
                    'trade_status' => 'TRADE_SUCCESS', 'total_amount' => '10.01',
                    'send_pay_date' => '2026-08-30 10:11:12',
                ],
                'close' => ['code' => '10000', 'out_trade_no' => 'PAY_1', 'trade_no' => 'ALI_1'],
                'refund' => [
                    'code' => '10000', 'out_trade_no' => 'PAY_1', 'trade_no' => 'ALI_1',
                    'refund_fee' => '10.01', 'fund_change' => 'Y', 'gmt_refund_pay' => '2026-08-30 10:12:13',
                ],
                'query_refund' => [
                    'code' => '10000', 'out_trade_no' => 'PAY_1', 'out_request_no' => 'REF_1',
                    'trade_no' => 'ALI_1', 'refund_amount' => '10.01', 'refund_status' => 'REFUND_SUCCESS',
                    'gmt_refund_pay' => '2026-08-30 10:12:13',
                ],
                default => throw new RuntimeException('unexpected operation'),
            };
        };
        $gateway = $this->gateway($executor);
        $expiresAt = CarbonImmutable::now()->addMinutes(10);

        $created = $gateway->createNativePayment('PAY_1', '接口套餐', '10.010000', 'https://api.example.test/notify', $expiresAt);
        $paid = $gateway->queryPayment('PAY_1');
        $closed = $gateway->closePayment('PAY_1');
        $refunded = $gateway->refund('PAY_1', 'REF_1', '10.010000', '管理员退款', 'https://api.example.test/refund-notify');
        $refundQuery = $gateway->queryRefund('REF_1', 'PAY_1');

        $this->assertSame('pending', $created->status);
        $this->assertSame('https://qr.alipay.test/PAY_1', $created->payUrl);
        $this->assertSame($expiresAt->timestamp, $created->expiresAt?->timestamp);
        $this->assertSame('paid', $paid->status);
        $this->assertSame('10.010000', $paid->amount);
        $this->assertSame('ALI_1', $paid->providerTradeNo);
        $this->assertSame('closed', $closed->status);
        $this->assertSame('succeeded', $refunded->status);
        $this->assertSame('REF_1', $refunded->outRefundNo);
        $this->assertSame('succeeded', $refundQuery->status);
        $this->assertSame(['create', 'query', 'close', 'refund', 'query_refund'], array_column($calls, 0));
        $this->assertSame('10.01', $calls[0][1]['amount']);
        $this->assertSame('10m', $calls[0][1]['timeout_express']);
        $this->assertSame('REF_1', $calls[3][1]['out_refund_no']);
        $this->assertSame('PAY_1', $calls[4][1]['out_trade_no']);
    }

    public function test_it_builds_the_alipay_computer_website_payment_form(): void
    {
        $calls = [];
        $gateway = new AlipayGateway(
            executor: function (string $operation, array $payload) use (&$calls): array {
                $calls[] = [$operation, $payload];

                return ['body' => '<form action="https://openapi.alipay.com/gateway.do"><input name="sign" value="signed" /></form>'];
            },
            settings: [
                'app_id' => '2026000000000001',
                'seller_id' => '2088000000000001',
                'private_key' => 'test-private-key',
                'public_key' => 'test-public-key',
                'gateway_url' => 'https://openapi.alipay.com/gateway.do',
                'notify_url' => 'https://api.example.test/notify',
                'return_url' => 'https://console.example.test/payment/return',
            ],
        );

        $result = $gateway->createPagePayment(
            'PAY_PAGE_1',
            '账户充值',
            '10.010000',
            'https://api.example.test/notify',
            CarbonImmutable::now()->addMinutes(10),
        );

        $this->assertSame('pending', $result->status);
        $this->assertSame('alipay', $result->channel);
        $this->assertStringContainsString('<form', (string) $result->payUrl);
        $this->assertSame('page', $calls[0][0]);
        $this->assertSame('10.01', $calls[0][1]['amount']);
        $this->assertSame('https://console.example.test/payment/return', $calls[0][1]['return_url']);
    }

    public function test_it_verifies_and_maps_payment_and_refund_notifications(): void
    {
        $gateway = $this->gateway(
            static fn (): array => throw new RuntimeException('not used'),
            static fn (array $parameters): bool => ($parameters['sign'] ?? '') === 'valid-signature',
        );
        $payment = Request::create('/notify', 'POST', [
            'sign' => 'valid-signature', 'app_id' => '2026000000000001', 'seller_id' => '2088000000000001',
            'notify_id' => 'ALI_NOTICE_1', 'out_trade_no' => 'PAY_1', 'trade_no' => 'ALI_1',
            'trade_status' => 'TRADE_SUCCESS', 'total_amount' => '10.01', 'gmt_payment' => '2026-08-30 10:11:12',
        ]);
        $refund = Request::create('/refund-notify', 'POST', [
            'sign' => 'valid-signature', 'app_id' => '2026000000000001', 'seller_id' => '2088000000000001',
            'notify_id' => 'ALI_REFUND_NOTICE_1', 'out_biz_no' => 'REF_1', 'out_trade_no' => 'PAY_1',
            'trade_no' => 'ALI_1', 'refund_status' => 'REFUND_SUCCESS', 'refund_fee' => '10.01',
            'gmt_refund' => '2026-08-30 10:12:13',
        ]);

        $paymentResult = $gateway->parsePaymentNotification($payment);
        $refundResult = $gateway->parseRefundNotification($refund);

        $this->assertSame('paid', $paymentResult->status);
        $this->assertSame('ALI_NOTICE_1', $paymentResult->notificationId);
        $this->assertSame('10.010000', $paymentResult->amount);
        $this->assertSame('succeeded', $refundResult->status);
        $this->assertSame('REF_1', $refundResult->outRefundNo);
        $this->assertSame('10.010000', $refundResult->amount);
    }

    public function test_it_rejects_bad_signatures_app_ids_seller_ids_and_fractional_fen(): void
    {
        $gateway = $this->gateway(
            static fn (): array => throw new RuntimeException('not used'),
            static fn (array $parameters): bool => ($parameters['sign'] ?? '') === 'valid-signature',
        );
        $base = [
            'sign' => 'valid-signature', 'app_id' => '2026000000000001', 'seller_id' => '2088000000000001',
            'out_trade_no' => 'PAY_1', 'trade_no' => 'ALI_1', 'trade_status' => 'TRADE_SUCCESS',
            'total_amount' => '10.01',
        ];

        $this->assertGatewayError('PAYMENT_NOTIFICATION_SIGNATURE_INVALID', fn () => $gateway->parsePaymentNotification(Request::create('/notify', 'POST', [...$base, 'sign' => 'bad'])));
        $this->assertGatewayError('PAYMENT_NOTIFICATION_IDENTITY_MISMATCH', fn () => $gateway->parsePaymentNotification(Request::create('/notify', 'POST', [...$base, 'app_id' => 'other-app'])));
        $this->assertGatewayError('PAYMENT_NOTIFICATION_IDENTITY_MISMATCH', fn () => $gateway->parsePaymentNotification(Request::create('/notify', 'POST', [...$base, 'seller_id' => 'other-seller'])));
        $this->assertGatewayError('PAYMENT_NOTIFICATION_AMOUNT_INVALID', fn () => $gateway->parsePaymentNotification(Request::create('/notify', 'POST', [...$base, 'total_amount' => '10.011'])));
    }

    public function test_write_timeout_is_wrapped_as_retryable_unknown_result_without_sdk_details(): void
    {
        $gateway = $this->gateway(static fn (): array => throw new RuntimeException('socket timeout secret-private-key'));

        try {
            $gateway->createNativePayment('PAY_1', '接口套餐', '10.010000', 'https://api.example.test/notify', CarbonImmutable::now()->addMinutes(10));
            $this->fail('预期抛出支付网关异常');
        } catch (PaymentGatewayException $exception) {
            $this->assertSame('PAYMENT_GATEWAY_UNAVAILABLE', $exception->errorCode);
            $this->assertTrue($exception->retryable);
            $this->assertTrue($exception->unknownResult);
            $this->assertSame('支付宝服务暂时不可用，请稍后查询支付结果', $exception->getMessage());
            $this->assertStringNotContainsString('secret-private-key', $exception->getMessage());
        }
    }

    private function gateway(Closure $executor, ?Closure $notificationVerifier = null): AlipayGateway
    {
        return new AlipayGateway(
            executor: $executor,
            notificationVerifier: $notificationVerifier,
            settings: [
                'app_id' => '2026000000000001',
                'seller_id' => '2088000000000001',
                'private_key' => 'test-private-key',
                'public_key' => 'test-public-key',
                'gateway_url' => 'https://openapi.alipay.com/gateway.do',
                'sign_type' => 'RSA2',
                'notify_url' => 'https://api.example.test/notify',
            ],
        );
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
