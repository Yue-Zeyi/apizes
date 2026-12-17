<?php

namespace App\Services\Billing;

use App\Models\PackageQuotaLedger;
use App\Models\UserPackage;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PackageQuotaService
{
    public function reserve(int $userId, int $productId, string $idempotencyKey): UserPackage
    {
        return DB::transaction(function () use ($userId, $productId, $idempotencyKey) {
            $existing = PackageQuotaLedger::query()->where('idempotency_key', $idempotencyKey.':reserve')->first();
            if ($existing) {
                return UserPackage::query()->findOrFail($existing->user_package_id);
            }

            $package = UserPackage::query()->where('user_id', $userId)->where('product_id', $productId)
                ->where('status', 'active')->where('effective_at', '<=', now())->where('expires_at', '>', now())
                ->where('available_units', '>', 0)->orderBy('expires_at')->orderBy('id')->lockForUpdate()->first();
            if (! $package) {
                throw new RuntimeException('PACKAGE_QUOTA_INSUFFICIENT');
            }

            $before = $this->snapshot($package);
            $package->available_units--;
            $package->reserved_units++;
            $package->assertInvariant();
            $package->save();
            $this->ledger($package, 'reserve', -1, $before, $idempotencyKey.':reserve');

            return $package;
        }, 3);
    }

    public function consume(int $userPackageId, string $idempotencyKey, ?int $callId = null): UserPackage
    {
        return DB::transaction(function () use ($userPackageId, $idempotencyKey, $callId) {
            $existing = PackageQuotaLedger::query()->where('idempotency_key', $idempotencyKey.':consume')->first();
            if ($existing) {
                return UserPackage::query()->findOrFail($userPackageId);
            }
            $package = UserPackage::query()->lockForUpdate()->findOrFail($userPackageId);
            if ($package->reserved_units < 1) {
                throw new RuntimeException('PACKAGE_RESERVATION_PENDING');
            }
            $before = $this->snapshot($package);
            $package->reserved_units--;
            $package->consumed_units++;
            $allocation = $this->nextAllocation($package, 'consume');
            if ((int) $package->available_units === 0 && (int) $package->reserved_units === 0
                && (int) $package->consumed_units === (int) $package->total_units) {
                $package->status = 'exhausted';
            }
            $package->assertInvariant();
            $package->save();
            $this->ledger($package, 'consume', 1, $before, $idempotencyKey.':consume', $callId, null, null, $allocation['revenue'], $allocation['fee']);
            return $package;
        }, 3);
    }

    public function release(int $userPackageId, string $idempotencyKey, ?int $callId = null): UserPackage
    {
        return DB::transaction(function () use ($userPackageId, $idempotencyKey, $callId) {
            $existing = PackageQuotaLedger::query()->where('idempotency_key', $idempotencyKey.':release')->first();
            if ($existing) {
                return UserPackage::query()->findOrFail($userPackageId);
            }
            $package = UserPackage::query()->lockForUpdate()->findOrFail($userPackageId);
            if ($package->reserved_units < 1) {
                throw new RuntimeException('PACKAGE_RESERVATION_PENDING');
            }
            $before = $this->snapshot($package);
            $package->reserved_units--;
            $allocation = ['revenue' => '0.000000', 'fee' => '0.000000'];
            if ($package->expires_at->isFuture()) {
                $package->available_units++;
            } else {
                $package->expired_units++;
                $package->status = $package->reserved_units === 0 && $package->available_units === 0
                    ? 'expired'
                    : $package->status;
                // A reservation released after expiry becomes breakage. Allocate its
                // share here so the package's recognized revenue still closes exactly.
                $allocation = $this->nextAllocation($package, 'release', 1);
            }
            $package->assertInvariant();
            $package->save();
            $this->ledger(
                $package,
                'release',
                1,
                $before,
                $idempotencyKey.':release',
                $callId,
                null,
                null,
                $allocation['revenue'],
                $allocation['fee'],
            );
            return $package;
        }, 3);
    }

    public function adjust(int $userPackageId, int $units, int $operatorUserId, string $reason, string $idempotencyKey): UserPackage
    {
        if ($units === 0) {
            throw new RuntimeException('REQUEST_INVALID');
        }

        return DB::transaction(function () use ($userPackageId, $units, $operatorUserId, $reason, $idempotencyKey) {
            $existing = PackageQuotaLedger::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                return UserPackage::query()->findOrFail($userPackageId);
            }
            $package = UserPackage::query()->lockForUpdate()->findOrFail($userPackageId);
            if ($package->status !== 'active' || $package->expires_at->isPast()) {
                throw new RuntimeException('PACKAGE_STATE_INVALID');
            }
            if ($units < 0 && (int) $package->available_units < abs($units)) {
                throw new RuntimeException('PACKAGE_QUOTA_INSUFFICIENT');
            }

            $before = $this->snapshot($package);
            $package->available_units += $units;
            $package->total_units += $units;
            if ((int) $package->total_units < 1) {
                throw new RuntimeException('PACKAGE_QUOTA_INSUFFICIENT');
            }
            $package->assertInvariant();
            $package->save();
            $this->ledger($package, 'adjust', $units, $before, $idempotencyKey, null, $operatorUserId, $reason);

            return $package;
        }, 3);
    }

    public function refundConsumed(int $userPackageId, string $idempotencyKey, int $callId, string $reason): UserPackage
    {
        return DB::transaction(function () use ($userPackageId, $idempotencyKey, $callId, $reason) {
            $ledgerKey = $idempotencyKey.':quota';
            $existing = PackageQuotaLedger::query()->where('idempotency_key', $ledgerKey)->first();
            if ($existing) {
                return UserPackage::query()->findOrFail($userPackageId);
            }
            $package = UserPackage::query()->lockForUpdate()->findOrFail($userPackageId);
            if ((int) $package->consumed_units < 1) {
                throw new RuntimeException('PACKAGE_CONSUMPTION_NOT_FOUND');
            }

            $before = $this->snapshot($package);
            $package->consumed_units--;
            if ($package->expires_at->isFuture()) {
                $package->available_units++;
                $package->status = 'active';
            } else {
                $package->expired_units++;
                $package->status = 'expired';
            }
            $package->assertInvariant();
            $package->save();
            $this->ledger($package, 'refund', 1, $before, $ledgerKey, $callId, null, $reason);

            return $package;
        }, 3);
    }

    private function snapshot(UserPackage $package): array
    {
        return [
            'available' => (int) $package->available_units, 'reserved' => (int) $package->reserved_units,
            'consumed' => (int) $package->consumed_units, 'expired' => (int) $package->expired_units,
            'refunded' => (int) $package->refunded_units,
        ];
    }

    private function ledger(
        UserPackage $package,
        string $type,
        int $units,
        array $before,
        string $key,
        ?int $callId = null,
        ?int $operatorUserId = null,
        ?string $reason = null,
        ?string $allocatedRevenue = null,
        ?string $allocatedFee = null,
    ): void
    {
        PackageQuotaLedger::query()->create([
            'user_package_id' => $package->id, 'user_id' => $package->user_id,
            'product_id' => $package->product_id, 'call_id' => $callId, 'order_id' => $package->order_id,
            'entry_type' => $type, 'units' => $units,
            'available_before' => $before['available'], 'available_after' => $package->available_units,
            'reserved_before' => $before['reserved'], 'reserved_after' => $package->reserved_units,
            'consumed_before' => $before['consumed'], 'consumed_after' => $package->consumed_units,
            'expired_before' => $before['expired'], 'expired_after' => $package->expired_units,
            'refunded_before' => $before['refunded'], 'refunded_after' => $package->refunded_units,
            'allocated_revenue' => $allocatedRevenue ?? ($type === 'consume' ? $package->unit_revenue : 0),
            'allocated_payment_fee' => $allocatedFee ?? ($type === 'consume' ? $package->unit_payment_fee : 0),
            'idempotency_key' => $key, 'operator_user_id' => $operatorUserId,
            'reason' => $reason, 'created_at' => now(),
        ]);
    }

    private function nextAllocation(UserPackage $package, string $type, int $units = 1): array
    {
        if (! in_array($type, ['consume', 'expire', 'release'], true)) {
            return ['revenue' => '0.000000', 'fee' => '0.000000'];
        }

        if ($type === 'release' && $package->expires_at->isFuture()) {
            return ['revenue' => '0.000000', 'fee' => '0.000000'];
        }

        $revenueAllocated = (string) PackageQuotaLedger::query()
            ->where('user_package_id', $package->id)
            ->whereIn('entry_type', ['consume', 'expire', 'release'])
            ->sum('allocated_revenue');
        $feeAllocated = (string) PackageQuotaLedger::query()
            ->where('user_package_id', $package->id)
            ->whereIn('entry_type', ['consume', 'expire', 'release'])
            ->sum('allocated_payment_fee');
        $classifiedUnits = (int) $package->consumed_units + (int) $package->expired_units + (int) $package->refunded_units;
        $isTerminal = $classifiedUnits === (int) $package->total_units;
        $unitRevenue = bcmul((string) $package->unit_revenue, (string) $units, 6);
        $unitFee = bcmul((string) $package->unit_payment_fee, (string) $units, 6);

        return [
            'revenue' => $isTerminal
                ? $this->nonNegativeDifference((string) $package->paid_amount, $revenueAllocated)
                : $unitRevenue,
            'fee' => $isTerminal
                ? $this->nonNegativeDifference((string) $package->payment_fee, $feeAllocated)
                : $unitFee,
        ];
    }

    private function nonNegativeDifference(string $total, string $allocated): string
    {
        $difference = bcsub($total, $allocated, 6);
        return bccomp($difference, '0.000000', 6) < 0 ? '0.000000' : $difference;
    }
}
