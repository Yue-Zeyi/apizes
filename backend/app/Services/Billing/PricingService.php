<?php

namespace App\Services\Billing;

use App\Models\ApiProduct;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PricingService
{
    /**
     * Resolve a single immutable customer price snapshot for a call.
     * Channel pricing falls back to the current retail price when no active
     * channel price is configured.
     */
    public function resolve(ApiProduct $product, User $user): array
    {
        $customerType = $user->roles()->where('code', 'channel')->exists() ? 'channel' : 'retail';
        $now = now();
        $price = DB::table('api_product_prices')
            ->where('product_id', $product->id)
            ->where('customer_type', $customerType)
            ->where('status', 'active')
            ->where('effective_from', '<=', $now)
            ->where(fn ($query) => $query->whereNull('effective_to')->orWhere('effective_to', '>', $now))
            ->orderByDesc('effective_from')->orderByDesc('id')->value('unit_price');

        if ($price === null && $customerType !== 'retail') {
            $price = DB::table('api_product_prices')
                ->where('product_id', $product->id)
                ->where('customer_type', 'retail')
                ->where('status', 'active')
                ->where('effective_from', '<=', $now)
                ->where(fn ($query) => $query->whereNull('effective_to')->orWhere('effective_to', '>', $now))
                ->orderByDesc('effective_from')->orderByDesc('id')->value('unit_price');
        }

        return [
            'customer_type' => $customerType,
            'unit_price' => bcadd((string) ($price ?? $product->default_retail_price), '0', 6),
        ];
    }
}
