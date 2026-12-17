<?php

namespace App\Services\Gateway;

use App\Models\ApiProduct;
use App\Models\Provider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ProviderRoutingService
{
    public function routes(ApiProduct $product): array
    {
        return DB::table('api_product_providers as routes')
            ->join('providers', 'providers.id', '=', 'routes.provider_id')
            ->where('routes.product_id', $product->id)->where('routes.status', 'active')->where('providers.status', 'active')
            ->orderBy('routes.priority')->orderBy('routes.id')
            ->select(
                'routes.*',
                'providers.code as provider_code',
                'providers.adapter',
                'providers.base_url',
                'providers.default_headers',
                'providers.default_content_type',
                'providers.timeout_ms as default_timeout_ms',
                'providers.health_status'
            )
            ->get()->all();
    }

    public function isOpen(int $providerId): bool
    {
        $openKey = $this->openKey($providerId);
        $persistedUnhealthy = Provider::query()->whereKey($providerId)->value('health_status') === 'unhealthy';
        if (! Cache::has($openKey) && ! $persistedUnhealthy) {
            return false;
        }

        // A single request becomes the half-open probe while the rest wait for
        // the result, preventing a recovery storm after the TTL expires.
        return ! Cache::add($openKey.':probe', 1, 5);
    }

    public function recordSuccess(int $providerId): void
    {
        Cache::forget($this->failureKey($providerId));
        Cache::forget($this->openKey($providerId));
        Cache::forget($this->openKey($providerId).':probe');
        Provider::query()->whereKey($providerId)->where('health_status', '!=', 'healthy')->update(['health_status' => 'healthy']);
    }

    public function recordFailure(int $providerId): void
    {
        $failureKey = $this->failureKey($providerId);
        $count = (int) Cache::increment($failureKey);
        Cache::put($failureKey, $count, config('apizes.circuit.failure_window_seconds', 60));
        if ($count >= config('apizes.circuit.failure_threshold', 3)) {
            Cache::put($this->openKey($providerId), 1, config('apizes.circuit.open_seconds', 60));
            Cache::forget($this->openKey($providerId).':probe');
            Provider::query()->whereKey($providerId)->update(['health_status' => 'unhealthy']);
        }
    }

    private function failureKey(int $providerId): string
    {
        return 'apizes:circuit:provider:'.$providerId.':failures';
    }

    private function openKey(int $providerId): string
    {
        return 'apizes:circuit:provider:'.$providerId.':open';
    }
}
