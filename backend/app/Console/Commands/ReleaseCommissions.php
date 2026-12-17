<?php

namespace App\Console\Commands;

use App\Models\CommissionLedger;
use Illuminate\Console\Command;

class ReleaseCommissions extends Command
{
    protected $signature = 'apizes:release-commissions {--limit=500}';
    protected $description = 'Release frozen commissions after the observation period';

    public function handle(): int
    {
        $limit = min(max((int) $this->option('limit'), 1), 5000);
        $count = 0;
        do {
            $ids = CommissionLedger::query()->where('status', 'frozen')->where('available_at', '<=', now())
                ->orderBy('id')->limit($limit)->pluck('id');
            if ($ids->isEmpty()) {
                break;
            }
            $count += CommissionLedger::query()->whereIn('id', $ids)->where('status', 'frozen')->update(['status' => 'available']);
        } while ($ids->count() === $limit);
        $this->info("Released {$count} commissions.");
        return self::SUCCESS;
    }
}
