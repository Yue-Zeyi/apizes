<?php

namespace App\Models;

class UserPackage extends BaseModel
{
    protected function casts(): array
    {
        return [
            'paid_amount' => 'decimal:6', 'payment_fee' => 'decimal:6',
            'unit_revenue' => 'decimal:6', 'unit_payment_fee' => 'decimal:6',
            'effective_at' => 'datetime', 'expires_at' => 'datetime',
        ];
    }

    public function assertInvariant(): void
    {
        $sum = $this->available_units + $this->reserved_units + $this->consumed_units
            + $this->expired_units + $this->refunded_units;
        if ((int) $this->total_units !== $sum) {
            throw new \LogicException('Package quota invariant violated.');
        }
    }
}

