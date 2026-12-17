<?php

namespace App\Services\Commission;

use App\Models\ApiCallLog;
use App\Models\CommissionLedger;
use App\Models\CommissionRule;
use Illuminate\Support\Facades\DB;

class CommissionService
{
    public function recognize(ApiCallLog $call): ?CommissionLedger
    {
        if ($call->customer_type !== 'retail' || $call->status !== 'success') {
            return null;
        }
        $referrerId = DB::table('user_referrals')->where('referred_user_id', $call->user_id)
            ->where('level', 1)->where('status', 'active')->value('referrer_user_id');
        if (! $referrerId) {
            return null;
        }
        $existing = CommissionLedger::query()->where('source_call_id', $call->id)
            ->where('level', 1)->where('beneficiary_user_id', $referrerId)->whereNull('reversal_of_id')->first();
        if ($existing) {
            return $existing;
        }
        $rule = CommissionRule::query()->where('level', 1)->where('customer_type', 'retail')
            ->where('status', 'active')->where('effective_from', '<=', now())
            ->where(fn ($query) => $query->whereNull('effective_to')->orWhere('effective_to', '>', now()))
            ->orderByDesc('effective_from')->first();
        if (! $rule) {
            return null;
        }
        $base = bcsub(bcsub((string) $call->selling_amount, (string) $call->provider_cost, 6), (string) $call->payment_fee, 6);
        if (bccomp($base, '0.000000', 6) <= 0 || bccomp($base, (string) $rule->min_amount, 6) < 0) {
            return null;
        }
        return CommissionLedger::query()->create([
            'beneficiary_user_id' => $referrerId, 'source_user_id' => $call->user_id,
            'source_call_id' => $call->id, 'rule_id' => $rule->id, 'level' => 1,
            'base_amount' => $base, 'rate' => $rule->rate, 'amount' => bcmul($base, (string) $rule->rate, 6),
            'status' => 'frozen', 'available_at' => now()->addDays(7),
        ]);
    }

    public function reverse(ApiCallLog $call): ?CommissionLedger
    {
        return DB::transaction(function () use ($call) {
            $original = CommissionLedger::query()->where('source_call_id', $call->id)
                ->whereNull('reversal_of_id')->lockForUpdate()->first();
            if (! $original) {
                return null;
            }
            $existing = CommissionLedger::query()->where('reversal_of_id', $original->id)->first();
            if ($existing) {
                return $existing;
            }

            if ($original->status !== 'settled') {
                $original->forceFill(['status' => 'cancelled'])->save();
            }

            return CommissionLedger::query()->create([
                'beneficiary_user_id' => $original->beneficiary_user_id,
                'source_user_id' => $original->source_user_id,
                'source_call_id' => $original->source_call_id,
                'rule_id' => $original->rule_id,
                'level' => $original->level,
                'base_amount' => bcsub('0.000000', (string) $original->base_amount, 6),
                'rate' => $original->rate,
                'amount' => bcsub('0.000000', (string) $original->amount, 6),
                'status' => $original->status === 'settled' ? 'available' : 'cancelled',
                'available_at' => now(),
                'reversal_of_id' => $original->id,
            ]);
        }, 3);
    }
}
