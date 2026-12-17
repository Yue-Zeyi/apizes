<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

class RecordQueueWorkerHeartbeat implements ShouldQueue
{
    use Queueable;

    public const CACHE_KEY = 'apizes:health:queue_worker:last_seen';

    public function handle(): void
    {
        $ttlSeconds = max(1, (int) config('apizes.health.heartbeat_ttl_seconds', 900));
        if (! Cache::put(self::CACHE_KEY, now()->timestamp, $ttlSeconds)) {
            throw new RuntimeException('Unable to record the queue worker heartbeat.');
        }
    }
}
