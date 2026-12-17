<?php

namespace App\Models;

class WalletLedger extends BaseModel
{
    public $timestamps = false;
    protected $table = 'wallet_ledger';

    protected function casts(): array
    {
        return ['amount' => 'decimal:6', 'balance_before' => 'decimal:6', 'balance_after' => 'decimal:6'];
    }
}
