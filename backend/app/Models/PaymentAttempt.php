<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PaymentAttempt extends BaseModel
{
    protected $hidden = [
        'pay_url',
        'notification_digest',
        'provider_summary',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:6',
            'provider_summary' => 'array',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'closed_at' => 'datetime',
            'last_queried_at' => 'datetime',
            'next_query_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function refund(): HasOne
    {
        return $this->hasOne(PaymentRefund::class);
    }
}
