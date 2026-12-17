<?php

namespace App\Models;

class PayloadArchiveBatch extends BaseModel
{
    protected function casts(): array
    {
        return [
            'payload_count' => 'integer',
            'original_size_bytes' => 'integer',
            'storage_size_bytes' => 'integer',
            'first_payload_id' => 'integer',
            'last_payload_id' => 'integer',
            'completed_at' => 'datetime',
        ];
    }
}
