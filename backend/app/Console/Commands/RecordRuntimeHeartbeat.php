<?php

namespace App\Console\Commands;

use App\Jobs\RecordQueueWorkerHeartbeat;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

class RecordRuntimeHeartbeat extends Command
{
    public const SCHEDULER_CACHE_KEY = 'apizes:health:scheduler:last_seen';

    protected $signature = 'apizes:runtime-heartbeat';

    protected $description = 'Record scheduler liveness and dispatch a queue worker heartbeat';

    public function handle(): int
    {
        $ttlSeconds = max(1, (int) config('apizes.health.heartbeat_ttl_seconds', 900));

        try {
            if (! Cache::put(self::SCHEDULER_CACHE_KEY, now()->timestamp, $ttlSeconds)) {
                $this->error('Unable to record the scheduler heartbeat.');

                return self::FAILURE;
            }

            RecordQueueWorkerHeartbeat::dispatch();
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Unable to dispatch the queue worker heartbeat.');

            return self::FAILURE;
        }

        $this->info('Runtime heartbeat recorded.');

        return self::SUCCESS;
    }
}
