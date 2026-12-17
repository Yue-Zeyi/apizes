<?php

namespace App\Console\Commands;

use App\Jobs\ReconcilePaymentRefund;
use App\Models\PaymentRefund;
use Illuminate\Console\Command;

class ReconcilePaymentRefunds extends Command
{
    protected $signature = 'apizes:reconcile-payment-refunds {--limit=200}';
    protected $description = '查询并补偿外部支付退款结果';

    public function handle(): int
    {
        $limit = min(max((int) $this->option('limit'), 1), 1000);
        $ids = PaymentRefund::query()->whereIn('status', ['created', 'processing', 'local_settlement_failed'])
            ->where(fn ($query) => $query->whereNull('next_query_at')->orWhere('next_query_at', '<=', now()))
            ->orderByRaw('COALESCE(next_query_at, created_at)')->orderBy('id')->limit($limit)->pluck('id');
        foreach ($ids as $id) ReconcilePaymentRefund::dispatch((int) $id);
        $this->info('已派发 '.$ids->count().' 个退款对账任务。');
        return self::SUCCESS;
    }
}
