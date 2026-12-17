<?php

namespace App\Console\Commands;

use App\Services\Operations\PayloadArchiveService;
use Illuminate\Console\Command;

class ArchiveCallPayloads extends Command
{
    protected $signature = 'apizes:archive-payloads {--limit= : Maximum payload rows to archive}';
    protected $description = 'Archive expired API request and response payloads into gzip NDJSON';

    public function handle(PayloadArchiveService $archive): int
    {
        $limit = $this->option('limit') !== null ? (int) $this->option('limit') : null;
        $result = $archive->archive($limit);
        $this->info('Archived '.$result['archived'].' payloads into '.count($result['files']).' file(s).');
        return self::SUCCESS;
    }
}
