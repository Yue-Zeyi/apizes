<?php

namespace App\Models;

class PackageQuotaLedger extends BaseModel
{
    public $timestamps = false;
    protected $table = 'package_quota_ledger';

    protected function casts(): array
    {
        return ['allocated_revenue' => 'decimal:6', 'allocated_payment_fee' => 'decimal:6'];
    }
}
