<?php

namespace App\Services\Payments;

use App\Models\PaymentAttempt;
use Illuminate\Support\Facades\DB;
use Throwable;

final class PaymentReconciliationService
{
    public function __construct(
        private readonly PaymentManager $payments,
        private readonly PaymentSettlementService $settlements,
    ) {
    }

    public function reconcile(PaymentAttempt $attempt): PaymentAttempt
    {
        $claimed = DB::transaction(function () use ($attempt): ?PaymentAttempt {
            $locked = PaymentAttempt::query()->lockForUpdate()->find($attempt->id);
            if (! $locked || ! in_array($locked->status, ['creating', 'pending', 'settlement_pending'], true)) {
                return null;
            }
            if ($locked->next_query_at && $locked->next_query_at->isFuture()) {
                return null;
            }
            $locked->forceFill([
                'query_attempts' => (int) $locked->query_attempts + 1,
                'last_queried_at' => now(),
                'next_query_at' => now()->addMinutes(5),
            ])->save();

            return $locked->fresh();
        }, 3);

        if (! $claimed) {
            return $attempt->fresh();
        }

        try {
            $gateway = $this->payments->gateway($claimed->channel);
            $result = $gateway->queryPayment($claimed->business_order_no);
            if ($result->status !== 'paid' && $claimed->expires_at?->isPast()) {
                $result = $gateway->closePayment($claimed->business_order_no);
            }

            return $this->settlements->settle($claimed, $result);
        } catch (PaymentGatewayException $exception) {
            return $this->recordFailure($claimed, $exception->errorCode, $exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);

            return $this->recordFailure($claimed, 'PAYMENT_SETTLEMENT_PENDING', '支付结果已获取，正在等待系统完成入账', true);
        }
    }

    private function recordFailure(PaymentAttempt $attempt, string $code, string $message, bool $settlementPending = false): PaymentAttempt
    {
        return DB::transaction(function () use ($attempt, $code, $message, $settlementPending): PaymentAttempt {
            $locked = PaymentAttempt::query()->lockForUpdate()->findOrFail($attempt->id);
            if (in_array($locked->status, ['paid', 'closed', 'failed'], true)) {
                return $locked;
            }
            $attempts = max(1, (int) $locked->query_attempts);
            $delay = min(300, 15 * (2 ** min(4, $attempts - 1)));
            $locked->forceFill([
                'status' => $settlementPending ? 'settlement_pending' : $locked->status,
                'last_error_code' => $code,
                'last_error_message' => mb_substr($message, 0, 500),
                'next_query_at' => now()->addSeconds($delay),
            ])->save();

            return $locked->fresh();
        }, 3);
    }
}
