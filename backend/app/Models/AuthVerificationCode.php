<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuthVerificationCode extends Model
{
    protected $table = 'auth_verification_codes';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'attempts' => 'integer',
        ];
    }
}

