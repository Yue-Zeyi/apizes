<?php

namespace App\Services\Commission;

use App\Models\CommissionLedger;
use App\Models\PayoutRequest;
use App\Models\PayoutRequestItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class PayoutService
{
    public function request(User $user, string $amount, string $method, string $account): PayoutRequest
    {
        return DB::transaction(function () use ($user, $amount, $method, $account) {
            $commissions = CommissionLedger::query()->where('beneficiary_user_id', $user->id)
                ->where('status', 'available')
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('payout_request_items')
                    ->whereColumn('payout_request_items.commission_ledger_id', 'commission_ledger.id'))
                ->orderBy('id')->lockForUpdate()->get();
            $available = $commissions->reduce(fn (string $sum, CommissionLedger $item) => bcadd($sum, (string) $item->amount, 6), '0.000000');
            if (bccomp($available, $amount, 6) !== 0 || bccomp($amount, '0.000000', 6) <= 0) {
                throw new RuntimeException('PAYOUT_AMOUNT_MUST_EQUAL_AVAILABLE');
            }
            $payout = PayoutRequest::query()->create([
                'request_no' => 'WD'.now()->format('Ymd').strtoupper(Str::random(14)),
                'user_id' => $user->id, 'amount' => $amount, 'fee' => 0,
                'payout_method' => $method, 'payout_account_masked' => $this->mask($account), 'status' => 'pending',
            ]);
            foreach ($commissions as $commission) {
                PayoutRequestItem::query()->create([
                    'payout_request_id' => $payout->id, 'commission_ledger_id' => $commission->id,
                    'amount' => $commission->amount, 'created_at' => now(),
                ]);
            }
            CommissionLedger::query()->whereIn('id', $commissions->pluck('id'))->update(['status' => 'applied']);
            return $payout;
        }, 3);
    }

    public function review(PayoutRequest $payout, User $reviewer, string $action, ?string $externalTradeNo, ?string $remark): PayoutRequest
    {
        return DB::transaction(function () use ($payout, $reviewer, $action, $externalTradeNo, $remark) {
            $payout = PayoutRequest::query()->lockForUpdate()->findOrFail($payout->id);
            if (! in_array($payout->status, ['pending', 'approved'], true)) {
                throw new RuntimeException('PAYOUT_STATUS_INVALID');
            }
            $attributes = [
                'status' => $action, 'reviewer_user_id' => $reviewer->id,
                'reviewed_at' => now(), 'remark' => $remark,
            ];
            if ($action === 'paid') {
                if ($externalTradeNo === null || trim($externalTradeNo) === '') {
                    throw new RuntimeException('PAYOUT_TRADE_NO_REQUIRED');
                }
                $duplicateTrade = PayoutRequest::query()
                    ->where('external_trade_no', trim($externalTradeNo))
                    ->where('id', '<>', $payout->id)
                    ->exists();
                if ($duplicateTrade) {
                    throw new RuntimeException('PAYOUT_TRADE_NO_DUPLICATED');
                }
                $attributes['paid_at'] = now();
                $attributes['external_trade_no'] = trim($externalTradeNo);
                $commissionIds = PayoutRequestItem::query()->where('payout_request_id', $payout->id)->pluck('commission_ledger_id');
                CommissionLedger::query()->whereIn('id', $commissionIds)->update(['status' => 'settled', 'settled_at' => now()]);
            } elseif ($action === 'rejected') {
                $commissionIds = PayoutRequestItem::query()->where('payout_request_id', $payout->id)->pluck('commission_ledger_id');
                CommissionLedger::query()->whereIn('id', $commissionIds)->where('status', 'applied')->update(['status' => 'available']);
                PayoutRequestItem::query()->where('payout_request_id', $payout->id)->delete();
            }
            $payout->update($attributes);
            return $payout;
        }, 3);
    }

    private function mask(string $account): string
    {
        if (mb_strlen($account) <= 4) {
            return '****';
        }
        return mb_substr($account, 0, 2).'****'.mb_substr($account, -2);
    }
}
