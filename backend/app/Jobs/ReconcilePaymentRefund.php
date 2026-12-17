<?php

namespace App\Jobs;

use App\Models\PaymentRefund;
use App\Models\PaymentAttempt;
use App\Services\Payments\PaymentManager;
use App\Services\Payments\PaymentGatewayException;
use App\Services\Payments\PaymentRefundService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ReconcilePaymentRefund implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public int $timeout = 60;
    public int $uniqueFor = 120;

    public function __construct(public readonly int $paymentRefundId) {}

    public function uniqueId(): string { return (string) $this->paymentRefundId; }

    public function handle(PaymentManager $payments, PaymentRefundService $refunds): void
    {
        $refund = PaymentRefund::query()->find($this->paymentRefundId);
        if (! $refund || ! in_array($refund->status, ['created', 'processing', 'local_settlement_failed'], true)) return;
        $attempt = PaymentAttempt::query()->find($refund->payment_attempt_id);
        if (! $attempt) return;
        $refund->increment('query_attempts');
        try {
            $result = $payments->gateway($attempt->channel)->queryRefund($refund->refund_no, $attempt->business_order_no);
            if ($result->status === 'succeeded') $refunds->confirmSucceeded($refund, $result);
            elseif (in_array($result->status, ['failed', 'closed'], true)) $refunds->markFailed($refund, 'PAYMENT_REFUND_FAILED', '支付渠道退款失败', $result);
            else $refunds->markProcessing($refund, $result);
        } catch (PaymentGatewayException $exception) {
            if ($exception->retryable || $exception->unknownResult) {
                $refunds->markProcessing($refund, $exception->errorCode, $exception->getMessage());
            } else {
                $refunds->markFailed($refund, $exception->errorCode, $exception->getMessage());
            }
        } catch (\RuntimeException $exception) {
            if (in_array($exception->getMessage(), [
                'PAYMENT_REFUND_STATE_INVALID',
                'PAYMENT_CHANNEL_MISMATCH',
                'PAYMENT_REFUND_ORDER_MISMATCH',
                'PAYMENT_REFUND_AMOUNT_MISMATCH',
            ], true)) {
                $refunds->markFailed($refund, $exception->getMessage(), '退款查询结果与平台订单不一致');
            } else {
                $refunds->markProcessing($refund, 'PAYMENT_REFUND_QUERY_FAILED', '退款查询失败，系统将继续重试');
            }
        } catch (\Throwable $exception) {
            report($exception);
            $refunds->markProcessing($refund, 'PAYMENT_REFUND_QUERY_FAILED', '退款查询失败，系统将继续重试');
        }
    }
}
