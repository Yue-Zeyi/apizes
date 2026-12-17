<?php

namespace App\Models;

class ProviderCredential extends BaseModel
{
    protected $hidden = ['credentials_encrypted'];

    protected function casts(): array
    {
        return [
            'credentials_encrypted' => 'array',
            'last_checked_at' => 'datetime',
        ];
    }
}
