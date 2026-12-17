<?php

namespace App\Console\Commands;

use App\Services\Operations\DailyStatsService;
use Illuminate\Console\Command;

class AggregateDailyStats extends Command
{
    protected $signature = 'apizes:aggregate-daily {date?}';
    protected $description = 'Rebuild bounded daily API and provider aggregates';

    public function handle(DailyStatsService $stats): int
    {
        $date = $this->argument('date') ?: now()->toDateString();
        $stats->rebuild($date);

        $this->info('Rebuilt product, provider and package daily aggregates for '.$date.'.');

        return self::SUCCESS;
    }
}
