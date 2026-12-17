<?php

namespace App\Services\Payments;

use App\Models\PackageOrder;
use App\Models\PaymentAttempt;
use App\Models\RechargeOrder;
use App\Services\Billing\PackageOrderService;
use App\Services\Billing\WalletService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class PaymentSettlementService
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly PackageOrderService $packages,
    ) {
    }

    public function ensureAttemptForOrder(string $businessType, PackageOrder|RechargeOrder $order, string $channel, ?string $paymentProduct = null): PaymentAttempt
    {
        if (! in_array($businessType, ['package', 'recharge'], true) || $order->getTable() !== ($businessType === 'package' ? 'package_orders' : 'recharge_orders')) {
            throw new RuntimeException('PAYMENT_BUSINESS_TYPE_INVALID');
        }
        if (! in_array($channel, ['alipay', 'wechat'], true)) {
            throw new RuntimeException('PAYMENT_CHANNEL_UNSUPPORTED');
        }
        $paymentProduct ??= $channel.'.native';
        $product = app(PaymentManager::class)->product($paymentProduct);
        if ($product === null || ! $product['implemented']) {
            throw new RuntimeException('PAYMENT_PRODUCT_UNSUPPORTED');
        }
        if (! $product['enabled']) {
            throw new RuntimeException('PAYMENT_PRODUCT_DISABLED');
        }
        if ($product['channel'] !== $channel) {
            throw new RuntimeException('PAYMENT_PRODUCT_CHANNEL_MISMATCH');
        }

        return DB::transaction(function () use ($businessType, $order, $channel, $paymentProduct): PaymentAttempt {
            $lockedOrder = $order::query()->lockForUpdate()->findOrFail($order->id);
            $amount = $businessType === 'package' ? (string) $lockedOrder->total_amount : (string) $lockedOrder->amount;
            $existing = PaymentAttempt::query()
                ->where('business_type', $businessType)
                ->where('business_order_id', $lockedOrder->id)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if ($existing->channel !== $channel || ($existing->product_code ?: $channel.'.native') !== $paymentProduct || bccomp((string) $existing->amount, $amount, 6) !== 0) {
                    throw new RuntimeException('PAYMENT_REQUEST_CONFLICT');
                }

                return $existing;
            }

            return PaymentAttempt::query()->create([
                'payment_no' => 'PT'.now()->format('Ymd').strtoupper(Str::random(14)),
                'business_type' => $businessType,
                'business_order_id' => $lockedOrder->id,
                'business_order_no' => $lockedOrder->order_no,
                'user_id' => $lockedOrder->user_id,
                'channel' => $channel,
                'product_code' => $paymentProduct,
                'amount' => $amount,
                'currency' => 'CNY',
                'status' => 'creating',
                'next_query_at' => now(),
                'expires_at' => now()->addMinutes(max(1, (int) config('apizes.payments.expiry_minutes', 10))),
            ]);
        }, 3);
    }

    public function settle(PaymentAttempt $attempt, PaymentResult $result, ?string $paymentFee = null): PaymentAttempt
    {
        return DB::transaction(function () use ($attempt, $result, $paymentFee): PaymentAttempt {
            $locked = PaymentAttempt::query()->lockForUpdate()->findOrFail($attempt->id);
            if ($result->outTradeNo !== $locked->business_order_no) {
                throw new RuntimeException('PAYMENT_ORDER_MISMATCH');
            }
            if ($result->channel !== null && $result->channel !== $locked->channel) {
                throw new RuntimeException('PAYMENT_CHANNEL_MISMATCH');
            }

            if ($result->status !== 'paid') {
                return $this->recordNonPaid($locked, $result);
            }

            if ($locked->status === 'paid') {
                if (bccomp((string) $locked->amount, $result->amount, 6) !== 0) {
                    throw new RuntimeException('PAYMENT_AMOUNT_MISMATCH');
                }
                if ($locked->provider_trade_no !== $result->providerTradeNo) {
                    throw new RuntimeException('PAYMENT_CALLBACK_MISMATCH');
                }

                return $locked;
            }
            if (in_array($locked->status, ['closed', 'failed'], true)) {
                throw new RuntimeException('PAYMENT_ATTEMPT_STATE_INVALID');
            }
            if ($result->providerTradeNo === null || trim($result->providerTradeNo) === '') {
                throw new RuntimeException('PAYMENT_TRADE_NO_REQUIRED');
            }
            if (bccomp((string) $locked->amount, $result->amount, 6) !== 0) {
                throw new RuntimeException('PAYMENT_AMOUNT_MISMATCH');
            }
            if (PaymentAttempt::query()
                ->where('provider_trade_no', $result->providerTradeNo)
                ->where('id', '<>', $locked->id)
                ->exists()) {
                throw new RuntimeException('PAYMENT_TRADE_NO_DUPLICATED');
            }

            $fee = $paymentFee ?? ($result->summary['payment_fee'] ?? '0.000000');
            if (! is_string($fee) && ! is_numeric($fee)) {
                throw new RuntimeException('PAYMENT_FEE_INVALID');
            }
            $fee = number_format((float) $fee, 6, '.', '');

            try {
                if ($locked->business_type === 'recharge') {
                    $order = RechargeOrder::query()->lockForUpdate()->findOrFail($locked->business_order_id);
                    if ($order->payment_method !== $locked->channel) {
                        throw new RuntimeException('PAYMENT_CHANNEL_MISMATCH');
                    }
                    if ($order->status === 'paid') {
                        if ($order->external_trade_no !== $result->providerTradeNo) {
                            throw new RuntimeException('PAYMENT_CALLBACK_MISMATCH');
                        }
                    } elseif ($order->status === 'pending') {
                        $order->forceFill([
                            'status' => 'paid',
                            'payment_fee' => $fee,
                            'external_trade_no' => $result->providerTradeNo,
                            'paid_at' => $result->occurredAt ?? now(),
                        ])->save();
                        $this->wallets->change(
                            $order->user_id,
                            (string) $order->amount,
                            'recharge',
                            'recharge:'.$order->id,
                            'recharge_order',
                            $order->id,
                            '在线支付充值',
                        );
                    } else {
                        throw new RuntimeException('ORDER_STATE_INVALID');
                    }
                } else {
                    $order = PackageOrder::query()->lockForUpdate()->findOrFail($locked->business_order_id);
                    if ($order->payment_method !== $locked->channel) {
                        throw new RuntimeException('PAYMENT_CHANNEL_MISMATCH');
                    }
                    $this->packages->confirmExternalPayment(
                        $order,
                        $result->providerTradeNo,
                        $fee,
                        $result->amount,
                    );
                }
            } catch (RuntimeException $exception) {
                if (in_array($exception->getMessage(), ['PAYMENT_CHANNEL_MISMATCH', 'PAYMENT_CALLBACK_MISMATCH', 'ORDER_STATE_INVALID', 'PAYMENT_AMOUNT_MISMATCH', 'PAYMENT_TRADE_NO_DUPLICATED'], true)) {
                    throw $exception;
                }
                $locked->forceFill([
                    'status' => 'settlement_pending',
                    'last_error_code' => 'PAYMENT_LOCAL_SETTLEMENT_FAILED',
                    'last_error_message' => mb_substr($exception->getMessage(), 0, 500),
                    'last_queried_at' => now(),
                    'next_query_at' => now()->addMinutes(5),
                    'provider_trade_no' => $result->providerTradeNo,
                    'provider_summary' => $result->summary,
                ])->save();
                if ($locked->business_type === 'recharge') {
                    RechargeOrder::query()->whereKey($locked->business_order_id)->update([
                        'status' => 'pending',
                        'payment_fee' => '0.000000',
                        'external_trade_no' => null,
                        'paid_at' => null,
                    ]);
                }
                return $locked->fresh();
            }

            $locked->forceFill([
                'status' => 'paid',
                'provider_trade_no' => $result->providerTradeNo,
                'notification_id' => $result->notificationId,
                'notification_digest' => $result->notificationId ? hash('sha256', $result->notificationId) : null,
                'provider_summary' => $result->summary,
                'last_error_code' => null,
                'last_error_message' => null,
                'paid_at' => $result->occurredAt ?? now(),
                'last_queried_at' => now(),
                'next_query_at' => null,
            ])->save();

            return $locked->fresh();
        }, 3);
    }

    private function recordNonPaid(PaymentAttempt $attempt, PaymentResult $result): PaymentAttempt
    {
        $status = match ($result->status) {
            'closed' => 'closed',
            'failed' => 'failed',
            default => 'pending',
        };
        $attempt->forceFill([
            'status' => $status,
            'provider_trade_no' => $result->providerTradeNo ?? $attempt->provider_trade_no,
            'provider_summary' => $result->summary,
            'last_error_code' => null,
            'last_error_message' => null,
            'last_queried_at' => now(),
            'next_query_at' => $status === 'pending' ? now()->addSeconds(30) : null,
            'closed_at' => $status === 'closed' ? now() : $attempt->closed_at,
        ])->save();

        if (in_array($status, ['closed', 'failed'], true)) {
            $order = $attempt->business_type === 'package'
                ? PackageOrder::query()->lockForUpdate()->find($attempt->business_order_id)
                : RechargeOrder::query()->lockForUpdate()->find($attempt->business_order_id);
            if ($order && $order->status === 'pending') {
                $order->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
            }
        }

        return $attempt->fresh();
    }
}
