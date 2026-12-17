<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApiCallLog extends BaseModel
{
    protected function casts(): array
    {
        return [
            'selling_amount' => 'decimal:6', 'provider_cost' => 'decimal:6',
            'payment_fee' => 'decimal:6', 'platform_profit' => 'decimal:6', 'refund_amount' => 'decimal:6',
        ];
    }

    public function payload(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(ApiCallPayload::class, 'call_id');
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }
}
