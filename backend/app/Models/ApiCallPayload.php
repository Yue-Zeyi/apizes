<?php

namespace App\Models;

class ApiCallPayload extends BaseModel
{
    protected function casts(): array
    {
        return [
            'request_snapshot' => 'array',
            'response_snapshot' => 'array',
            'upstream_request_snapshot' => 'array',
            'upstream_http_status' => 'integer',
            'upstream_response_headers' => 'array',
            'upstream_response_size_bytes' => 'integer',
            'upstream_response_is_json' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }
}
