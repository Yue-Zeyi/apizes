<?php

namespace App\Http\Controllers;

use App\Console\Commands\RecordRuntimeHeartbeat;
use App\Jobs\RecordQueueWorkerHeartbeat;
use App\Support\ApiResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

class HealthController extends Controller
{
    public function __invoke()
    {
        $checks = [
            'database' => 'error',
            'redis' => 'error',
            'scheduler' => 'disabled',
            'queue_worker' => 'disabled',
        ];
        try {
            DB::select('SELECT 1');
            $checks['database'] = 'ok';
        } catch (\Throwable) {
        }
        $redisRequired = in_array('redis', [
            config('cache.default'),
            config('queue.default'),
            config('session.driver'),
        ], true);

        if (! $redisRequired) {
            $checks['redis'] = 'disabled';
        } else {
            // A broken Redis client/server must not make this endpoint hang.
            try {
                $address = sprintf('tcp://%s:%s', config('database.redis.default.host', '127.0.0.1'), config('database.redis.default.port', 6379));
                $socket = @stream_socket_client($address, $errno, $error, 0.5, STREAM_CLIENT_CONNECT);
                if (is_resource($socket)) {
                    stream_set_timeout($socket, 1);
                    fwrite($socket, "*1\r\n$4\r\nPING\r\n");
                    $reply = fgets($socket);
                    fclose($socket);
                    $checks['redis'] = $reply !== false && str_contains($reply, 'PONG') ? 'ok' : 'error';
                }
            } catch (\Throwable) {
            }
        }

        if ((bool) config('apizes.health.heartbeat_enabled', false)) {
            try {
                $checks['scheduler'] = $this->heartbeatStatus(RecordRuntimeHeartbeat::SCHEDULER_CACHE_KEY);
                $checks['queue_worker'] = $this->heartbeatStatus(RecordQueueWorkerHeartbeat::CACHE_KEY);
            } catch (\Throwable) {
                $checks['scheduler'] = 'error';
                $checks['queue_worker'] = 'error';
            }
        }

        $healthy = collect($checks)->every(
            fn (string $status): bool => in_array($status, ['ok', 'disabled'], true)
        );

        return $healthy
            ? ApiResponse::success($checks)
            : ApiResponse::error('HEALTH_DEGRADED', '服务依赖异常', 503, $checks);
    }

    private function heartbeatStatus(string $key): string
    {
        $value = Cache::get($key);
        if ($value === null) {
            return 'waiting';
        }
        if (! is_int($value) && (! is_string($value) || preg_match('/^\d+$/', $value) !== 1)) {
            return 'error';
        }

        $timestamp = (int) $value;
        $age = now()->timestamp - $timestamp;
        $freshSeconds = max(1, (int) config('apizes.health.heartbeat_fresh_seconds', 180));
        if ($timestamp <= 0 || $age < -30) {
            return 'error';
        }

        return $age <= $freshSeconds ? 'ok' : 'stale';
    }
}
