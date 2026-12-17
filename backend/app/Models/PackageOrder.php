<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasOne;

class PackageOrder extends BaseModel
{
    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:6',
            'total_amount' => 'decimal:6',
            'payment_fee' => 'decimal:6',
            'paid_at' => 'datetime',
            'refunded_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function paymentAttempt(): HasOne
    {
        return $this->hasOne(PaymentAttempt::class, 'business_order_id')
            ->where('business_type', 'package');
    }
}
