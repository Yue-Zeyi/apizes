<?php

namespace App\Jobs;

use App\Services\Operations\DailyStatsService;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RebuildDailyStats implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 3600;

    public function __construct(public readonly string $date)
    {
    }

    public function uniqueId(): string
    {
        return $this->date;
    }

    public function handle(DailyStatsService $stats): void
    {
        $stats->rebuild($this->date);
    }
}
