<?php

namespace App\Models;

class Provider extends BaseModel
{
    protected function casts(): array
    {
        return ['default_headers' => 'array'];
    }
}
