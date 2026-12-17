<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApiProductProvider extends BaseModel
{
    protected function casts(): array
    {
        return ['cost_price' => 'decimal:6', 'config' => 'array'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(ApiProduct::class, 'product_id');
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class, 'provider_id');
    }

    public function credential(): BelongsTo
    {
        return $this->belongsTo(ProviderCredential::class, 'credential_id');
    }
}
