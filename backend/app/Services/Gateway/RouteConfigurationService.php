<?php

namespace App\Services\Gateway;

use App\Models\Provider;
use App\Support\ProviderUrlSafety;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class RouteConfigurationService
{
    private const VISUAL_KEYS = [
        'upstream_method', 'upstream_path', 'response_mode', 'request_mappings', 'credential_mappings', 'response_mappings',
        'content_type', 'success_rule', 'billable_rule', 'provider_order_path', 'business_code_path', 'message_path',
    ];

    public function normalize(array $config, bool $requireVisualFields = false): array
    {
        $isVisualConfig = $requireVisualFields || Arr::hasAny($config, self::VISUAL_KEYS);
        if (! $isVisualConfig) {
            return $config;
        }

        $validated = Validator::make($config, [
            'upstream_method' => ['required', 'in:GET,POST,PUT,PATCH,DELETE'],
            'upstream_path' => ['required', 'string', 'max:500', 'starts_with:/'],
            'response_mode' => ['required', 'in:raw,mapped'],
            'content_type' => ['sometimes', 'nullable', 'in:application/json,application/x-www-form-urlencoded,multipart/form-data,query'],
            'request_mappings' => ['nullable', 'array', 'max:100'],
            'request_mappings.*.source' => ['required', 'string', 'max:255'],
            'request_mappings.*.target' => ['required', 'string', 'max:255'],
            'request_mappings.*.location' => ['required', 'in:query,body,header'],
            'request_mappings.*.default_value' => ['nullable'],
            'credential_mappings' => ['nullable', 'array', 'max:50'],
            'credential_mappings.*.credential_key' => ['required', 'string', 'max:255'],
            'credential_mappings.*.target' => ['required', 'string', 'max:255'],
            'credential_mappings.*.location' => ['required', 'in:query,body,header'],
            'response_mappings' => ['nullable', 'array', 'max:100'],
            'response_mappings.*.source_path' => ['required', 'string', 'max:255'],
            'response_mappings.*.target' => ['required', 'string', 'max:255'],
            'success_rule' => ['required', 'string', 'max:500'],
            'billable_rule' => ['nullable', 'string', 'max:500'],
            'provider_order_path' => ['nullable', 'string', 'max:255'],
            'business_code_path' => ['nullable', 'string', 'max:255'],
            'message_path' => ['nullable', 'string', 'max:255'],
        ], [], [
            'upstream_method' => '上游请求方法',
            'upstream_path' => '上游路径',
            'response_mode' => '响应模式',
        ])->validate();

        $normalized = array_merge($config, [
            'upstream_method' => strtoupper($validated['upstream_method']),
            'upstream_path' => '/'.ltrim($validated['upstream_path'], '/'),
            'response_mode' => $validated['response_mode'],
            'content_type' => $validated['content_type'] ?? null,
            'request_mappings' => array_values($validated['request_mappings'] ?? []),
            'credential_mappings' => array_values($validated['credential_mappings'] ?? []),
            'response_mappings' => array_values($validated['response_mappings'] ?? []),
            'success_rule' => trim($validated['success_rule']),
            'billable_rule' => isset($validated['billable_rule']) ? trim($validated['billable_rule']) : null,
            'provider_order_path' => $validated['provider_order_path'] ?? null,
            'business_code_path' => $validated['business_code_path'] ?? null,
            'message_path' => $validated['message_path'] ?? null,
        ]);

        foreach ($normalized['request_mappings'] as $index => $mapping) {
            $target = (string) ($mapping['target'] ?? '');
            $source = (string) ($mapping['source'] ?? '');
            if (($mapping['location'] ?? null) === 'header'
                && preg_match('/^(authorization|proxy-authorization|cookie|set-cookie|x-api-key|api-key)$/i', $target)
                && ! str_starts_with($source, 'credential.')) {
                throw ValidationException::withMessages([
                    "config.request_mappings.{$index}.target" => ['密钥型请求头只能从加密凭证映射'],
                ]);
            }
        }

        foreach ($normalized['credential_mappings'] as $index => $mapping) {
            $normalized['credential_mappings'][$index]['credential_key'] = ltrim((string) $mapping['credential_key'], '.');
            if ($normalized['credential_mappings'][$index]['credential_key'] === '') {
                throw ValidationException::withMessages([
                    "config.credential_mappings.{$index}.credential_key" => ['凭证字段不能为空'],
                ]);
            }
        }

        // Keep compatibility with the existing generic HTTP adapter while the visual keys remain authoritative.
        $normalized['method'] = $normalized['upstream_method'];
        $normalized['path'] = $normalized['upstream_path'];
        if ($parsedRule = $this->parseEqualityRule($normalized['success_rule'])) {
            $normalized['response_code_field'] = $parsedRule['path'];
            $normalized['response_success_value'] = $parsedRule['value'];
        }
        if ($normalized['message_path']) {
            $normalized['response_message_field'] = $normalized['message_path'];
        }
        if ($normalized['provider_order_path']) {
            $normalized['provider_request_id_field'] = $normalized['provider_order_path'];
        }

        return $normalized;
    }

    public function preview(Provider $provider, array $config, array $sampleRequest): array
    {
        if (($message = ProviderUrlSafety::validate($provider->base_url)) !== null) {
            throw ValidationException::withMessages(['provider_id' => [$message]]);
        }
        $normalized = $this->normalize($config, true);
        $method = $normalized['upstream_method'];
        $contentType = strtolower((string) ($normalized['content_type'] ?? $provider->default_content_type ?? 'application/json'));
        $headers = is_array($provider->default_headers ?? null) ? $provider->default_headers : [];
        if ($contentType !== 'query' && $contentType !== 'multipart/form-data') {
            $headers['Content-Type'] = $contentType;
        }
        $preview = [
            'method' => $method,
            'url' => rtrim((string) $provider->base_url, '/').$normalized['upstream_path'],
            'content_type' => $contentType,
            'headers' => $headers,
            'query' => [],
            'body' => [],
        ];

        foreach ($normalized['request_mappings'] as $mapping) {
            $value = $this->mappingValue($mapping, $sampleRequest);
            $location = $mapping['location'];
            $preview[$location === 'header' ? 'headers' : $location][$mapping['target']] = $value;
        }
        foreach ($normalized['credential_mappings'] as $mapping) {
            $value = '<credential:'.ltrim((string) $mapping['credential_key'], '.').'>';
            $location = $mapping['location'];
            $preview[$location === 'header' ? 'headers' : $location][$mapping['target']] = $value;
        }

        // Keep the preview identical to the transport behavior: query
        // protocols and GET/HEAD requests carry all mapped values in URL
        // parameters, even when an editor row used the default Body location.
        if (($contentType === 'query' || in_array($method, ['GET', 'HEAD'], true)) && $preview['body'] !== []) {
            $preview['query'] = array_replace_recursive($preview['query'], $preview['body']);
            $preview['body'] = [];
        }

        return $this->mask($preview);
    }

    private function mappingValue(array $mapping, array $sampleRequest): mixed
    {
        if (str_starts_with($mapping['source'], 'credential.')) {
            return '<credential:'.substr($mapping['source'], strlen('credential.')).'>';
        }

        return data_get($sampleRequest, $mapping['source'], $mapping['default_value'] ?? null);
    }

    private function parseEqualityRule(string $rule): ?array
    {
        if (! preg_match('/^([A-Za-z0-9_.-]+)\s*=\s*(.+)$/', trim($rule), $matches)) {
            return null;
        }

        return ['path' => $matches[1], 'value' => trim($matches[2])];
    }

    private function mask(mixed $value, ?string $key = null): mixed
    {
        if ($key !== null && preg_match('/authorization|cookie|password|secret|token|api[-_]?key|card[-_]?(?:no|number)|id[-_]?(?:no|number)|idcard/i', $key)) {
            return '***';
        }
        if (! is_array($value)) {
            return $value;
        }

        $masked = [];
        foreach ($value as $childKey => $childValue) {
            $masked[$childKey] = $this->mask($childValue, (string) $childKey);
        }

        return $masked;
    }
}
