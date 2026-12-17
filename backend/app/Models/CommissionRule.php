<?php

namespace App\Models;

class CommissionRule extends BaseModel
{
    protected function casts(): array
    {
        return ['rate' => 'decimal:6', 'min_amount' => 'decimal:6', 'effective_from' => 'datetime', 'effective_to' => 'datetime'];
    }
}

