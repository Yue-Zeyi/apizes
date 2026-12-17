<?php

namespace Tests\Unit;

use App\Services\Payments\PaymentGateway;
use App\Services\Payments\PaymentGatewayException;
use App\Services\Payments\PaymentManager;
use App\Services\Payments\PaymentResult;
use App\Services\Payments\RefundResult;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Tests\TestCase;

class PaymentManagerTest extends TestCase
{
    public function test_it_rejects_disabled_and_unknown_channels_with_stable_errors(): void
    {
        $gateway = $this->fakeGateway('alipay');
        $manager = new PaymentManager(['alipay' => $gateway]);
        config(['apizes.payments.alipay.enabled' => false]);

        $this->assertGatewayError('PAYMENT_CHANNEL_DISABLED', fn () => $manager->gateway('alipay'));
        $this->assertGatewayError('PAYMENT_CHANNEL_UNSUPPORTED', fn () => $manager->gateway('unionpay'));
    }

    public function test_it_returns_the_configured_gateway_only_when_the_channel_is_enabled(): void
    {
        $gateway = $this->fakeGateway('wechat');
        $manager = new PaymentManager(['wechat' => $gateway]);
        config(['apizes.payments.wechat.enabled' => true]);

        $this->assertSame($gateway, $manager->gateway('wechat'));
    }

    public function test_product_permissions_are_independent_from_channel_permissions(): void
    {
        $manager = new PaymentManager(['alipay' => $this->fakeGateway('alipay')]);
        config([
            'apizes.payments.enabled' => true,
            'apizes.payments.alipay.enabled' => true,
            'apizes.payments.products.alipay.native.enabled' => false,
        ]);

        $this->assertFalse($manager->isProductEnabled('alipay.native'));
        $this->assertGatewayError('PAYMENT_PRODUCT_DISABLED', fn () => $manager->gatewayForProduct('alipay.native'));
    }

    public function test_unimplemented_product_returns_a_clear_error(): void
    {
        $manager = new PaymentManager(['wechat' => $this->fakeGateway('wechat')]);
        config([
            'apizes.payments.enabled' => true,
            'apizes.payments.wechat.enabled' => true,
        ]);

        $this->assertGatewayError('PAYMENT_PRODUCT_UNSUPPORTED', fn () => $manager->gatewayForProduct('wechat.h5'));
    }

    public function test_real_gateway_checkout_fails_closed_when_channel_credentials_are_incomplete(): void
    {
        config([
            'apizes.payments.enabled' => true,
            'apizes.payments.alipay.enabled' => true,
            'apizes.payments.products.alipay.native.enabled' => true,
        ]);

        $this->assertGatewayError('PAYMENT_CHANNEL_NOT_CONFIGURED', fn () =>
            (new PaymentManager())->gatewayForProduct('alipay.native')
        );
    }

    public function test_capabilities_expose_global_channel_and_product_state(): void
    {
        config([
            'apizes.payments.enabled' => true,
            'apizes.payments.default_channel' => 'wechat',
            'apizes.payments.alipay.enabled' => true,
            'apizes.payments.wechat.enabled' => false,
            'apizes.payments.products.alipay.native.enabled' => true,
            'apizes.payments.products.wechat.native.enabled' => true,
        ]);

        $capabilities = (new PaymentManager())->capabilities();

        $this->assertTrue($capabilities['enabled']);
        $this->assertSame('wechat', $capabilities['default_channel']);
        $this->assertTrue(collect($capabilities['channels'])
            ->firstWhere('code', 'alipay')['products'][0]['available']);
        $this->assertFalse(collect($capabilities['channels'])
            ->firstWhere('code', 'wechat')['products'][0]['available']);
    }

    public function test_capabilities_distinguish_authorization_from_complete_merchant_credentials(): void
    {
        config([
            'apizes.payments.enabled' => true,
            'apizes.payments.alipay.enabled' => true,
            'apizes.payments.products.alipay.native.enabled' => true,
            'apizes.payments.alipay.app_id' => '2021000000000000',
            'apizes.payments.alipay.seller_id' => '',
            'apizes.payments.alipay.private_key' => '',
            'apizes.payments.alipay.public_key' => '',
            'apizes.payments.alipay.gateway_url' => 'https://openapi.alipay.com/gateway.do',
            'apizes.payments.alipay.notify_url' => 'https://example.test/payment/notify/alipay',
        ]);

        $channel = collect((new PaymentManager())->capabilities()['channels'])
            ->firstWhere('code', 'alipay');

        $this->assertFalse($channel['credential_ready']);
        $this->assertStringContainsString('商户 PID', $channel['credential_status_text']);
        $this->assertContains('应用私钥', $channel['missing_credentials']);
        $this->assertTrue($channel['products'][0]['available']);
        $this->assertFalse($channel['products'][0]['orderable']);
        $this->assertSame('商户凭证待完善', $channel['products'][0]['status_text']);
    }

    public function test_product_capabilities_use_their_own_credential_requirements(): void
    {
        config([
            'apizes.payments.enabled' => true,
            'apizes.payments.alipay.enabled' => true,
            'apizes.payments.products.alipay.native.enabled' => true,
            'apizes.payments.products.alipay.native.credential_keys' => ['app_id', 'gateway_url'],
            'apizes.payments.alipay.app_id' => '2021000000000000',
            'apizes.payments.alipay.gateway_url' => 'https://openapi.alipay.com/gateway.do',
        ]);

        $product = collect((new PaymentManager())->capabilities()['channels'])
            ->firstWhere('code', 'alipay')['products'][0];

        $this->assertTrue($product['credential_ready']);
        $this->assertTrue($product['orderable']);
        $this->assertSame([], $product['missing_credentials']);
    }

    private function assertGatewayError(string $expectedCode, callable $operation): void
    {
        try {
            $operation();
            $this->fail('预期抛出支付网关异常');
        } catch (PaymentGatewayException $exception) {
            $this->assertSame($expectedCode, $exception->errorCode);
            $this->assertNotSame('', $exception->getMessage());
        }
    }

    private function fakeGateway(string $channel): PaymentGateway
    {
        return new class($channel) implements PaymentGateway
        {
            public function __construct(private readonly string $name)
            {
            }

            public function channel(): string
            {
                return $this->name;
            }

            public function createNativePayment(string $outTradeNo, string $subject, string $amount, string $notifyUrl, CarbonImmutable $expiresAt): PaymentResult
            {
                throw new \LogicException('not used');
            }

            public function queryPayment(string $outTradeNo): PaymentResult
            {
                throw new \LogicException('not used');
            }

            public function closePayment(string $outTradeNo): PaymentResult
            {
                throw new \LogicException('not used');
            }

            public function refund(string $outTradeNo, string $outRefundNo, string $amount, string $reason, string $notifyUrl): RefundResult
            {
                throw new \LogicException('not used');
            }

            public function queryRefund(string $outRefundNo, ?string $outTradeNo = null): RefundResult
            {
                throw new \LogicException('not used');
            }

            public function parsePaymentNotification(Request $request): PaymentResult
            {
                throw new \LogicException('not used');
            }

            public function parseRefundNotification(Request $request): RefundResult
            {
                throw new \LogicException('not used');
            }
        };
    }
}
