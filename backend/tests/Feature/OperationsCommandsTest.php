<?php

namespace Tests\Feature;

use App\Jobs\RebuildDailyStats;
use App\Models\ApiPackage;
use App\Models\ApiCallLog;
use App\Models\ApiProduct;
use App\Models\Provider;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Billing\ApiKeyService;
use App\Services\Billing\PackageOrderService;
use App\Services\Operations\DailyStatsService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class OperationsCommandsTest extends PlatformTestCase
{
    public function test_daily_rebuild_jobs_release_the_unique_lock_before_processing(): void
    {
        $this->assertInstanceOf(
            ShouldBeUniqueUntilProcessing::class,
            new RebuildDailyStats(now()->toDateString())
        );
    }

    public function test_daily_rebuilds_use_a_shared_lock_for_the_target_date(): void
    {
        $date = now()->toDateString();
        $lock = Cache::lock('apizes:daily-stats:'.$date, 60);
        $this->assertTrue($lock->get());
        config(['apizes.stats_rebuild_lock_wait' => 0]);

        $this->expectException(LockTimeoutException::class);
        try {
            app(DailyStatsService::class)->rebuild($date);
        } finally {
            $lock->release();
        }
    }

    public function test_daily_aggregation_uses_sargable_half_open_time_ranges(): void
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->artisan('apizes:aggregate-daily', ['date' => now()->toDateString()])->assertSuccessful();

        $queries = collect(DB::getQueryLog())
            ->pluck('query')
            ->filter(fn (string $query) => str_contains($query, 'api_call_logs')
                || str_contains($query, 'package_orders')
                || str_contains($query, 'package_quota_ledger'))
            ->implode("\n");
        DB::disableQueryLog();

        $this->assertNotSame('', $queries);
        $this->assertStringNotContainsString('date(', strtolower($queries));
        $this->assertGreaterThanOrEqual(5, substr_count($queries, '>= ?') + substr_count($queries, '>=?'));
        $this->assertGreaterThanOrEqual(5, substr_count($queries, '< ?') + substr_count($queries, '<?'));
    }

    public function test_daily_aggregation_columns_have_matching_time_range_indexes(): void
    {
        $expectedIndexes = [
            'package_orders.idx_package_orders_status_paid' => ['status', 'paid_at', 'package_id', 'product_id'],
            'package_orders.idx_package_orders_status_refunded' => ['status', 'refunded_at', 'package_id', 'product_id'],
            'package_quota_ledger.idx_package_quota_ledger_type_created' => ['entry_type', 'created_at', 'user_package_id', 'product_id'],
            'api_call_logs.idx_api_call_logs_status_created' => ['status', 'created_at', 'id'],
        ];

        foreach ($expectedIndexes as $key => $expectedColumns) {
            [$table, $index] = explode('.', $key, 2);
            $columns = DB::table('information_schema.statistics')
                ->where('table_schema', DB::getDatabaseName())
                ->where('table_name', $table)
                ->where('index_name', $index)
                ->orderBy('seq_in_index')
                ->selectRaw('COLUMN_NAME AS column_name')
                ->get()
                ->pluck('column_name')
                ->all();
            $this->assertSame($expectedColumns, $columns, "{$index} 的列顺序不匹配查询条件");
        }
    }

    public function test_daily_aggregation_populates_product_provider_and_package_stats(): void
    {
        $user = User::query()->create([
            'username' => 'aggregate_user', 'email' => 'aggregate@example.com',
            'password' => Hash::make('Secret123!'), 'referral_code' => 'AGGREGATE', 'status' => 'active',
        ]);
        Wallet::query()->create([
            'user_id' => $user->id, 'balance' => '1.000000', 'frozen_balance' => 0,
            'currency' => 'CNY', 'status' => 'active',
        ]);
        $product = ApiProduct::query()->create([
            'code' => 'aggregate.query', 'name' => '聚合测试', 'version' => 'v1',
            'endpoint' => '/api/v1/aggregate/query', 'default_retail_price' => '0.100000',
            'billing_mode' => 'package_only', 'status' => 'active',
        ]);
        $package = ApiPackage::query()->create([
            'code' => 'AGGREGATE10', 'product_id' => $product->id, 'name' => '聚合 10 次',
            'sale_price' => '0.500000', 'total_units' => 10, 'validity_days' => 30, 'status' => 'active',
        ]);
        $provider = Provider::query()->create([
            'code' => 'aggregate_mock', 'name' => '聚合 Mock', 'status' => 'active', 'health_status' => 'healthy',
        ]);
        DB::table('api_product_providers')->insert([
            'product_id' => $product->id, 'provider_id' => $provider->id, 'priority' => 1,
            'cost_price' => '0.010000', 'timeout_ms' => 1000, 'retry_limit' => 0,
            'config' => json_encode(['adapter' => 'mock']), 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        app(PackageOrderService::class)->purchaseWithWallet($user, $package, 1, 'aggregate_buy');
        $key = app(ApiKeyService::class)->create($user, '聚合 Key');
        $this->withHeaders([
            'Authorization' => 'Bearer '.$key['plaintext'], 'Idempotency-Key' => 'aggregate_call_1',
        ])->postJson('/api/v1/aggregate/query', [])->assertOk();

        $this->artisan('apizes:aggregate-daily', ['date' => now()->toDateString()])->assertSuccessful();

        $this->assertDatabaseHas('api_call_daily_stats', [
            'stat_date' => now()->toDateString(), 'product_id' => $product->id, 'total_calls' => 1,
        ]);
        $this->assertDatabaseHas('api_provider_daily_stats', [
            'stat_date' => now()->toDateString(), 'product_id' => $product->id,
            'provider_id' => $provider->id, 'total_calls' => 1, 'success_calls' => 1,
        ]);
        $this->assertDatabaseHas('api_package_daily_stats', [
            'stat_date' => now()->toDateString(), 'package_id' => $package->id,
            'sold_orders' => 1, 'sold_units' => 10, 'consumed_units' => 1,
        ]);
    }

    public function test_pending_reconciliation_rebuilds_the_original_call_date(): void
    {
        $user = User::query()->create([
            'username' => 'reconcile_history', 'email' => 'reconcile_history@example.com',
            'password' => Hash::make('Secret123!'), 'referral_code' => 'RECONCILEHISTORY', 'status' => 'active',
        ]);
        $product = ApiProduct::query()->create([
            'code' => 'reconcile.history', 'name' => '跨日补偿', 'version' => 'v1',
            'endpoint' => '/api/v1/reconcile/history', 'default_retail_price' => '0.100000',
            'billing_mode' => 'balance_only', 'status' => 'active',
        ]);
        $createdAt = now()->subDay()->setTime(12, 0);
        ApiCallLog::query()->create([
            'request_id' => 'req_reconcile_history', 'idempotency_key' => 'reconcile_history',
            'user_id' => $user->id, 'product_id' => $product->id, 'customer_type' => 'retail',
            'billing_source' => 'balance', 'http_status' => 504, 'result_code' => 'UPSTREAM_TIMEOUT',
            'status' => 'pending', 'selling_amount' => '0.100000', 'provider_cost' => '0.020000',
            'payment_fee' => '0.000000', 'platform_profit' => '0.000000', 'refund_amount' => '0.000000',
            'details_status' => 'none', 'created_at' => $createdAt, 'updated_at' => $createdAt,
        ]);
        $date = $createdAt->toDateString();
        $this->artisan('apizes:aggregate-daily', ['date' => $date])->assertSuccessful();
        $this->assertDatabaseHas('api_call_daily_stats', [
            'stat_date' => $date, 'product_id' => $product->id, 'failed_calls' => 0,
        ]);

        $this->artisan('apizes:reconcile-pending', ['--minutes' => 10, '--limit' => 10])->assertSuccessful();

        $this->assertDatabaseHas('api_call_daily_stats', [
            'stat_date' => $date, 'product_id' => $product->id, 'failed_calls' => 1,
        ]);
    }

    public function test_pending_reconciliation_processes_the_oldest_calls_first(): void
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->artisan('apizes:reconcile-pending', ['--minutes' => 10, '--limit' => 10])->assertSuccessful();

        $query = collect(DB::getQueryLog())
            ->pluck('query')
            ->first(fn (string $query) => str_contains($query, 'from `api_call_logs`')
                && str_contains($query, 'where `status` = ?'));
        DB::disableQueryLog();

        $this->assertNotNull($query);
        $this->assertStringContainsString(
            'order by `created_at` asc, `id` asc',
            strtolower(preg_replace('/\s+/', ' ', $query))
        );
    }
}
