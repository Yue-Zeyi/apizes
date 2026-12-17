<?php

namespace App\Services\Gateway\Adapters;

use App\Models\ApiProduct;
use RuntimeException;

class ProviderAdapterManager
{
    public function __construct(
        private readonly MockProviderAdapter $mock,
        private readonly GenericHttpProviderAdapter $genericHttp,
    ) {
    }

    public function invoke(ApiProduct $product, object $route, array $payload): ProviderResult
    {
        $config = is_string($route->config) ? json_decode($route->config, true) : (array) ($route->config ?? []);
        $adapter = $config['adapter'] ?? ($route->adapter ?? 'mock');
        if ($adapter === 'mock' && ! config('apizes.providers.mock_enabled', false)) {
            return ProviderResult::failed('UPSTREAM_NOT_CONFIGURED', '生产环境禁止使用 Mock 供应商', null, false);
        }

        // Route-level adapter is authoritative for legacy configurations; visual
        // routes may omit it and inherit the supplier's configured adapter.
        return match ($adapter) {
            'mock' => $this->mock->invoke($product, $route, $payload),
            'generic_http' => $this->genericHttp->invoke($product, $route, $payload),
            default => throw new RuntimeException('UPSTREAM_ADAPTER_UNSUPPORTED'),
        };
    }
}
