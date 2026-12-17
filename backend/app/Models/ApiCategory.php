<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class ApiCategory extends BaseModel
{
    public function products(): HasMany
    {
        return $this->hasMany(ApiProduct::class, 'category_id');
    }
}
