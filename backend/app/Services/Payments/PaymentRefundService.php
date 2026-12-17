<?php

namespace App\Services\Payments;

use App\Models\PackageOrder;
use App\Models\PaymentAttempt;
use App\Models\PaymentRefund;
use App\Models\RechargeOrder;
use App\Services\Billing\PackageOrderService;
use App\Services\Billing\WalletService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class PaymentRefundService
{
    public function __construct(
        private readonly PaymentManager $payments,
        private readonly WalletService $wallets,
        private readonly PackageOrderService $packages,
    ) {
    }

    public function request(PaymentAttempt $attempt, int $operatorUserId, string $reason): PaymentRefund
    {
        $refund = DB::transaction(function () use ($attempt, $operatorUserId, $reason): PaymentRefund {
            $locked = PaymentAttempt::query()->lockForUpdate()->findOrFail($attempt->id);
            if ($locked->status !== 'paid') {
                throw new RuntimeException('PAYMENT_REFUND_STATE_INVALID');
            }
            $order = $locked->business_type === 'package'
                ? PackageOrder::query()->lockForUpdate()->findOrFail($locked->business_order_id)
                : RechargeOrder::query()->lockForUpdate()->findOrFail($locked->business_order_id);
            if ($order->status !== 'paid') {
                throw new RuntimeException('PAYMENT_REFUND_STATE_INVALID');
            }
            if ($locked->business_type === 'package') {
                $entitlement = DB::table('user_packages')->where('order_id', $order->id)->lockForUpdate()->first();
                if (! $entitlement || (int) $entitlement->available_units !== (int) $entitlement->total_units) {
                    throw new RuntimeException('PACKAGE_ALREADY_USED');
                }
            }
            $existing = PaymentRefund::query()->where('payment_attempt_id', $locked->id)->lockForUpdate()->first();
            if ($existing) {
                return $existing;
            }

            $refund = PaymentRefund::query()->create([
                'refund_no' => 'RF'.now()->format('Ymd').strtoupper(Str::random(14)),
                'payment_attempt_id' => $locked->id,
                'business_type' => $locked->business_type,
                'business_order_id' => $locked->business_order_id,
                'business_order_no' => $locked->business_order_no,
                'user_id' => $locked->user_id,
                'operator_user_id' => $operatorUserId,
                'amount' => $locked->amount,
                'currency' => $locked->currency,
                'reason' => $reason,
                'status' => 'created',
                'next_query_at' => now(),
            ]);

            // A recharge refund must reserve the credited balance before any
            // provider request is sent. This prevents the customer from
            // spending the amount while an asynchronous refund is pending.
            if ($locked->business_type === 'recharge') {
                $this->wallets->reserve(
                    $locked->user_id,
                    (string) $refund->amount,
                    'payment_refund:'.$refund->id,
                    'recharge_order',
                    $locked->business_order_id,
                    '原路退款预占充值余额',
                );
                $refund->forceFill(['wallet_reserved' => true])->save();
            }

            return $refund;
        }, 3);

        // Claim the refund row before issuing the provider write request. The
        // conditional update makes duplicate admin clicks harmless even when
        // they race before the first provider response is persisted.
        $claimed = PaymentRefund::query()->whereKey($refund->id)->where('status', 'created')->update([
            'status' => 'processing',
            'requested_at' => now(),
            'next_query_at' => now()->addSeconds(30),
        ]);
        if ($claimed !== 1) {
            return $refund;
        }

        try {
            $attempt = $attempt->fresh();
            $result = $this->payments->gateway($attempt->channel)->refund(
                $attempt->business_order_no,
                $refund->refund_no,
                (string) $refund->amount,
                $refund->reason,
                (string) config("apizes.payments.{$attempt->channel}.refund_notify_url", config("apizes.payments.{$attempt->channel}.notify_url", '')),
            );
            if ($result->status === 'succeeded') {
                return $this->confirmSucceeded($refund, $result);
            }
            if ($result->status === 'failed' || $result->status === 'closed') {
                return $this->markFailed($refund, 'PAYMENT_REFUND_FAILED', '支付渠道拒绝退款', $result);
            }

            return $this->markProcessing($refund, $result);
        } catch (PaymentGatewayException $exception) {
            return $exception->retryable || $exception->unknownResult
                ? $this->markProcessing($refund, $exception->errorCode, $exception->getMessage())
                : $this->markFailed($refund, $exception->errorCode, $exception->getMessage());
        } catch (RuntimeException $exception) {
            if (in_array($exception->getMessage(), [
                'PAYMENT_REFUND_ORDER_MISMATCH',
                'PAYMENT_REFUND_AMOUNT_MISMATCH',
                'PAYMENT_CHANNEL_MISMATCH',
            ], true)) {
                return $this->markFailed($refund, $exception->getMessage(), '渠道退款通知与平台订单不一致');
            }
            return $this->markProcessing($refund, 'PAYMENT_REFUND_UNKNOWN', '退款结果未知，系统将继续查询');
        } catch (Throwable $exception) {
            report($exception);
            return $this->markProcessing($refund, 'PAYMENT_REFUND_UNKNOWN', '退款结果未知，系统将继续查询');
        }
    }

    public function confirmSucceeded(PaymentRefund $refund, RefundResult $result): PaymentRefund
    {
        if ($result->outRefundNo !== $refund->refund_no) {
            throw new RuntimeException('PAYMENT_REFUND_ORDER_MISMATCH');
        }
        if (bccomp((string) $refund->amount, $result->amount, 6) !== 0) {
            throw new RuntimeException('PAYMENT_REFUND_AMOUNT_MISMATCH');
        }
        $paymentChannel = PaymentAttempt::query()->whereKey($refund->payment_attempt_id)->value('channel');
        if ($result->channel !== null && $result->channel !== $paymentChannel) {
            throw new RuntimeException('PAYMENT_CHANNEL_MISMATCH');
        }

        try {
            return DB::transaction(function () use ($refund, $result): PaymentRefund {
                $locked = PaymentRefund::query()->lockForUpdate()->findOrFail($refund->id);
                if ($locked->status === 'succeeded') {
                    return $locked;
                }
                if (in_array($locked->status, ['failed', 'closed'], true)) {
                    throw new RuntimeException('PAYMENT_REFUND_STATE_INVALID');
                }
                $attempt = PaymentAttempt::query()->findOrFail($locked->payment_attempt_id);
                if ($result->channel !== null && $result->channel !== $attempt->channel) {
                    throw new RuntimeException('PAYMENT_CHANNEL_MISMATCH');
                }
                if ($locked->business_type === 'recharge') {
                    $order = RechargeOrder::query()->lockForUpdate()->findOrFail($locked->business_order_id);
                    if ((bool) $locked->wallet_reserved) {
                        $this->wallets->commitReserved(
                            $order->user_id,
                            (string) $locked->amount,
                            'payment_refund:'.$locked->id,
                            $order->id,
                            'recharge_order',
                            '原路退款扣回充值余额',
                        );
                    } else {
                        // Compatibility for refunds created before wallet
                        // reservation was introduced. The normal path above
                        // remains protected by the frozen balance check.
                        $this->wallets->change($order->user_id, bcsub('0.000000', (string) $locked->amount, 6), 'refund', 'payment_refund:'.$locked->id, 'recharge_order', $order->id, $locked->reason);
                    }
                    $order->forceFill(['status' => 'refunded', 'refunded_at' => now()])->save();
                } else {
                    $order = PackageOrder::query()->lockForUpdate()->findOrFail($locked->business_order_id);
                    $this->packages->refundUnused($order, (int) ($locked->operator_user_id ?? 0), $locked->reason);
                }
                $locked->forceFill([
                    'status' => 'succeeded',
                    'wallet_reserved' => false,
                    'provider_refund_no' => $result->providerRefundNo,
                    'notification_id' => $result->notificationId,
                    'notification_digest' => $result->notificationId ? hash('sha256', $result->notificationId) : null,
                    'provider_summary' => $result->summary,
                    'succeeded_at' => $result->occurredAt ?? now(),
                    'last_queried_at' => now(),
                    'next_query_at' => null,
                ])->save();

                return $locked->fresh();
            }, 3);
        } catch (Throwable $exception) {
            if ($exception instanceof RuntimeException && in_array($exception->getMessage(), [
                'PAYMENT_REFUND_STATE_INVALID',
                'PAYMENT_CHANNEL_MISMATCH',
                'PAYMENT_REFUND_ORDER_MISMATCH',
                'PAYMENT_REFUND_AMOUNT_MISMATCH',
            ], true)) {
                throw $exception;
            }
            report($exception);
            return $this->localSettlementFailed($refund, $exception->getMessage());
        }
    }

    public function markFailed(PaymentRefund $refund, string $code, string $message, ?RefundResult $result = null): PaymentRefund
    {
        return DB::transaction(function () use ($refund, $code, $message, $result): PaymentRefund {
            $locked = PaymentRefund::query()->lockForUpdate()->findOrFail($refund->id);
            if (in_array($locked->status, ['succeeded', 'failed', 'closed'], true)) return $locked;
            if ((bool) $locked->wallet_reserved && $locked->business_type === 'recharge') {
                $this->wallets->releaseReserved(
                    $locked->user_id,
                    (string) $locked->amount,
                    'payment_refund:'.$locked->id,
                    $locked->business_order_id,
                    'recharge_order',
                    '退款失败释放余额预占',
                );
            }
            $locked->forceFill([
                'status' => 'failed', 'last_error_code' => $code, 'last_error_message' => mb_substr($message, 0, 500),
                'wallet_reserved' => false,
                'provider_refund_no' => $result?->providerRefundNo, 'provider_summary' => $result?->summary,
                'failed_at' => now(), 'next_query_at' => null,
            ])->save();
            return $locked->fresh();
        }, 3);
    }

    public function markProcessing(PaymentRefund $refund, string|RefundResult $codeOrResult, ?string $message = null): PaymentRefund
    {
        $result = $codeOrResult instanceof RefundResult ? $codeOrResult : null;
        $code = $result ? 'PAYMENT_REFUND_PROCESSING' : $codeOrResult;
        $message ??= '退款处理中，系统将继续查询渠道结果';

        return DB::transaction(function () use ($refund, $code, $message, $result): PaymentRefund {
            $locked = PaymentRefund::query()->lockForUpdate()->findOrFail($refund->id);
            if (in_array($locked->status, ['succeeded', 'failed', 'closed'], true)) return $locked;
            $attempts = max(1, (int) $locked->query_attempts);
            $delay = min(600, 30 * (2 ** min(4, $attempts - 1)));
            $locked->forceFill([
                'status' => 'processing', 'last_error_code' => $code, 'last_error_message' => mb_substr($message, 0, 500),
                'provider_refund_no' => $result?->providerRefundNo, 'provider_summary' => $result?->summary,
                'requested_at' => $locked->requested_at ?? now(), 'next_query_at' => now()->addSeconds($delay),
            ])->save();
            return $locked->fresh();
        }, 3);
    }

    private function localSettlementFailed(PaymentRefund $refund, string $message): PaymentRefund
    {
        return DB::transaction(function () use ($refund, $message): PaymentRefund {
            $locked = PaymentRefund::query()->lockForUpdate()->findOrFail($refund->id);
            $locked->forceFill([
                'status' => 'local_settlement_failed',
                'last_error_code' => 'PAYMENT_LOCAL_SETTLEMENT_FAILED',
                'last_error_message' => mb_substr($message, 0, 500),
                'next_query_at' => now()->addMinutes(5),
            ])->save();
            return $locked->fresh();
        }, 3);
    }
}
