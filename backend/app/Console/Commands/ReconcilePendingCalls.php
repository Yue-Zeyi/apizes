<?php

namespace App\Console\Commands;

use App\Jobs\RebuildDailyStats;
use App\Models\ApiCallLog;
use App\Models\Wallet;
use App\Services\Billing\PackageQuotaService;
use App\Services\Billing\WalletService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class ReconcilePendingCalls extends Command
{
    protected $signature = 'apizes:reconcile-pending {--minutes=10} {--limit=200}';
    protected $description = 'Reconcile stale pending calls when the outcome is known';

    public function handle(PackageQuotaService $quotas, WalletService $wallets): int
    {
        $calls = ApiCallLog::query()->with('provider')->where('status', 'pending')->where('created_at', '<=', now()->subMinutes((int) $this->option('minutes')))
            ->orderBy('created_at')->orderBy('id')->limit((int) $this->option('limit'))->get();
        $affectedDates = [];
        foreach ($calls as $candidate) {
            try {
                $reconciled = DB::transaction(function () use ($candidate, $quotas, $wallets) {
                    // The gateway also locks the call before confirming or failing
                    // it. Re-check under the same lock so a late upstream response
                    // cannot be overwritten by this compensation job.
                    $call = ApiCallLog::query()->lockForUpdate()->find($candidate->id);
                    if (! $call || $call->status !== 'pending') {
                        return null;
                    }
                    // A generic HTTP timeout has an unknown remote outcome and
                    // cannot be safely compensated without a provider query API.
                    // Leave the reservation pending for manual reconciliation.
                    if ($call->result_code === 'SETTLEMENT_PENDING') {
                        return null;
                    }
                    $routeConfig = DB::table('api_product_providers')
                        ->where('product_id', $call->product_id)
                        ->where('provider_id', $call->provider_id)
                        ->where('status', 'active')
                        ->value('config');
                    $routeConfig = is_string($routeConfig) ? (json_decode($routeConfig, true) ?: []) : (array) $routeConfig;
                    $routeAdapter = $routeConfig['adapter'] ?? null;
                    if ($call->result_code === 'UPSTREAM_TIMEOUT'
                        && ($routeAdapter === 'generic_http' || ($routeAdapter === null && $call->provider?->adapter === 'generic_http'))) {
                        return null;
                    }
                    if ($call->user_package_id) {
                        $quotas->release($call->user_package_id, 'gateway:'.$call->api_key_id.':'.$call->idempotency_key, $call->id);
                    } elseif ($call->billing_source === 'balance') {
                        // Historical/manual pending rows may predate wallet creation; there is
                        // no reservation to release in that case, but the call still needs
                        // to leave the pending queue so one malformed row cannot block a batch.
                        if (Wallet::query()->where('user_id', $call->user_id)->exists()) {
                            $wallets->releaseReserved($call->user_id, (string) $call->selling_amount, 'gateway:'.$call->api_key_id.':'.$call->idempotency_key, $call->id);
                        }
                    }
                    $call->update(['status' => 'failed', 'result_code' => 'UPSTREAM_UNAVAILABLE', 'http_status' => 503]);
                    return $call->created_at->toDateString();
                }, 3);
                if ($reconciled) {
                    $affectedDates[$reconciled] = true;
                }
            } catch (Throwable $exception) {
                // Keep a malformed reservation visible for the next run and let
                // the remaining batch continue; operators can inspect the error log.
                report($exception);
            }
        }
        foreach (array_keys($affectedDates) as $date) {
            RebuildDailyStats::dispatch($date);
        }
        $this->info('Reconciled '.$calls->count().' pending calls.');
        return self::SUCCESS;
    }
}
