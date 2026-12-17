<?php

namespace App\Services\Billing;

use App\Jobs\RebuildDailyStats;
use App\Models\ApiCallLog;
use App\Services\Commission\CommissionService;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CallRefundService
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly PackageQuotaService $quotas,
        private readonly CommissionService $commissions,
    ) {
    }

    public function refund(ApiCallLog $call, string $reason): ApiCallLog
    {
        $refunded = DB::transaction(function () use ($call, $reason) {
            $locked = ApiCallLog::query()->lockForUpdate()->findOrFail($call->id);
            if ($locked->status === 'refunded') {
                return $locked;
            }
            if ($locked->status !== 'success') {
                throw new RuntimeException('CALL_STATE_INVALID');
            }

            if ($locked->billing_source === 'package' && $locked->user_package_id) {
                $this->quotas->refundConsumed($locked->user_package_id, 'call_refund:'.$locked->id, $locked->id, $reason);
            } else {
                $this->wallets->change(
                    $locked->user_id,
                    (string) $locked->selling_amount,
                    'refund',
                    'call_refund:'.$locked->id,
                    'api_call',
                    $locked->id,
                    $reason,
                );
            }
            $this->commissions->reverse($locked);
            $locked->forceFill([
                'status' => 'refunded',
                'refund_amount' => $locked->selling_amount,
                'platform_profit' => bcsub(bcsub('0.000000', (string) $locked->provider_cost, 6), (string) $locked->payment_fee, 6),
                'error_message' => $reason,
            ])->save();

            return $locked;
        }, 3);

        RebuildDailyStats::dispatch($refunded->created_at->toDateString());

        return $refunded;
    }
}
