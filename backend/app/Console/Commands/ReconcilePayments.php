<?php

namespace App\Console\Commands;

use App\Jobs\ReconcilePaymentAttempt;
use App\Models\PaymentAttempt;
use Illuminate\Console\Command;

class ReconcilePayments extends Command
{
    protected $signature = 'apizes:reconcile-payments {--limit=200}';

    protected $description = '查询并补偿待确认的支付宝和微信支付订单';

    public function handle(): int
    {
        $limit = min(max((int) $this->option('limit'), 1), 1000);
        $ids = PaymentAttempt::query()
            ->whereIn('status', ['creating', 'pending', 'settlement_pending'])
            ->where(fn ($query) => $query->whereNull('next_query_at')->orWhere('next_query_at', '<=', now()))
            ->orderByRaw('COALESCE(next_query_at, created_at)')
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        foreach ($ids as $id) {
            ReconcilePaymentAttempt::dispatch((int) $id);
        }

        $this->info('已派发 '.$ids->count().' 个支付对账任务。');

        return self::SUCCESS;
    }
}
