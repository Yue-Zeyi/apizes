<?php

namespace App\Models;

class SystemSetting extends BaseModel
{
    protected function casts(): array
    {
        return [
            'options' => 'array',
            'is_sensitive' => 'boolean',
            'is_public' => 'boolean',
            'is_system' => 'boolean',
            'editable' => 'boolean',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }
}
