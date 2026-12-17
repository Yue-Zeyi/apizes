<?php

namespace App\Services\Gateway\Adapters;

use App\Models\ApiProduct;

interface ProviderAdapter
{
    public function invoke(ApiProduct $product, object $route, array $payload): ProviderResult;
}
