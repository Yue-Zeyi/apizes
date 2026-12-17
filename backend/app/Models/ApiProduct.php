<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ApiProduct extends BaseModel
{
    public const BILLING_MODES = ['balance_only', 'package_first', 'package_only'];

    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'request_schema' => 'array', 'response_schema' => 'array',
            'request_example' => 'array', 'response_example' => 'array',
            'default_retail_price' => 'decimal:6',
            'is_featured' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ApiCategory::class, 'category_id');
    }

    public function packages(): HasMany
    {
        return $this->hasMany(ApiPackage::class, 'product_id');
    }

    public function prices(): HasMany
    {
        return $this->hasMany(ApiProductPrice::class, 'product_id');
    }

    public function providerRoutes(): HasMany
    {
        return $this->hasMany(ApiProductProvider::class, 'product_id');
    }

    public function apiCallLogs(): HasMany
    {
        return $this->hasMany(ApiCallLog::class, 'product_id');
    }
}
