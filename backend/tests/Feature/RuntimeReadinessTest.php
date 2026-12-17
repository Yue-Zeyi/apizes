<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class RuntimeReadinessTest extends TestCase
{
    private const SCHEDULER_KEY = 'apizes:health:scheduler:last_seen';

    private const QUEUE_WORKER_KEY = 'apizes:health:queue_worker:last_seen';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'cache.default' => 'array',
            'queue.default' => 'sync',
            'session.driver' => 'array',
            'apizes.health.heartbeat_enabled' => true,
            'apizes.health.heartbeat_fresh_seconds' => 180,
            'apizes.health.heartbeat_ttl_seconds' => 900,
        ]);
        Cache::flush();
    }

    public function test_runtime_heartbeat_records_scheduler_and_queue_worker_liveness(): void
    {
        $startedAt = now()->timestamp;

        $this->artisan('apizes:runtime-heartbeat')->assertSuccessful();

        $finishedAt = now()->timestamp;
        $this->assertIsInt(Cache::get(self::SCHEDULER_KEY));
        $this->assertIsInt(Cache::get(self::QUEUE_WORKER_KEY));
        $this->assertGreaterThanOrEqual($startedAt, Cache::get(self::SCHEDULER_KEY));
        $this->assertLessThanOrEqual($finishedAt, Cache::get(self::SCHEDULER_KEY));
        $this->assertGreaterThanOrEqual($startedAt, Cache::get(self::QUEUE_WORKER_KEY));
        $this->assertLessThanOrEqual($finishedAt, Cache::get(self::QUEUE_WORKER_KEY));
    }

    public function test_health_endpoint_marks_heartbeats_disabled_when_monitoring_is_off(): void
    {
        config(['apizes.health.heartbeat_enabled' => false]);

        $this->getJson('/api/health')
            ->assertOk()
            ->assertJsonPath('data.scheduler', 'disabled')
            ->assertJsonPath('data.queue_worker', 'disabled');
    }

    public function test_health_endpoint_accepts_fresh_scheduler_and_worker_heartbeats(): void
    {
        Cache::put(self::SCHEDULER_KEY, now()->timestamp, 900);
        Cache::put(self::QUEUE_WORKER_KEY, now()->timestamp, 900);

        $this->getJson('/api/health')
            ->assertOk()
            ->assertJsonPath('data.scheduler', 'ok')
            ->assertJsonPath('data.queue_worker', 'ok');
    }

    public function test_health_endpoint_fails_while_required_heartbeats_are_missing(): void
    {
        $this->getJson('/api/health')
            ->assertServiceUnavailable()
            ->assertJsonPath('code', 'HEALTH_DEGRADED')
            ->assertJsonPath('meta.scheduler', 'waiting')
            ->assertJsonPath('meta.queue_worker', 'waiting');
    }

    public function test_health_endpoint_fails_when_required_heartbeats_are_stale(): void
    {
        $staleTimestamp = now()->subSeconds(181)->timestamp;
        Cache::put(self::SCHEDULER_KEY, $staleTimestamp, 900);
        Cache::put(self::QUEUE_WORKER_KEY, $staleTimestamp, 900);

        $this->getJson('/api/health')
            ->assertServiceUnavailable()
            ->assertJsonPath('meta.scheduler', 'stale')
            ->assertJsonPath('meta.queue_worker', 'stale');
    }

    public function test_health_endpoint_fails_closed_for_invalid_heartbeat_values(): void
    {
        Cache::put(self::SCHEDULER_KEY, 'not-a-timestamp', 900);
        Cache::put(self::QUEUE_WORKER_KEY, [], 900);

        $this->getJson('/api/health')
            ->assertServiceUnavailable()
            ->assertJsonPath('meta.scheduler', 'error')
            ->assertJsonPath('meta.queue_worker', 'error');
    }

    public function test_local_runtime_uses_an_isolated_redis_with_file_logging_and_async_workers(): void
    {
        $redisConfigPath = base_path('../runtime/redis.conf');
        $this->assertFileExists($redisConfigPath);

        $redisConfig = file_get_contents($redisConfigPath);
        $startScript = file_get_contents(base_path('../scripts/start-services.sh'));
        $devScript = file_get_contents(base_path('../scripts/dev.sh'));
        $localEnvironment = file_get_contents(base_path('.env'));
        $exampleEnvironment = file_get_contents(base_path('.env.example'));

        $this->assertStringContainsString('bind 127.0.0.1', $redisConfig);
        $this->assertStringContainsString('port 6380', $redisConfig);
        $this->assertStringContainsString('daemonize yes', $redisConfig);
        $this->assertStringContainsString('logfile /Applications/EServer/www/apizes.cc/runtime/redis.log', $redisConfig);
        $this->assertStringContainsString('pidfile /Applications/EServer/www/apizes.cc/runtime/redis.pid', $redisConfig);
        $this->assertStringContainsString('dir /Applications/EServer/www/apizes.cc/runtime/redis-data', $redisConfig);
        $this->assertStringContainsString('REDIS_CONFIG="$ROOT_DIR/runtime/redis.conf"', $startScript);
        $this->assertStringContainsString('redis_ping()', $startScript);
        $this->assertStringNotContainsString('redis-cli', $startScript);
        $this->assertStringNotContainsString('redis-server', $devScript);
        foreach ([$localEnvironment, $exampleEnvironment] as $environment) {
            $this->assertMatchesRegularExpression('/^CACHE_STORE=redis$/m', $environment);
            $this->assertMatchesRegularExpression('/^QUEUE_CONNECTION=redis$/m', $environment);
            $this->assertMatchesRegularExpression('/^REDIS_PORT=6380$/m', $environment);
        }
    }
}
