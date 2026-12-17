<?php

namespace App\Models;

class PayoutRequest extends BaseModel
{
    protected function casts(): array
    {
        return ['amount' => 'decimal:6', 'fee' => 'decimal:6', 'reviewed_at' => 'datetime', 'paid_at' => 'datetime'];
    }
}

