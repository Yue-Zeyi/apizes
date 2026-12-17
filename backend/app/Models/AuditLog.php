<?php

namespace App\Models;

class AuditLog extends BaseModel
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['before_snapshot' => 'array', 'after_snapshot' => 'array', 'created_at' => 'datetime'];
    }
}

