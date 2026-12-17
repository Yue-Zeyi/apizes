<?php

namespace App\Models;

class ApiProductPrice extends BaseModel
{
    protected function casts(): array
    {
        return ['unit_price' => 'decimal:6', 'effective_from' => 'datetime', 'effective_to' => 'datetime'];
    }
}

