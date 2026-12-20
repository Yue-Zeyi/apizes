<?php

namespace App\Services\Gateway\Adapters;

use App\Models\ApiProduct;
use App\Models\ProviderCredential;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use App\Support\ProviderUrlSafety;
use RuntimeException;
use Throwable;

class GenericHttpProviderAdapter implements ProviderAdapter
{
    public function invoke(ApiProduct $product, object $route, array $payload): ProviderResult
    {
        if (($message = ProviderUrlSafety::validate($route->base_url ?? null)) !== null) {
            return ProviderResult::failed('UPSTREAM_URL_INVALID', $message, null, false);
        }
        $config = is_string($route->config) ? json_decode($route->config, true) : (array) ($route->config ?? []);
        $url = rtrim((string) $route->base_url, '/').'/'.ltrim((string) ($config['upstream_path'] ?? $config['path'] ?? $product->endpoint), '/');
        $method = strtoupper((string) ($config['upstream_method'] ?? $config['method'] ?? 'POST'));
        $credentialValues = [];
        try {
            $credentialValues = $this->credentialValues($route);
        } catch (Throwable $exception) {
            return ProviderResult::failed('UPSTREAM_CREDENTIAL_INVALID', '供应商凭证不可用', null, false);
        }
        foreach ($this->requestMappings($config) as $mapping) {
            if (is_array($mapping) && str_starts_with((string) ($mapping['source'] ?? ''), 'credential.')
                && data_get($credentialValues, substr((string) $mapping['source'], strlen('credential.'))) === null) {
                return ProviderResult::failed('UPSTREAM_CREDENTIAL_INVALID', '供应商凭证字段缺失', null, false);
            }
        }
        foreach (($config['credential_headers'] ?? []) as $credentialKey) {
            if (data_get($credentialValues, (string) $credentialKey) === null) {
                return ProviderResult::failed('UPSTREAM_CREDENTIAL_INVALID', '供应商凭证字段缺失', null, false);
            }
        }
        [$query, $body, $headers] = $this->buildRequest($config, $payload, $credentialValues, $route);
        $contentType = strtolower((string) ($config['content_type'] ?? $route->default_content_type ?? 'application/json'));
        if ($contentType !== 'query' && $contentType !== 'multipart/form-data') {
            $headers = $this->mergeHeaders($headers, ['Content-Type' => $contentType]);
        }
        // GET/HEAD requests cannot carry a request body. Visual mappings may
        // still use the default body location, so preserve those values in the
        // query string instead of silently dropping them.
        if (($contentType === 'query' || in_array($method, ['GET', 'HEAD'], true)) && $body !== []) {
            $query = array_replace_recursive($query, $body);
            $body = [];
        }

        $exchange = [
            'request' => [
                'method' => $method,
                'url' => $url,
                'query' => $query,
                'headers' => $headers,
                'body' => $body,
                'content_type' => $contentType,
            ],
        ];

        try {
            $client = Http::acceptJson()->withHeaders($headers)
                ->timeout(max(0.1, ((int) ($route->timeout_ms ?: $route->default_timeout_ms ?? 5000)) / 1000));
            $options = ['query' => $query];
            $caBundle = $this->caBundlePath();
            if ($caBundle !== null) {
                // Keep TLS certificate verification enabled. Bundled PHP builds
                // often have no curl.cainfo configured even though the system
                // CA file is available (/etc/ssl/cert.pem on macOS).
                $options['verify'] = $caBundle;
            }
            if (! in_array($method, ['GET', 'HEAD'], true) && $contentType !== 'query') {
                if ($contentType === 'multipart/form-data') {
                    $options['multipart'] = collect($body)->map(fn ($value, $name) => [
                        'name' => (string) $name,
                        'contents' => is_scalar($value) || $value === null ? (string) ($value ?? '') : json_encode($value, JSON_UNESCAPED_UNICODE),
                    ])->values()->all();
                    $client = $client->asMultipart();
                } elseif ($contentType === 'application/x-www-form-urlencoded') {
                    $options['form_params'] = $body;
                    $client = $client->asForm();
                } else {
                    $options['json'] = $body;
                }
            }
            // Do not follow redirects automatically: a provider-controlled
            // redirect must not bypass the URL SSRF validation above.
            $options['allow_redirects'] = false;
            $response = $client->send($method, $url, $options);
        } catch (ConnectionException $exception) {
            $message = $exception->getMessage();
            $isTimeout = str_contains(strtolower($message), 'timed out') || str_contains(strtolower($message), 'timeout');
            $exchange['transport_error'] = $message;
            return $isTimeout
                ? ProviderResult::unknown($message, null, false, $exchange)
                : ProviderResult::failed('UPSTREAM_UNAVAILABLE', $message, null, true, $exchange);
        } catch (Throwable $exception) {
            // Invalid TLS/stream options and other transport-layer exceptions
            // must remain visible in the call detail instead of being reduced
            // to the gateway's generic internal error.
            $message = $exception->getMessage() ?: get_class($exception);
            $exchange['transport_error'] = $message;
            return ProviderResult::failed('UPSTREAM_UNAVAILABLE', $message, null, true, $exchange);
        }

        $rawResponseBody = $response->body();
        $decodedResponse = json_decode($rawResponseBody, true);
        $responseIsJson = json_last_error() === JSON_ERROR_NONE;
        $responseBody = is_array($decodedResponse) ? $decodedResponse : ($rawResponseBody !== '' ? ['result' => $rawResponseBody] : []);
        $exchange['response'] = [
            'http_status' => $response->status(),
            'headers' => $response->headers(),
            'body' => $rawResponseBody,
            'is_json' => $responseIsJson,
        ];
        $requestId = $this->stringValue(data_get($responseBody, $config['provider_order_path'] ?? $config['provider_request_id_field'] ?? 'request_id'));
        $codePath = $config['business_code_path'] ?? $config['response_code_field'] ?? null;
        $successRule = $config['success_rule'] ?? null;
        $businessSuccess = $successRule !== null && $successRule !== ''
            ? $this->ruleMatches($successRule, $responseBody)
            : (! $codePath || $this->valueMatches(data_get($responseBody, $codePath), $config['response_success_value'] ?? '0'));
        if (! $response->successful() || ! $businessSuccess) {
            // Suppliers often use a different envelope for authentication or
            // quota failures than for successful responses (for example
            // {code,msg,data} versus {error_code,reason,result}). Preserve
            // those fields so operators can fix credentials instead of only
            // seeing the gateway's generic unavailable message.
            $errorCode = $this->firstScalar($responseBody, [
                $codePath,
                $config['response_code_field'] ?? null,
                'error_code',
                'code',
                'status',
            ]) ?: 'UPSTREAM_BUSINESS_ERROR';
            $message = $this->firstScalar($responseBody, [
                $config['message_path'] ?? null,
                $config['response_message_field'] ?? null,
                'reason',
                'message',
                'msg',
            ]) ?: '上游返回业务失败';

            return ProviderResult::failed($errorCode, $message, $requestId, $response->serverError() || $response->tooManyRequests(), $exchange);
        }

        $billable = empty($config['billable_rule']) || $this->ruleMatches((string) $config['billable_rule'], $responseBody);
        $data = $this->responseData($config, $responseBody);
        $actualCost = $this->stringValue(data_get($responseBody, $config['actual_cost_field'] ?? 'actual_cost'));

        return ProviderResult::success(is_array($data) ? $data : ['result' => $data], $requestId, $actualCost, $billable, $exchange);
    }

    private function buildRequest(array $config, array $payload, array $credentials, object $route): array
    {
        $defaults = $route->default_headers ?? [];
        if (is_string($defaults)) {
            $defaults = json_decode($defaults, true) ?: [];
        }
        $defaults = is_array($defaults) ? $defaults : [];
        $query = [];
        $body = [];
        $headers = $defaults;
        $mappings = $this->requestMappings($config);
        if ($mappings === []) {
            $body = $payload;
            if (in_array(strtoupper((string) ($config['upstream_method'] ?? $config['method'] ?? 'POST')), ['GET', 'HEAD'], true)) {
                $query = $payload;
                $body = [];
            }
        }
        foreach ($mappings as $mapping) {
            if (! is_array($mapping) || empty($mapping['source']) || empty($mapping['target'])) {
                continue;
            }
            $source = (string) $mapping['source'];
            $value = str_starts_with($source, 'credential.')
                ? data_get($credentials, substr($source, strlen('credential.')))
                : data_get($payload, $source);
            if ($value === null && array_key_exists('default_value', $mapping)) {
                $value = $mapping['default_value'];
            }
            if ($value === null) {
                continue;
            }
            $location = (string) ($mapping['location'] ?? 'body');
            if ($location === 'header') {
                $headers[(string) $mapping['target']] = is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE);
            } elseif ($location === 'query') {
                data_set($query, (string) $mapping['target'], $value);
            } else {
                data_set($body, (string) $mapping['target'], $value);
            }
        }
        foreach (($config['credential_headers'] ?? []) as $header => $credentialKey) {
            $value = data_get($credentials, (string) $credentialKey);
            if ($value !== null) {
                $headers[(string) $header] = (string) $value;
            }
        }
        return [$query, $body, $headers];
    }

    /**
     * Normalize the visual credential mapping UI and the legacy inline form
     * into one request list consumed by every HTTP content type.
     */
    private function requestMappings(array $config): array
    {
        $mappings = is_array($config['request_mappings'] ?? null) ? $config['request_mappings'] : [];
        foreach (($config['credential_mappings'] ?? []) as $mapping) {
            if (! is_array($mapping) || empty($mapping['credential_key']) || empty($mapping['target'])) {
                continue;
            }
            $mappings[] = [
                'source' => 'credential.'.ltrim((string) $mapping['credential_key'], '.'),
                'target' => (string) $mapping['target'],
                'location' => (string) ($mapping['location'] ?? 'query'),
            ];
        }

        return $mappings;
    }

    private function credentialValues(object $route): array
    {
        if (! $route->credential_id) {
            return [];
        }
        $credential = ProviderCredential::query()->where('status', 'active')->find($route->credential_id);
        $ciphertext = $credential?->credentials_encrypted['ciphertext'] ?? null;
        if (! $ciphertext) {
            throw new RuntimeException('UPSTREAM_CREDENTIAL_INVALID');
        }
        $values = json_decode(Crypt::decryptString($ciphertext), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($values)) {
            throw new RuntimeException('UPSTREAM_CREDENTIAL_INVALID');
        }
        return $values;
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

    private function mergeHeaders(array $headers, array $defaults): array
    {
        foreach ($defaults as $name => $value) {
            $found = false;
            foreach (array_keys($headers) as $existing) {
                if (strcasecmp((string) $existing, (string) $name) === 0) {
                    $found = true;
                    break;
                }
            }
            if (! $found) {
                $headers[$name] = $value;
            }
        }
        return $headers;
    }

    private function ruleMatches(string $rule, array $body): bool
    {
        $rule = trim($rule);
        if (preg_match('/^([A-Za-z0-9_.\-]+)\s+in\s*\(([^)]*)\)$/i', $rule, $matches)) {
            $actual = $this->stringValue(data_get($body, $matches[1]));
            return $actual !== null && in_array($actual, array_map(fn (string $v) => trim($v, " \\\"'"), explode(',', $matches[2])), true);
        }
        if (! preg_match('/^([A-Za-z0-9_.\-]+)\s*(=|==|!=)\s*(.+)$/', $rule, $matches)) {
            return false;
        }
        $actual = data_get($body, $matches[1]);
        $expected = trim($matches[3], " \\\"'");
        $matched = $this->valueMatches($actual, $expected);
        return $matches[2] === '!=' ? ! $matched : $matched;
    }

    private function valueMatches(mixed $actual, mixed $expected): bool
    {
        if (is_bool($actual)) {
            return $actual === filter_var((string) $expected, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        }
        return is_scalar($actual) && (string) $actual === (string) $expected;
    }

    private function stringValue(mixed $value): ?string
    {
        return is_scalar($value) ? (string) $value : null;
    }

    private function caBundlePath(): ?string
    {
        $configured = config('apizes.providers.ca_bundle');
        $candidates = array_filter([
            is_string($configured) ? trim($configured) : null,
            ini_get('curl.cainfo') ?: null,
            ini_get('openssl.cafile') ?: null,
            '/etc/ssl/cert.pem',
            '/etc/ssl/certs/ca-certificates.crt',
        ]);
        foreach ($candidates as $candidate) {
            // Guzzle calls readlink() when its verify option is a symlink.
            // Resolve it here so hardened PHP-FPM pools may safely disable
            // readlink without changing which CA bundle verifies the peer.
            $canonical = realpath($candidate);
            if ($canonical !== false && is_file($canonical) && is_readable($canonical)) {
                return $canonical;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $body @param array<int, string|null> $paths */
    private function firstScalar(array $body, array $paths): ?string
    {
        foreach ($paths as $path) {
            if (! is_string($path) || $path === '') {
                continue;
            }
            $value = $this->stringValue(data_get($body, $path));
            if ($value !== null && $value !== '') {
                return $value;
            }
        }

        return null;
    }
}
