<?php

namespace App\Console\Commands;

use App\Models\PackageQuotaLedger;
use App\Models\UserPackage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ExpirePackages extends Command
{
    protected $signature = 'apizes:expire-packages {--limit=500}';
    protected $description = 'Move expired available package quota into the expired counter';

    public function handle(): int
    {
        $ids = UserPackage::query()->where('status', 'active')->where('expires_at', '<=', now())
            ->where('available_units', '>', 0)->orderBy('id')->limit((int) $this->option('limit'))->pluck('id');
        foreach ($ids as $id) {
            DB::transaction(function () use ($id) {
                $package = UserPackage::query()->lockForUpdate()->findOrFail($id);
                $units = (int) $package->available_units;
                if ($units === 0 || $package->expires_at->isFuture()) {
                    return;
                }
                $beforeExpired = (int) $package->expired_units;
                $package->available_units = 0;
                $package->expired_units += $units;
                $package->status = 'expired';
                $package->assertInvariant();
                $package->save();
                $allocatedRevenue = (string) DB::table('package_quota_ledger')
                    ->where('user_package_id', $package->id)
                    ->whereIn('entry_type', ['consume', 'expire', 'release'])
                    ->sum('allocated_revenue');
                $allocatedFee = (string) DB::table('package_quota_ledger')
                    ->where('user_package_id', $package->id)
                    ->whereIn('entry_type', ['consume', 'expire', 'release'])
                    ->sum('allocated_payment_fee');
                $classifiedUnits = (int) $package->consumed_units + (int) $package->expired_units + (int) $package->refunded_units;
                $terminal = $classifiedUnits === (int) $package->total_units;
                $revenue = $terminal
                    ? $this->nonNegativeDifference((string) $package->paid_amount, $allocatedRevenue)
                    : bcmul((string) $package->unit_revenue, (string) $units, 6);
                $fee = $terminal
                    ? $this->nonNegativeDifference((string) $package->payment_fee, $allocatedFee)
                    : bcmul((string) $package->unit_payment_fee, (string) $units, 6);
                PackageQuotaLedger::query()->firstOrCreate(['idempotency_key' => 'expire:'.$package->id.':'.$package->expires_at->timestamp], [
                    'user_package_id' => $package->id, 'user_id' => $package->user_id, 'product_id' => $package->product_id,
                    'order_id' => $package->order_id, 'entry_type' => 'expire', 'units' => $units,
                    'available_before' => $units, 'available_after' => 0,
                    'reserved_before' => $package->reserved_units, 'reserved_after' => $package->reserved_units,
                    'consumed_before' => $package->consumed_units, 'consumed_after' => $package->consumed_units,
                    'expired_before' => $beforeExpired, 'expired_after' => $package->expired_units,
                    'refunded_before' => $package->refunded_units, 'refunded_after' => $package->refunded_units,
                    'allocated_revenue' => $revenue,
                    'allocated_payment_fee' => $fee,
                    'reason' => '套餐到期', 'created_at' => now(),
                ]);
            });
        }
        $this->info('Expired '.$ids->count().' package entitlements.');
        return self::SUCCESS;
    }

    private function nonNegativeDifference(string $total, string $allocated): string
    {
        $difference = bcsub($total, $allocated, 6);
        return bccomp($difference, '0.000000', 6) < 0 ? '0.000000' : $difference;
    }
}
