<?php

namespace App\Services\Gateway\Adapters;

use App\Models\ApiProduct;
use Illuminate\Support\Str;

class MockProviderAdapter implements ProviderAdapter
{
    public function invoke(ApiProduct $product, object $route, array $payload): ProviderResult
    {
        $config = is_string($route->config) ? json_decode($route->config, true) : (array) ($route->config ?? []);
        $mappedPayload = $this->mapRequest($payload, $config);
        $providerRequestId = 'mock_'.Str::ulid();
        if (($payload['scenario'] ?? $mappedPayload['scenario'] ?? null) === 'timeout') {
            return ProviderResult::unknown('Mock upstream result is unknown after timeout.', $providerRequestId);
        }
        if (($payload['scenario'] ?? $mappedPayload['scenario'] ?? null) === 'business_error') {
            return ProviderResult::failed('UPSTREAM_BUSINESS_ERROR', 'Mock upstream returned an explicit business failure.', $providerRequestId);
        }

        $upstreamData = $product->code === 'logistics.query'
            ? [
                'tracking_no' => $mappedPayload['tracking_no'] ?? $mappedPayload['tracking_number'] ?? '',
                'carrier_code' => $mappedPayload['carrier_code'] ?? null,
                'status' => 'in_transit',
                'traces' => [['time' => now()->toDateTimeString(), 'description' => '快件已进入运输环节']],
            ]
            : ($product->code === 'identity.verify'
                ? ['verified' => true, 'result_code' => 'MATCH', 'risk_level' => 'low']
                : ($product->code === 'ai.extract'
                    ? ['result' => ['text_length' => mb_strlen((string) ($mappedPayload['text'] ?? ''))], 'confidence' => 0.96, 'usage_tokens' => 128]
                    : ['verified' => true, 'result' => 'success']));

        $responseBody = [
            'code' => 200,
            'message' => 'success',
            'request_id' => $providerRequestId,
            'data' => $upstreamData,
        ];
        if (! empty($config['success_rule']) && ! $this->ruleMatches((string) $config['success_rule'], $responseBody)) {
            return ProviderResult::failed(
                'UPSTREAM_BUSINESS_ERROR',
                'Mock upstream returned an explicit business failure.',
                $providerRequestId,
            );
        }
        $billable = empty($config['billable_rule']) || $this->ruleMatches((string) $config['billable_rule'], $responseBody);
        $data = $this->responseData($config, $responseBody);

        return ProviderResult::success(is_array($data) ? $data : ['result' => $data], $providerRequestId, null, $billable);
    }

    private function mapRequest(array $payload, array $config): array
    {
        $mapped = $payload;
        foreach (($config['request_mappings'] ?? []) as $mapping) {
            if (! is_array($mapping) || empty($mapping['source']) || empty($mapping['target'])) {
                continue;
            }
            $source = (string) $mapping['source'];
            if (str_starts_with($source, 'credential.')) {
                continue;
            }
            $value = data_get($payload, $source);
            if ($value === null && array_key_exists('default_value', $mapping)) {
                $value = $mapping['default_value'];
            }
            if ($value !== null) {
                data_set($mapped, (string) $mapping['target'], $value);
            }
        }

        return $mapped;
    }

    private function responseData(array $config, array $responseBody): mixed
    {
        if (($config['response_mode'] ?? null) === 'mapped' && ! empty($config['response_mappings'])) {
            $mapped = [];
            foreach ($config['response_mappings'] as $mapping) {
                if (! is_array($mapping) || empty($mapping['source_path']) || empty($mapping['target'])) {
                    continue;
                }
                $value = data_get($responseBody, $mapping['source_path']);
                if ($value !== null) {
                    data_set($mapped, $mapping['target'], $value);
                }
            }
            return $mapped;
        }

        return data_get($responseBody, $config['response_data_field'] ?? 'data', $responseBody);
    }

    private function ruleMatches(string $rule, array $body): bool
    {
        $rule = trim($rule);
        if (preg_match('/^([A-Za-z0-9_.\-]+)\s+in\s*\(([^)]*)\)$/i', $rule, $matches)) {
            $actual = data_get($body, $matches[1]);
            return $actual !== null && in_array((string) $actual, array_map(fn (string $value) => trim($value, " \\\"'"), explode(',', $matches[2])), true);
        }
        if (! preg_match('/^([A-Za-z0-9_.\-]+)\s*(=|==|!=)\s*(.+)$/', $rule, $matches)) {
            return false;
        }
        $actual = data_get($body, $matches[1]);
        $expected = trim($matches[3], " \\\"'");
        $matched = is_bool($actual)
            ? $actual === filter_var($expected, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
            : is_scalar($actual) && (string) $actual === $expected;

        return $matches[2] === '!=' ? ! $matched : $matched;
    }
}
