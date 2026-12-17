<?php

namespace App\Models;

class CommissionLedger extends BaseModel
{
    protected $table = 'commission_ledger';

    protected function casts(): array
    {
        return ['base_amount' => 'decimal:6', 'rate' => 'decimal:6', 'amount' => 'decimal:6', 'available_at' => 'datetime'];
    }
}

