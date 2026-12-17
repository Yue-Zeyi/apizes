<?php

namespace App\Models;

class Wallet extends BaseModel
{
    protected function casts(): array
    {
        return ['balance' => 'decimal:6', 'frozen_balance' => 'decimal:6'];
    }
}

