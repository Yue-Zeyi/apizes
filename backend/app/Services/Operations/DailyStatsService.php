<?php

namespace App\Services\Operations;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DailyStatsService
{
    public function rebuild(string $date): void
    {
        $date = Carbon::parse($date, config('app.timezone'))->toDateString();
        $lock = Cache::lock(
            'apizes:daily-stats:'.$date,
            (int) config('apizes.stats_rebuild_lock_seconds', 1800)
        );
        $lock->block(
            (int) config('apizes.stats_rebuild_lock_wait', 300),
            fn () => $this->rebuildLocked($date)
        );
    }

    private function rebuildLocked(string $date): void
    {
        $start = Carbon::parse($date, config('app.timezone'))->startOfDay();
        $end = $start->copy()->addDay();
        $date = $start->toDateString();
        $updatedAt = now();

        $productP95 = $this->productP95($start, $end);
        $productRows = DB::table('api_call_logs')
            ->where('created_at', '>=', $start)->where('created_at', '<', $end)
            ->selectRaw('product_id, customer_type, COUNT(*) total_calls')
            ->selectRaw("SUM(status='success') success_calls, SUM(status='failed') failed_calls, SUM(status='refunded') refunded_calls")
            ->selectRaw("SUM(CASE WHEN status='success' THEN selling_amount ELSE 0 END) selling_amount")
            ->selectRaw("SUM(CASE WHEN status IN ('success','refunded') THEN provider_cost ELSE 0 END) provider_cost")
            ->selectRaw("SUM(CASE WHEN status IN ('success','refunded') THEN payment_fee ELSE 0 END) payment_fee")
            ->selectRaw("SUM(CASE WHEN status IN ('success','refunded') THEN platform_profit ELSE 0 END) platform_profit")
            ->groupBy('product_id', 'customer_type')->get()
            ->map(function ($row) use ($productP95, $date, $updatedAt) {
                $row = (array) $row;
                $key = $row['product_id'].':'.$row['customer_type'];
                return $row + ['p95_latency_ms' => $productP95[$key] ?? 0, 'stat_date' => $date, 'updated_at' => $updatedAt];
            })->all();

        $providerP95 = $this->providerP95($start, $end);
        $providerRows = DB::table('api_call_logs')
            ->where('created_at', '>=', $start)->where('created_at', '<', $end)->whereNotNull('provider_id')
            ->selectRaw('product_id, provider_id, customer_type, COUNT(*) total_calls')
            ->selectRaw("SUM(status IN ('success','refunded')) success_calls, SUM(status='failed') failed_calls")
            ->selectRaw('COALESCE(SUM(latency_ms),0) latency_total_ms, COALESCE(MAX(latency_ms),0) latency_max_ms')
            ->selectRaw("SUM(CASE WHEN status IN ('success','refunded') THEN provider_cost ELSE 0 END) provider_cost")
            ->groupBy('product_id', 'provider_id', 'customer_type')->get()
            ->map(function ($row) use ($providerP95, $date, $updatedAt) {
                $row = (array) $row;
                $key = $row['product_id'].':'.$row['provider_id'].':'.$row['customer_type'];
                return $row + ['p95_latency_ms' => $providerP95[$key] ?? 0, 'stat_date' => $date, 'updated_at' => $updatedAt];
            })->all();

        // Keep the customer workbench off the high-cardinality call log. This
        // aggregate is intentionally keyed by user and day so a dashboard
        // refresh remains a small indexed lookup even after millions of calls.
        $userRows = DB::table('api_call_logs')
            ->where('created_at', '>=', $start)->where('created_at', '<', $end)
            ->selectRaw('user_id, customer_type, COUNT(*) total_calls')
            ->selectRaw("SUM(status='success') success_calls")
            ->selectRaw("SUM(CASE WHEN status='success' THEN selling_amount ELSE 0 END) spend_amount")
            ->groupBy('user_id', 'customer_type')->get()
            ->map(function ($row) use ($date, $updatedAt) {
                return array_merge((array) $row, ['stat_date' => $date, 'updated_at' => $updatedAt]);
            })->all();

        $packageStats = [];
        $sales = DB::table('package_orders')
            ->where('paid_at', '>=', $start)->where('paid_at', '<', $end)->whereIn('status', ['paid', 'refunded'])
            ->selectRaw('package_id, product_id, COUNT(*) sold_orders, SUM(total_units) sold_units')
            ->selectRaw("SUM(CASE WHEN status='paid' THEN total_amount ELSE 0 END) paid_amount")
            ->groupBy('package_id', 'product_id')->get();
        foreach ($sales as $row) {
            $packageStats[$row->package_id.':'.$row->product_id] = [
                'package_id' => $row->package_id, 'product_id' => $row->product_id,
                'sold_orders' => $row->sold_orders, 'sold_units' => $row->sold_units,
                'paid_amount' => $row->paid_amount, 'consumed_units' => 0, 'expired_units' => 0,
                'refunded_orders' => 0, 'allocated_revenue' => '0.000000', 'breakage_revenue' => '0.000000',
            ];
        }
        $quota = DB::table('package_quota_ledger as ledger')
            ->join('user_packages as packages', 'packages.id', '=', 'ledger.user_package_id')
            ->where('ledger.created_at', '>=', $start)->where('ledger.created_at', '<', $end)
            ->whereIn('ledger.entry_type', ['consume', 'expire', 'release'])
            ->selectRaw('packages.package_id, ledger.product_id')
            ->selectRaw("SUM(CASE WHEN ledger.entry_type='consume' THEN ledger.units ELSE 0 END) consumed_units")
            ->selectRaw("SUM(CASE WHEN ledger.entry_type='expire' OR (ledger.entry_type='release' AND ledger.expired_after > ledger.expired_before) THEN ledger.units ELSE 0 END) expired_units")
            ->selectRaw("SUM(CASE WHEN ledger.entry_type='consume' THEN ledger.allocated_revenue ELSE 0 END) allocated_revenue")
            ->selectRaw("SUM(CASE WHEN ledger.entry_type='expire' OR (ledger.entry_type='release' AND ledger.expired_after > ledger.expired_before) THEN ledger.allocated_revenue ELSE 0 END) breakage_revenue")
            ->groupBy('packages.package_id', 'ledger.product_id')->get();
        foreach ($quota as $row) {
            $key = $row->package_id.':'.$row->product_id;
            $packageStats[$key] ??= [
                'package_id' => $row->package_id, 'product_id' => $row->product_id,
                'sold_orders' => 0, 'sold_units' => 0, 'paid_amount' => '0.000000',
                'consumed_units' => 0, 'expired_units' => 0, 'refunded_orders' => 0,
                'allocated_revenue' => '0.000000', 'breakage_revenue' => '0.000000',
            ];
            foreach (['consumed_units', 'expired_units', 'allocated_revenue', 'breakage_revenue'] as $field) {
                $packageStats[$key][$field] = $row->{$field};
            }
        }
        $refunds = DB::table('package_orders')
            ->where('refunded_at', '>=', $start)->where('refunded_at', '<', $end)->where('status', 'refunded')
            ->selectRaw('package_id, product_id, COUNT(*) refunded_orders')->groupBy('package_id', 'product_id')->get();
        foreach ($refunds as $row) {
            $key = $row->package_id.':'.$row->product_id;
            $packageStats[$key] ??= [
                'package_id' => $row->package_id, 'product_id' => $row->product_id,
                'sold_orders' => 0, 'sold_units' => 0, 'paid_amount' => '0.000000',
                'consumed_units' => 0, 'expired_units' => 0, 'refunded_orders' => 0,
                'allocated_revenue' => '0.000000', 'breakage_revenue' => '0.000000',
            ];
            $packageStats[$key]['refunded_orders'] = $row->refunded_orders;
        }
        $packageRows = array_map(
            fn (array $row) => $row + ['stat_date' => $date, 'updated_at' => $updatedAt],
            array_values($packageStats)
        );

        DB::transaction(function () use ($date, $packageRows, $productRows, $providerRows, $userRows) {
            DB::table('api_call_daily_stats')->where('stat_date', $date)->delete();
            DB::table('api_provider_daily_stats')->where('stat_date', $date)->delete();
            DB::table('api_package_daily_stats')->where('stat_date', $date)->delete();
            DB::table('api_user_daily_stats')->where('stat_date', $date)->delete();
            if ($productRows !== []) {
                DB::table('api_call_daily_stats')->insert($productRows);
            }
            if ($providerRows !== []) {
                DB::table('api_provider_daily_stats')->insert($providerRows);
            }
            if ($packageRows !== []) {
                DB::table('api_package_daily_stats')->insert($packageRows);
            }
            if ($userRows !== []) {
                DB::table('api_user_daily_stats')->insert($userRows);
            }
        }, 3);
    }

    private function productP95(Carbon $start, Carbon $end): array
    {
        $rows = DB::select(
            "SELECT product_id, customer_type, MAX(CASE WHEN row_num >= CEIL(total_rows * 0.95) THEN latency_ms ELSE 0 END) AS p95_latency_ms
             FROM (
               SELECT product_id, customer_type, latency_ms,
                 ROW_NUMBER() OVER (PARTITION BY product_id, customer_type ORDER BY latency_ms) AS row_num,
                 COUNT(*) OVER (PARTITION BY product_id, customer_type) AS total_rows
               FROM api_call_logs
               WHERE created_at >= ? AND created_at < ? AND latency_ms IS NOT NULL
             ) ranked
             GROUP BY product_id, customer_type",
            [$start, $end]
        );
        return collect($rows)->mapWithKeys(fn ($row) => [$row->product_id.':'.$row->customer_type => (int) $row->p95_latency_ms])->all();
    }

    private function providerP95(Carbon $start, Carbon $end): array
    {
        $rows = DB::select(
            "SELECT product_id, provider_id, customer_type, MAX(CASE WHEN row_num >= CEIL(total_rows * 0.95) THEN latency_ms ELSE 0 END) AS p95_latency_ms
             FROM (
               SELECT product_id, provider_id, customer_type, latency_ms,
                 ROW_NUMBER() OVER (PARTITION BY product_id, provider_id, customer_type ORDER BY latency_ms) AS row_num,
                 COUNT(*) OVER (PARTITION BY product_id, provider_id, customer_type) AS total_rows
               FROM api_call_logs
               WHERE created_at >= ? AND created_at < ? AND latency_ms IS NOT NULL AND provider_id IS NOT NULL
             ) ranked
             GROUP BY product_id, provider_id, customer_type",
            [$start, $end]
        );
        return collect($rows)->mapWithKeys(fn ($row) => [$row->product_id.':'.$row->provider_id.':'.$row->customer_type => (int) $row->p95_latency_ms])->all();
    }
}
