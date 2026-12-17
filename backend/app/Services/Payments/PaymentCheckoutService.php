<?php

namespace App\Services\Payments;

use App\Models\ApiPackage;
use App\Models\PackageOrder;
use App\Models\RechargeOrder;
use App\Models\User;
use App\Services\Billing\PackageOrderService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class PaymentCheckoutService
{
    public function __construct(
        private readonly PaymentManager $payments,
        private readonly PaymentSettlementService $settlements,
        private readonly PackageOrderService $packages,
    ) {
    }

    /** @return array{order: RechargeOrder, payment: \App\Models\PaymentAttempt, created: bool} */
    public function checkoutRecharge(User $user, string $amount, string $channel, string $idempotencyKey, ?string $paymentProduct = null): array
    {
        PaymentAmount::toFen($amount);
        $paymentProduct ??= $channel.'.native';
        $product = $this->payments->assertProductAvailable($paymentProduct);
        if ($product['channel'] !== $channel) {
            throw new PaymentGatewayException('PAYMENT_PRODUCT_CHANNEL_MISMATCH', '支付产品与支付渠道不匹配');
        }
        $gateway = $this->payments->gatewayForProduct($paymentProduct);
        $prepared = DB::transaction(function () use ($user, $amount, $channel, $paymentProduct, $idempotencyKey): array {
            $existing = RechargeOrder::query()->where('user_id', $user->id)->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
            if ($existing) {
                if (bccomp((string) $existing->amount, $amount, 6) !== 0 || $existing->payment_method !== $channel) {
                    throw new RuntimeException('PAYMENT_REQUEST_CONFLICT');
                }
                $attempt = $this->settlements->ensureAttemptForOrder('recharge', $existing, $channel, $paymentProduct);
                return ['order' => $existing, 'payment' => $attempt, 'created' => false];
            }
            $order = RechargeOrder::query()->create([
                'order_no' => 'RO'.now()->format('Ymd').strtoupper(Str::random(14)),
                'user_id' => $user->id,
                'idempotency_key' => $idempotencyKey,
                'amount' => $amount,
                'payment_fee' => '0.000000',
                'payment_method' => $channel,
                'status' => 'pending',
            ]);
            $attempt = $this->settlements->ensureAttemptForOrder('recharge', $order, $channel, $paymentProduct);
            return ['order' => $order, 'payment' => $attempt, 'created' => true];
        }, 3);

        return $this->ensurePaymentPayload($prepared, $gateway);
    }

    /** @return array{order: PackageOrder, payment: \App\Models\PaymentAttempt, created: bool} */
    public function checkoutPackage(User $user, ApiPackage $package, int $quantity, string $channel, string $idempotencyKey, ?string $paymentProduct = null): array
    {
        $amount = bcmul((string) $package->sale_price, (string) $quantity, 6);
        PaymentAmount::toFen($amount);
        $paymentProduct ??= $channel.'.native';
        $product = $this->payments->assertProductAvailable($paymentProduct);
        if ($product['channel'] !== $channel) {
            throw new PaymentGatewayException('PAYMENT_PRODUCT_CHANNEL_MISMATCH', '支付产品与支付渠道不匹配');
        }
        $gateway = $this->payments->gatewayForProduct($paymentProduct);
        $order = $this->packages->createExternal($user, $package, $quantity, $channel, $idempotencyKey);
        $attempt = $this->settlements->ensureAttemptForOrder('package', $order, $channel, $paymentProduct);

        return $this->ensurePaymentPayload(['order' => $order, 'payment' => $attempt, 'created' => $order->wasRecentlyCreated], $gateway);
    }

    /** @param array{order: RechargeOrder|PackageOrder, payment: \App\Models\PaymentAttempt, created: bool} $prepared */
    private function ensurePaymentPayload(array $prepared, PaymentGateway $gateway): array
    {
        $attempt = $prepared['payment'];
        if ($attempt->status === 'pending' && filled($attempt->pay_url) && (! $attempt->expires_at || $attempt->expires_at->isFuture())) {
            return $prepared;
        }
        if (in_array($attempt->status, ['paid', 'closed', 'failed'], true) && $attempt->status !== 'creating') {
            return $prepared;
        }

        $expiresAt = $attempt->expires_at?->toImmutable() ?? now()->addMinutes(max(1, (int) config('apizes.payments.expiry_minutes', 10)))->toImmutable();
        try {
            $notifyUrl = $attempt->channel === 'alipay'
                ? (string) config('apizes.payments.alipay.notify_url', '')
                : (string) config('apizes.payments.wechat.notify_url', '');
            $subject = $attempt->business_type === 'package'
                ? (string) $prepared['order']->package_name_snapshot
                : '账户充值';
            // The product, rather than the channel, decides how the buyer is
            // presented with payment. Keep native QR payment backwards
            // compatible while allowing支付宝电脑网站支付 to return a form.
            $result = $attempt->product_code === 'alipay.page'
                && method_exists($gateway, 'createPagePayment')
                ? $gateway->createPagePayment(
                    $attempt->business_order_no,
                    $subject,
                    (string) $attempt->amount,
                    $notifyUrl,
                    $expiresAt,
                )
                : $gateway->createNativePayment(
                    $attempt->business_order_no,
                    $subject,
                    (string) $attempt->amount,
                    $notifyUrl,
                    $expiresAt,
                );
            $attempt = DB::transaction(function () use ($attempt, $result, $expiresAt) {
                $locked = \App\Models\PaymentAttempt::query()->lockForUpdate()->findOrFail($attempt->id);
                $locked->forceFill([
                    'status' => 'pending',
                    'provider_prepay_id' => $result->providerPrepayId,
                    'pay_url' => $result->payUrl,
                    'provider_summary' => $result->summary,
                    'expires_at' => $result->expiresAt ?? $expiresAt,
                    'last_error_code' => null,
                    'last_error_message' => null,
                    'next_query_at' => now()->addSeconds(30),
                ])->save();
                return $locked->fresh();
            }, 3);
        } catch (PaymentGatewayException $exception) {
            DB::transaction(function () use ($attempt, $exception): void {
                $locked = \App\Models\PaymentAttempt::query()->lockForUpdate()->findOrFail($attempt->id);
                $locked->forceFill([
                    'status' => $exception->unknownResult ? 'creating' : 'failed',
                    'last_error_code' => $exception->errorCode,
                    'last_error_message' => $exception->getMessage(),
                    'next_query_at' => $exception->unknownResult ? now()->addSeconds(30) : null,
                ])->save();
                if (! $exception->unknownResult) {
                    $order = $locked->business_type === 'package'
                        ? PackageOrder::query()->find($locked->business_order_id)
                        : RechargeOrder::query()->find($locked->business_order_id);
                    if ($order && $order->status === 'pending') {
                        $order->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
                    }
                }
            }, 3);
            throw $exception;
        }

        return ['order' => $prepared['order']->fresh(), 'payment' => $attempt, 'created' => $prepared['created']];
    }
}
