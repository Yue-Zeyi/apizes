<?php

namespace App\Http\Resources;

use App\Models\ApiPackage;
use App\Models\ApiProductPrice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MarketProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $customerType = $request->user()?->roles?->contains('code', 'channel') ? 'channel' : 'retail';
        $price = $this->currentPrice($customerType);
        $packages = $this->whenLoaded('packages');
        $packageCollection = $packages instanceof \Illuminate\Support\Collection ? $packages : collect();
        $lowestPackageUnitPrice = $packageCollection
            ->filter(fn (ApiPackage $package) => $package->total_units > 0)
            ->map(fn (ApiPackage $package) => bcdiv((string) $package->sale_price, (string) $package->total_units, 6))
            ->sort(fn (string $left, string $right) => bccomp($left, $right, 6))
            ->first();

        $data = [
            'id' => $this->id,
            'category_id' => $this->category_id,
            'code' => $this->code,
            'name' => $this->name,
            'version' => $this->version,
            'endpoint' => $this->endpoint,
            'http_method' => $this->http_method,
            'request_content_type' => $this->request_content_type,
            'short_description' => $this->short_description,
            'description' => $this->description,
            'tags' => $this->tags ?? [],
            'default_retail_price' => (string) $this->default_retail_price,
            'billing_mode' => $this->billing_mode,
            'is_featured' => (bool) $this->is_featured,
            'sort_order' => (int) $this->sort_order,
            'status' => $this->status,
            'calls_count' => (int) ($this->getAttribute('api_call_logs_count') ?? 0),
            'category' => $this->whenLoaded('category', fn () => $this->category ? [
                'id' => $this->category->id,
                'code' => $this->category->code,
                'name' => $this->category->name,
                'description' => $this->category->description,
                'icon' => $this->category->icon,
                'color' => $this->category->color,
            ] : null),
            'pricing_summary' => [
                'customer_type' => $customerType,
                'retail_unit_price' => $price,
                'lowest_package_unit_price' => $lowestPackageUnitPrice,
                'active_package_count' => $packageCollection->count(),
            ],
        ];

        if ($request->route('product')) {
            $data += [
                'usage_guide' => $this->usage_guide,
                'request_schema' => $this->request_schema ?? (object) [],
                'response_schema' => $this->response_schema ?? (object) [],
                'request_example' => $this->request_example ?? (object) [],
                'response_example' => $this->response_example ?? (object) [],
                'prices' => $this->whenLoaded('prices', fn () => $this->prices->map(fn (ApiProductPrice $item) => [
                    'id' => $item->id,
                    'customer_type' => $item->customer_type,
                    'unit_price' => (string) $item->unit_price,
                    'effective_from' => $item->effective_from?->toIso8601String(),
                    'effective_to' => $item->effective_to?->toIso8601String(),
                    'status' => $item->status,
                ])->values()),
                'packages' => $this->whenLoaded('packages', fn () => $this->packages->map(fn (ApiPackage $package) => [
                    'id' => $package->id,
                    'code' => $package->code,
                    'name' => $package->name,
                    'description' => $package->description,
                    'sale_price' => (string) $package->sale_price,
                    'total_units' => (int) $package->total_units,
                    'validity_days' => (int) $package->validity_days,
                    'badge' => $package->badge,
                    'is_recommended' => (bool) $package->is_recommended,
                    'sort_order' => (int) $package->sort_order,
                    'unit_price' => bcdiv((string) $package->sale_price, (string) $package->total_units, 6),
                    'status' => $package->status,
                ])->values()),
            ];
        }

        return $data;
    }

    private function currentPrice(string $customerType): string
    {
        if (! $this->relationLoaded('prices')) {
            return (string) $this->default_retail_price;
        }

        $price = $this->prices->firstWhere('customer_type', $customerType)
            ?? $this->prices->firstWhere('customer_type', 'retail');

        return (string) ($price?->unit_price ?? $this->default_retail_price);
    }
}
