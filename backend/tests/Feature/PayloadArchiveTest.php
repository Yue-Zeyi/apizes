<?php

namespace Tests\Feature;

use App\Models\ApiCallLog;
use App\Models\ApiCallPayload;
use App\Models\ApiProduct;
use App\Models\User;
use App\Services\Operations\PayloadArchiveService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PayloadArchiveTest extends PlatformTestCase
{
    public function test_failed_archive_write_never_clears_the_hot_payload(): void
    {
        $user = User::query()->create([
            'username' => 'archive_failure_user', 'email' => 'archive-failure@example.com',
            'password' => Hash::make('Secret123!'), 'referral_code' => 'ARCHIVEFAIL', 'status' => 'active',
        ]);
        $product = ApiProduct::query()->create([
            'code' => 'archive.failure', 'name' => '归档失败测试', 'version' => 'v1',
            'endpoint' => '/api/v1/archive/failure', 'default_retail_price' => '0.010000',
            'billing_mode' => 'balance_only', 'status' => 'active',
        ]);
        $createdAt = now()->subDays(31);
        $call = ApiCallLog::query()->create([
            'request_id' => 'req_archive_failure', 'idempotency_key' => 'archive_failure',
            'user_id' => $user->id, 'product_id' => $product->id, 'customer_type' => 'retail',
            'billing_source' => 'balance', 'http_status' => 200, 'result_code' => 'OK', 'status' => 'success',
            'selling_amount' => '0.010000', 'provider_cost' => '0.001000', 'payment_fee' => 0,
            'platform_profit' => '0.009000', 'refund_amount' => 0, 'details_status' => 'hot',
            'created_at' => $createdAt, 'updated_at' => $createdAt,
        ]);
        $payload = ApiCallPayload::query()->create([
            'call_id' => $call->id,
            'request_snapshot' => ['card_no' => '***'],
            'response_snapshot' => ['ok' => true],
            'payload_size_bytes' => 32,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        $disk = \Mockery::mock(\Illuminate\Filesystem\FilesystemAdapter::class);
        $disk->shouldReceive('makeDirectory')->once()->andReturnTrue();
        $disk->shouldReceive('put')->twice()->andReturn(true, false);
        $disk->shouldReceive('move')->once()->andReturnFalse();
        $disk->shouldReceive('delete')->once()->andReturnTrue();
        Storage::shouldReceive('disk')->once()->with('local')->andReturn($disk);

        $thrown = null;
        try {
            app(PayloadArchiveService::class)->archive(10);
        } catch (\RuntimeException $exception) {
            $thrown = $exception;
        }

        $this->assertNotNull($thrown, '归档文件写入失败时必须抛出异常并回滚数据库。');
        $this->assertSame('归档文件写入失败', $thrown->getMessage());
        $this->assertSame(['card_no' => '***'], $payload->fresh()->request_snapshot);
        $this->assertNull($payload->fresh()->archived_at);
        $this->assertDatabaseHas('api_call_logs', ['id' => $call->id, 'details_status' => 'hot']);
    }

    public function test_expired_payloads_are_archived_idempotently_and_marked_on_call(): void
    {
        Storage::fake('local');
        $user = User::query()->create([
            'username' => 'archive_user', 'email' => 'archive@example.com',
            'password' => Hash::make('Secret123!'), 'referral_code' => 'ARCHIVE01', 'status' => 'active',
        ]);
        $product = ApiProduct::query()->create([
            'code' => 'archive.test', 'name' => '归档测试', 'version' => 'v1',
            'endpoint' => '/api/v1/archive/test', 'default_retail_price' => '0.010000',
            'billing_mode' => 'balance_only', 'status' => 'active',
        ]);
        $createdAt = now()->subDays(31);
        $call = ApiCallLog::query()->create([
            'request_id' => 'req_archive_test', 'idempotency_key' => 'archive_test',
            'user_id' => $user->id, 'product_id' => $product->id, 'customer_type' => 'retail',
            'billing_source' => 'balance', 'http_status' => 200, 'result_code' => 'OK', 'status' => 'success',
            'selling_amount' => '0.010000', 'provider_cost' => '0.001000', 'payment_fee' => 0,
            'platform_profit' => '0.009000', 'refund_amount' => 0, 'details_status' => 'hot',
            'created_at' => $createdAt, 'updated_at' => $createdAt,
        ]);
        $payload = ApiCallPayload::query()->create([
            'call_id' => $call->id, 'request_snapshot' => ['mobile' => '***'],
            'response_snapshot' => ['ok' => true], 'payload_size_bytes' => 40,
            'upstream_request_snapshot' => ['query' => ['key' => '***']],
            'upstream_http_status' => 403,
            'upstream_response_headers' => ['Content-Type' => ['application/json']],
            'upstream_response_body' => '{"error_code":403,"reason":"请求密钥KEY不正确！"}',
            'upstream_response_size_bytes' => 58,
            'upstream_response_is_json' => true,
            'created_at' => $createdAt, 'updated_at' => $createdAt,
        ]);

        $result = app(PayloadArchiveService::class)->archive(10);
        $this->assertSame(1, $result['archived']);
        $archived = $payload->fresh();
        $this->assertNull($archived->request_snapshot);
        $this->assertNotNull($archived->archived_at);
        $this->assertNotEmpty($archived->archive_path);
        $this->assertDatabaseHas('api_call_logs', ['id' => $call->id, 'details_status' => 'archived']);
        Storage::disk('local')->assertExists($archived->archive_path);
        $archiveBytes = Storage::disk('local')->size($archived->archive_path);
        $archiveContent = Storage::disk('local')->get($archived->archive_path);
        $this->assertDatabaseHas('payload_archive_batches', [
            'disk' => 'local',
            'archive_path' => $archived->archive_path,
            'payload_count' => 1,
            'storage_size_bytes' => $archiveBytes,
            'content_checksum' => hash('sha256', $archiveContent),
            'first_payload_id' => $payload->id,
            'last_payload_id' => $payload->id,
            'status' => 'completed',
        ]);
        $status = app(PayloadArchiveService::class)->status();
        $this->assertSame($archiveBytes, $status['archived_bytes']);
        $this->assertSame(1, $status['archive_batch_count']);
        $this->assertSame(0, $status['unmeasured_batch_count']);

        Storage::fake('secondary');
        config(['apizes.payload_archive_disk' => 'secondary']);
        $recordFromOriginalDisk = app(PayloadArchiveService::class)->read($archived);
        $this->assertIsArray($recordFromOriginalDisk);
        $this->assertSame(
            '{"error_code":403,"reason":"请求密钥KEY不正确！"}',
            $recordFromOriginalDisk['upstream_response_body']
        );

        $this->actingAs($user, 'sanctum')->getJson('/api/console/v1/calls/'.$call->id)
            ->assertOk()
            ->assertJsonPath('data.payload.archive_path', $archived->archive_path)
            ->assertJsonPath('data.payload.archive_line', 1)
            ->assertJsonPath('data.payload.archive_checksum', $archived->archive_checksum)
            ->assertJsonPath('data.payload.is_archived_record_available', true)
            ->assertJsonMissingPath('data.payload.upstream_http_status')
            ->assertJsonMissingPath('data.payload.upstream_response_body')
            ->assertJsonMissingPath('data.payload.upstream_request_snapshot');

        $second = app(PayloadArchiveService::class)->archive(10);
        $this->assertSame(0, $second['archived']);
    }

    public function test_archive_status_uses_batch_metadata_without_scanning_archived_payload_paths(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('payloads/latest.ndjson.gz', 'latest archive');
        DB::table('payload_archive_batches')->insert([
            [
                'batch_no' => '01ARCHIVEBATCH000000000001',
                'disk' => 'local',
                'archive_path' => 'payloads/older.ndjson.gz',
                'payload_count' => 700000,
                'original_size_bytes' => 32000000,
                'storage_size_bytes' => 8000000,
                'content_checksum' => str_repeat('a', 64),
                'first_payload_id' => 1,
                'last_payload_id' => 700000,
                'status' => 'completed',
                'completed_at' => now()->subMinute(),
                'created_at' => now()->subMinute(),
                'updated_at' => now()->subMinute(),
            ],
            [
                'batch_no' => '01ARCHIVEBATCH000000000002',
                'disk' => 'local',
                'archive_path' => 'payloads/latest.ndjson.gz',
                'payload_count' => 300000,
                'original_size_bytes' => 16000000,
                'storage_size_bytes' => 4000000,
                'content_checksum' => str_repeat('b', 64),
                'first_payload_id' => 700001,
                'last_payload_id' => 1000000,
                'status' => 'completed',
                'completed_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });
        $status = app(PayloadArchiveService::class)->status();

        $this->assertSame(1000000, $status['archived_count']);
        $this->assertSame(12000000, $status['archived_bytes']);
        $this->assertSame(48000000, $status['archived_original_bytes']);
        $this->assertSame(2, $status['archive_batch_count']);
        $this->assertSame('payloads/latest.ndjson.gz', $status['latest_archive_path']);
        $this->assertTrue($status['latest_archive_exists']);
        $this->assertFalse(collect($queries)->contains(
            fn (string $sql): bool => str_contains($sql, 'api_call_payloads')
                && (str_contains($sql, 'distinct') || str_contains($sql, 'is not null'))
        ), '归档状态不得扫描已归档详情路径或对其执行 distinct。');
    }

    public function test_archive_batch_path_lookup_has_a_dedicated_index(): void
    {
        $indexes = collect(DB::select('SHOW INDEX FROM payload_archive_batches'))
            ->pluck('Key_name')
            ->unique()
            ->values()
            ->all();

        $this->assertContains('idx_payload_archive_batches_path_status', $indexes);
    }
}
