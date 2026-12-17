<?php

namespace App\Services\Billing;

use App\Models\Wallet;
use App\Models\WalletLedger;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class WalletService
{
    /**
     * Apply an operator adjustment through the same immutable ledger used by
     * recharge and API consumption. Negative adjustments may never consume a
     * customer's frozen reservation.
     *
     * @return array{wallet: Wallet, replay: bool, balance_before: string, balance_after: string}
     */
    public function adjust(int $userId, string $amount, string $idempotencyKey, string $remark): array
    {
        return DB::transaction(function () use ($userId, $amount, $idempotencyKey, $remark) {
            $existing = WalletLedger::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                if ((int) $existing->user_id !== $userId) {
                    throw new RuntimeException('IDEMPOTENCY_KEY_REUSED');
                }
                return [
                    'wallet' => Wallet::query()->findOrFail($existing->wallet_id),
                    'replay' => true,
                    'balance_before' => (string) $existing->balance_before,
                    'balance_after' => (string) $existing->balance_after,
                ];
            }

            $wallet = Wallet::query()->where('user_id', $userId)->lockForUpdate()->first();
            if (! $wallet) {
                throw new RuntimeException('WALLET_NOT_FOUND');
            }
            if ($wallet->status !== 'active') {
                throw new RuntimeException('WALLET_INACTIVE');
            }

            $before = (string) $wallet->balance;
            $after = bcadd($before, $amount, 6);
            if (bccomp($after, (string) $wallet->frozen_balance, 6) < 0) {
                throw new RuntimeException('WALLET_ADJUSTMENT_BELOW_FROZEN');
            }

            $wallet->forceFill(['balance' => $after])->save();
            // Adjustments are financial records: preserve the exact state
            // transition instead of using the zero-delta helper used by
            // reservation/release entries.
            WalletLedger::query()->create([
                'wallet_id' => $wallet->id,
                'user_id' => $userId,
                'entry_type' => 'adjust',
                'amount' => $amount,
                'balance_before' => $before,
                'balance_after' => $after,
                'reference_type' => 'admin_wallet_adjustment',
                'reference_id' => null,
                'idempotency_key' => $idempotencyKey,
                'remark' => $remark,
                'created_at' => now(),
            ]);

            return ['wallet' => $wallet->fresh(), 'replay' => false, 'balance_before' => $before, 'balance_after' => $after];
        }, 3);
    }

    public function reserve(int $userId, string $amount, string $idempotencyKey, ?string $referenceType = null, ?int $referenceId = null, ?string $remark = null): Wallet
    {
        return DB::transaction(function () use ($userId, $amount, $idempotencyKey, $referenceType, $referenceId, $remark) {
            $existing = WalletLedger::query()->where('idempotency_key', $idempotencyKey.':reserve')->first();
            if ($existing) {
                return Wallet::query()->findOrFail($existing->wallet_id);
            }
            $wallet = Wallet::query()->where('user_id', $userId)->lockForUpdate()->firstOrFail();
            $available = bcsub((string) $wallet->balance, (string) $wallet->frozen_balance, 6);
            if (bccomp($available, $amount, 6) < 0) {
                throw new RuntimeException('INSUFFICIENT_BALANCE');
            }
            $wallet->frozen_balance = bcadd((string) $wallet->frozen_balance, $amount, 6);
            $wallet->save();
            $this->ledger($wallet, 'reserve', '0.000000', $idempotencyKey.':reserve', $referenceType ?? 'api_call', $referenceId, $remark ?? 'API 调用余额预占');
            return $wallet;
        }, 3);
    }

    public function commitReserved(int $userId, string $amount, string $idempotencyKey, ?int $referenceId = null, ?string $referenceType = null, ?string $remark = null): Wallet
    {
        return DB::transaction(function () use ($userId, $amount, $idempotencyKey, $referenceId, $referenceType, $remark) {
            $existing = WalletLedger::query()->where('idempotency_key', $idempotencyKey.':commit')->first();
            if ($existing) {
                return Wallet::query()->findOrFail($existing->wallet_id);
            }
            $wallet = Wallet::query()->where('user_id', $userId)->lockForUpdate()->firstOrFail();
            if (bccomp((string) $wallet->frozen_balance, $amount, 6) < 0) {
                throw new RuntimeException('INSUFFICIENT_BALANCE');
            }
            $before = (string) $wallet->balance;
            $wallet->balance = bcsub($before, $amount, 6);
            $wallet->frozen_balance = bcsub((string) $wallet->frozen_balance, $amount, 6);
            $wallet->save();
            $this->ledger($wallet, 'consume', bcsub('0.000000', $amount, 6), $idempotencyKey.':commit', $referenceType ?? 'api_call', $referenceId, $remark ?? 'API 调用扣费');
            return $wallet;
        }, 3);
    }

    public function releaseReserved(int $userId, string $amount, string $idempotencyKey, ?int $referenceId = null, ?string $referenceType = null, ?string $remark = null): Wallet
    {
        return DB::transaction(function () use ($userId, $amount, $idempotencyKey, $referenceId, $referenceType, $remark) {
            $existing = WalletLedger::query()->where('idempotency_key', $idempotencyKey.':release')->first();
            if ($existing) {
                return Wallet::query()->findOrFail($existing->wallet_id);
            }
            $wallet = Wallet::query()->where('user_id', $userId)->lockForUpdate()->firstOrFail();
            $wallet->frozen_balance = bcsub((string) $wallet->frozen_balance, $amount, 6);
            if (bccomp((string) $wallet->frozen_balance, '0', 6) < 0) {
                throw new RuntimeException('WALLET_RESERVATION_INVALID');
            }
            $wallet->save();
            $this->ledger($wallet, 'release', '0.000000', $idempotencyKey.':release', $referenceType ?? 'api_call', $referenceId, $remark ?? '释放 API 调用余额预占');
            return $wallet;
        }, 3);
    }

    public function change(int $userId, string $amount, string $type, string $idempotencyKey, ?string $referenceType = null, ?int $referenceId = null, ?string $remark = null): Wallet
    {
        return DB::transaction(function () use ($userId, $amount, $type, $idempotencyKey, $referenceType, $referenceId, $remark) {
            $existing = WalletLedger::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                return Wallet::query()->findOrFail($existing->wallet_id);
            }

            $wallet = Wallet::query()->where('user_id', $userId)->lockForUpdate()->firstOrFail();
            $before = (string) $wallet->balance;
            $after = bcadd($before, $amount, 6);
            if (bccomp($after, '0.000000', 6) < 0) {
                throw new RuntimeException('INSUFFICIENT_BALANCE');
            }
            $wallet->balance = $after;
            $wallet->save();
            WalletLedger::query()->create([
                'wallet_id' => $wallet->id, 'user_id' => $userId, 'entry_type' => $type,
                'amount' => $amount, 'balance_before' => $before, 'balance_after' => $after,
                'reference_type' => $referenceType, 'reference_id' => $referenceId,
                'idempotency_key' => $idempotencyKey, 'remark' => $remark, 'created_at' => now(),
            ]);
            return $wallet;
        }, 3);
    }

    private function ledger(Wallet $wallet, string $type, string $amount, string $key, ?string $referenceType = null, ?int $referenceId = null, ?string $remark = null): void
    {
        WalletLedger::query()->create([
            'wallet_id' => $wallet->id, 'user_id' => $wallet->user_id, 'entry_type' => $type,
            'amount' => $amount, 'balance_before' => $wallet->balance, 'balance_after' => $wallet->balance,
            'reference_type' => $referenceType, 'reference_id' => $referenceId,
            'idempotency_key' => $key, 'remark' => $remark, 'created_at' => now(),
        ]);
    }
}
