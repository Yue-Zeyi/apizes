<?php

namespace App\Services\Operations;

use App\Models\ApiCallPayload;
use App\Models\PayloadArchiveBatch;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class PayloadArchiveService
{
    /**
     * Load one archived NDJSON record on demand. Archived payloads stay out of
     * the hot table but remain available to authorized detail endpoints.
     */
    public function read(ApiCallPayload $payload): ?array
    {
        if (! $payload->archived_at || ! $payload->archive_path || ! $payload->archive_line) {
            return null;
        }
        $diskName = PayloadArchiveBatch::query()
            ->where('archive_path', $payload->archive_path)
            ->where('status', 'completed')
            ->latest('completed_at')
            ->value('disk') ?: (string) config('apizes.payload_archive_disk', 'local');
        $disk = Storage::disk($diskName);
        try {
            if (! $disk->exists($payload->archive_path)) {
                return null;
            }
            $content = $disk->get($payload->archive_path);
            $decoded = @gzdecode($content);
            if ($decoded === false) {
                return null;
            }
            $lines = preg_split('/\R/', trim($decoded));
            $line = $lines[((int) $payload->archive_line) - 1] ?? null;
            if (! is_string($line) || $line === '' || ! hash_equals((string) $payload->archive_checksum, hash('sha256', $line))) {
                return null;
            }
            $record = json_decode($line, true);
            return is_array($record) && (int) ($record['call_id'] ?? 0) === (int) $payload->call_id ? $record : null;
        } catch (Throwable) {
            return null;
        }
    }

    public function archive(?int $limit = null): array
    {
        $limit ??= (int) config('apizes.payload_archive_batch_size', 500);
        $limit = min(max($limit, 1), 5000);
        $cutoff = now()->subDays((int) config('apizes.payload_retention_days', 30));
        $diskName = (string) config('apizes.payload_archive_disk', 'local');
        $disk = Storage::disk($diskName);
        $writtenFiles = [];
        // Keep row selection, archive writing and state transition in one
        // transaction. The row lock prevents two scheduler workers from
        // archiving the same payload into different files concurrently.
        try {
            $result = DB::transaction(function () use ($cutoff, $disk, $diskName, $limit, &$writtenFiles): array {
                $payloads = ApiCallPayload::query()
                    ->whereNull('archived_at')
                    ->where('created_at', '<', $cutoff)
                    ->orderBy('created_at')->orderBy('id')
                    ->limit($limit)
                    ->lockForUpdate()
                    ->get();
                if ($payloads->isEmpty()) {
                    return ['archived' => 0, 'bytes' => 0, 'files' => []];
                }

                $grouped = $payloads->groupBy(fn (ApiCallPayload $payload) => $payload->created_at->toDateString());
                $files = [];
                $updates = [];
                foreach ($grouped as $date => $rows) {
                    $prefix = trim((string) config('apizes.storage.prefix', ''), '/');
                    $batchNo = (string) Str::ulid();
                    $relative = ($prefix !== '' ? $prefix.'/' : '').'payloads/'.str_replace('-', '/', $date).'/batch-'.$batchNo.'.ndjson.gz';
                    $lines = [];
                    foreach ($rows as $payload) {
                        $line = json_encode([
                            'call_id' => $payload->call_id,
                            'created_at' => $payload->created_at?->toIso8601String(),
                            'payload_size_bytes' => $payload->payload_size_bytes,
                            'request_snapshot' => $payload->request_snapshot,
                            'response_snapshot' => $payload->response_snapshot,
                            'upstream_request_snapshot' => $payload->upstream_request_snapshot,
                            'upstream_http_status' => $payload->upstream_http_status,
                            'upstream_response_headers' => $payload->upstream_response_headers,
                            'upstream_response_body' => $payload->upstream_response_body,
                            'upstream_response_size_bytes' => $payload->upstream_response_size_bytes,
                            'upstream_response_is_json' => $payload->upstream_response_is_json,
                            'upstream_transport_error' => $payload->upstream_transport_error,
                        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
                        $lines[] = $line;
                        $updates[$payload->id] = [
                            'path' => $relative,
                            'line' => count($lines),
                            'checksum' => hash('sha256', $line),
                            'call_id' => $payload->call_id,
                        ];
                    }
                    $originalContent = implode("\n", $lines)."\n";
                    $content = gzencode($originalContent, 9);
                    if ($content === false) {
                        throw new \RuntimeException('归档内容压缩失败');
                    }
                    $this->writeAtomically($disk, $relative, $content);
                    $writtenFiles[] = $relative;
                    $file = [
                        'batch_no' => $batchNo,
                        'disk' => $diskName,
                        'path' => $relative,
                        'bytes' => strlen($content),
                        'original_bytes' => strlen($originalContent),
                        'checksum' => hash('sha256', $content),
                        'count' => count($lines),
                        'first_payload_id' => (int) $rows->min('id'),
                        'last_payload_id' => (int) $rows->max('id'),
                    ];
                    $files[] = $file;

                    PayloadArchiveBatch::query()->create([
                        'batch_no' => $file['batch_no'],
                        'disk' => $file['disk'],
                        'archive_path' => $file['path'],
                        'payload_count' => $file['count'],
                        'original_size_bytes' => $file['original_bytes'],
                        'storage_size_bytes' => $file['bytes'],
                        'content_checksum' => $file['checksum'],
                        'first_payload_id' => $file['first_payload_id'],
                        'last_payload_id' => $file['last_payload_id'],
                        'status' => 'completed',
                        'completed_at' => now(),
                    ]);
                }

                foreach ($updates as $id => $update) {
                    $payload = $payloads->firstWhere('id', $id);
                    $payload->forceFill([
                        'request_snapshot' => null,
                        'response_snapshot' => null,
                        'upstream_request_snapshot' => null,
                        'upstream_response_headers' => null,
                        'upstream_response_body' => null,
                        'upstream_response_size_bytes' => null,
                        'upstream_response_is_json' => null,
                        'upstream_transport_error' => null,
                        'archived_at' => now(),
                        'archive_path' => $update['path'],
                        'archive_line' => $update['line'],
                        'archive_checksum' => $update['checksum'],
                    ])->save();
                    DB::table('api_call_logs')->where('id', $update['call_id'])->update([
                        'details_status' => 'archived',
                        'updated_at' => now(),
                    ]);
                }

                return [
                    'archived' => count($updates),
                    'bytes' => array_sum(array_column($files, 'bytes')),
                    'files' => $files,
                ];
            }, 3);
        } catch (Throwable $exception) {
            foreach ($writtenFiles as $path) {
                try {
                    $disk->delete($path);
                } catch (Throwable) {
                    // A later orphan sweep can remove a file when its storage
                    // provider is temporarily unavailable during rollback.
                }
            }
            throw $exception;
        }

        if ($result['archived'] > 0) {
            Cache::forget('apizes:payload-archive:status');
        }
        return $result;
    }

    public function status(): array
    {
        return Cache::remember('apizes:payload-archive:status', now()->addSeconds(15), function (): array {
            $hot = ApiCallPayload::query()->whereNull('archived_at');
            $batches = PayloadArchiveBatch::query()->where('status', 'completed');
            $summary = $batches->clone()->selectRaw(
                'COUNT(*) AS batch_count, COALESCE(SUM(payload_count), 0) AS payload_count, '
                .'COALESCE(SUM(storage_size_bytes), 0) AS storage_size_bytes, '
                .'COALESCE(SUM(original_size_bytes), 0) AS original_size_bytes, '
                .'SUM(CASE WHEN storage_size_bytes IS NULL THEN 1 ELSE 0 END) AS unmeasured_batch_count'
            )->first();
            $latest = $batches->clone()->orderByDesc('completed_at')->orderByDesc('id')->first();
            $latestArchiveExists = false;
            if ($latest?->archive_path) {
                try {
                    $latestArchiveExists = Storage::disk($latest->disk)->exists($latest->archive_path);
                } catch (Throwable) {
                    $latestArchiveExists = false;
                }
            }
            return [
                'hot_count' => (int) $hot->count(),
                'archived_count' => (int) ($summary?->payload_count ?? 0),
                'archived_bytes' => (int) ($summary?->storage_size_bytes ?? 0),
                'archived_original_bytes' => (int) ($summary?->original_size_bytes ?? 0),
                'archive_batch_count' => (int) ($summary?->batch_count ?? 0),
                'unmeasured_batch_count' => (int) ($summary?->unmeasured_batch_count ?? 0),
                'oldest_hot_at' => $hot->min('created_at'),
                'latest_archive_at' => $latest?->completed_at,
                'latest_archive_path' => $latest?->archive_path,
                'latest_archive_disk' => $latest?->disk,
                'retention_days' => (int) config('apizes.payload_retention_days', 30),
                'disk' => (string) config('apizes.payload_archive_disk', 'local'),
                'latest_archive_exists' => $latestArchiveExists,
            ];
        });
    }

    private function writeAtomically($disk, string $relative, string $content): void
    {
        $directory = dirname($relative);
        if (! $disk->makeDirectory($directory)) {
            throw new \RuntimeException('归档目录创建失败');
        }
        $temporary = $relative.'.tmp.'.Str::random(12);
        if (! $disk->put($temporary, $content)) {
            throw new \RuntimeException('归档文件写入失败');
        }

        $moved = false;
        try {
            // Filesystem adapters implement move for both local and remote
            // disks. Local disks retain an atomic rename; object storage may
            // copy then delete, which avoids relying on path()/rename().
            $moved = (bool) $disk->move($temporary, $relative);
        } catch (Throwable) {
            $moved = false;
        }

        if (! $moved) {
            if (! $disk->put($relative, $content)) {
                $disk->delete($temporary);
                throw new \RuntimeException('归档文件写入失败');
            }
            $disk->delete($temporary);
        }
    }
}
