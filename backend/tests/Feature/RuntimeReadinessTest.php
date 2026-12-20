<?php

namespace Tests\Feature;

use Illuminate\Filesystem\Filesystem;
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
        $localEnvironmentPath = base_path('.env');
        if (! is_file($redisConfigPath) || ! is_file($localEnvironmentPath)) {
            $this->markTestSkipped('只在初始化过本地运行时（runtime/ 与 backend/.env）的开发机上执行。');
        }

        $redisConfig = file_get_contents($redisConfigPath);
        $startScript = file_get_contents(base_path('../scripts/start-services.sh'));
        $devScript = file_get_contents(base_path('../scripts/dev.sh'));
        $localEnvironment = file_get_contents($localEnvironmentPath);
        $exampleEnvironment = file_get_contents(base_path('.env.example'));

        $this->assertStringContainsString('bind 127.0.0.1', $redisConfig);
        $this->assertStringContainsString('port 6380', $redisConfig);
        $this->assertStringContainsString('daemonize yes', $redisConfig);
        // 路径一律相对项目目录，脚本和测试都不写死某台开发机的绝对路径。
        $this->assertMatchesRegularExpression('#^logfile \S*/runtime/redis\.log$#m', $redisConfig);
        $this->assertMatchesRegularExpression('#^pidfile \S*/runtime/redis\.pid$#m', $redisConfig);
        $this->assertMatchesRegularExpression('#^dir \S*/runtime/redis-data$#m', $redisConfig);
        $this->assertStringContainsString('REDIS_CONFIG="$ROOT_DIR/runtime/redis.conf"', $startScript);
        $this->assertStringContainsString('redis_ping()', $startScript);
        $this->assertStringNotContainsString('redis-cli', $startScript);
        $this->assertStringNotContainsString('redis-server', $devScript);
        foreach ([$startScript, $devScript] as $script) {
            $this->assertStringNotContainsString('/Applications/', $script);
        }
        foreach ([$localEnvironment, $exampleEnvironment] as $environment) {
            $this->assertMatchesRegularExpression('/^CACHE_STORE=redis$/m', $environment);
            $this->assertMatchesRegularExpression('/^QUEUE_CONNECTION=redis$/m', $environment);
            $this->assertMatchesRegularExpression('/^REDIS_PORT=6380$/m', $environment);
        }
    }

    public function test_local_scripts_generate_isolated_service_configs_without_touching_existing_ones(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('本地脚本依赖 bash。');
        }
        $library = base_path('../scripts/lib/local-env.sh');
        $root = sys_get_temp_dir().'/apizes-local-env-'.bin2hex(random_bytes(4));
        $generate = sprintf(
            'bash -c %s _ %s %s 2>&1',
            escapeshellarg('source "$1" && write_local_runtime_configs "$2"'),
            escapeshellarg($library),
            escapeshellarg($root)
        );
        $files = new Filesystem;

        try {
            exec($generate, $output, $exitCode);
            $this->assertSame(0, $exitCode, implode(PHP_EOL, $output));

            $mysql = file_get_contents($root.'/runtime/mysql.cnf');
            $redis = file_get_contents($root.'/runtime/redis.conf');

            $this->assertMatchesRegularExpression('/^port = 3307$/m', $mysql);
            $this->assertMatchesRegularExpression('/^bind-address = 127\.0\.0\.1$/m', $mysql);
            $this->assertStringContainsString('datadir = '.$root.'/runtime/mysql-data', $mysql);
            $this->assertStringContainsString('socket = '.$root.'/runtime/mysql.sock', $mysql);
            $this->assertMatchesRegularExpression('/^bind 127\.0\.0\.1$/m', $redis);
            $this->assertMatchesRegularExpression('/^port 6380$/m', $redis);
            $this->assertStringContainsString('dir '.$root.'/runtime/redis-data', $redis);
            $this->assertStringContainsString('logfile '.$root.'/runtime/redis.log', $redis);
            $this->assertDirectoryExists($root.'/runtime/redis-data');
            // 生成结果只依赖传入的项目目录，不绑定任何开发机。
            $this->assertStringNotContainsString('/Applications/', $mysql.$redis);

            file_put_contents($root.'/runtime/redis.conf', "# keep me\n");
            exec($generate, $secondOutput, $secondExitCode);
            $this->assertSame(0, $secondExitCode, implode(PHP_EOL, $secondOutput));
            $this->assertStringEqualsFile($root.'/runtime/redis.conf', "# keep me\n");
        } finally {
            $files->deleteDirectory($root);
        }
    }
}
