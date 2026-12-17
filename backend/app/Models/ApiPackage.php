<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApiPackage extends BaseModel
{
    protected function casts(): array
    {
        return ['sale_price' => 'decimal:6', 'is_recommended' => 'boolean'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(ApiProduct::class, 'product_id');
    }
}
