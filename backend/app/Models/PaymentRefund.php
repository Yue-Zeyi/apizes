<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentRefund extends BaseModel
{
    protected $hidden = [
        'notification_digest',
        'provider_summary',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:6',
            'wallet_reserved' => 'boolean',
            'provider_summary' => 'array',
            'requested_at' => 'datetime',
            'succeeded_at' => 'datetime',
            'failed_at' => 'datetime',
            'last_queried_at' => 'datetime',
            'next_query_at' => 'datetime',
        ];
    }

    public function paymentAttempt(): BelongsTo
    {
        return $this->belongsTo(PaymentAttempt::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'operator_user_id');
    }
}
