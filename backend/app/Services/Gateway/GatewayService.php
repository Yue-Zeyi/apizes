<?php

namespace App\Services\Gateway;

use App\Models\ApiCallLog;
use App\Models\ApiCallPayload;
use App\Models\ApiKey;
use App\Models\ApiProduct;
use App\Models\UserPackage;
use App\Services\Billing\PackageQuotaService;
use App\Services\Billing\PricingService;
use App\Services\Billing\WalletService;
use App\Services\Commission\CommissionService;
use App\Services\Gateway\Adapters\ProviderAdapterManager;
use App\Services\Gateway\Adapters\ProviderResult;
use Illuminate\Cache\RateLimiter;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class GatewayService
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly PricingService $pricing,
        private readonly PackageQuotaService $quotas,
        private readonly CommissionService $commissions,
        private readonly ProviderAdapterManager $adapters,
        private readonly ProviderRoutingService $routing,
        private readonly RateLimiter $limiter,
        private readonly RequestSchemaValidator $schemaValidator,
    ) {
    }

    public function call(ApiKey $apiKey, string $endpoint, string $idempotencyKey, array $payload, ?string $httpMethod = null): array
    {
        $idempotencyKey = trim($idempotencyKey);
        if ($idempotencyKey === '') {
            throw new GatewayException('REQUEST_INVALID', 422, '缺少 Idempotency-Key');
        }
        if (strlen($idempotencyKey) > 96) {
            throw new GatewayException('REQUEST_INVALID', 422, 'Idempotency-Key 不能超过 96 个字节');
        }
        $product = ApiProduct::query()->where('endpoint', $endpoint)->where('status', 'active')->first();
        if (! $product) {
            throw new GatewayException('PRODUCT_NOT_FOUND', 404, 'API 商品不存在或未上架');
        }
        if ($apiKey->scope && ! in_array($product->code, $apiKey->scope, true)) {
            throw new GatewayException('AUTH_FORBIDDEN', 403, 'API Key 无权访问此商品');
        }

        $fingerprint = $this->fingerprint($payload);
        $existing = ApiCallLog::query()
            ->where('user_id', $apiKey->user_id)
            ->where('api_key_id', $apiKey->id)
            ->where('idempotency_key', $idempotencyKey)
            ->first();
        if ($existing) {
            return $this->replayExisting($existing, $product, $fingerprint);
        }

        $expectedMethod = strtoupper((string) ($product->http_method ?: 'POST'));
        if ($httpMethod !== null && strtoupper($httpMethod) !== $expectedMethod) {
            throw new GatewayException('REQUEST_INVALID', 405, '该商品仅支持 '.$expectedMethod.' 请求');
        }
        $this->schemaValidator->validate($payload, $product->request_schema);

        $this->checkRateLimits($apiKey, $product);
        $resolved = $this->pricing->resolve($product, $apiKey->user);
        $routes = $this->routing->routes($product);
        if ($routes === []) {
            throw new GatewayException('UPSTREAM_UNAVAILABLE', 503, '暂无可用上游');
        }
        [$routes, $providerRateLimited] = $this->filterProviderRateLimits($routes);
        if ($routes === [] && $providerRateLimited) {
            throw new GatewayException('RATE_LIMITED', 429, '供应商请求频率过高');
        }
        if ($routes === []) {
            throw new GatewayException('UPSTREAM_UNAVAILABLE', 503, '暂无健康上游');
        }
        $claim = $this->claimCall($apiKey, $product, $resolved, $idempotencyKey, $payload, $fingerprint);
        /** @var ApiCallLog $call */
        $call = $claim['call'];
        if ($claim['replay']) {
            if ($call->status !== 'success') {
                return ['data' => [], 'call' => $call, 'replay' => true];
            }
            $snapshot = ApiCallPayload::query()->where('call_id', $call->id)->value('response_snapshot') ?? [];
            return ['data' => $snapshot, 'call' => $call, 'replay' => true];
        }

        try {
            $started = hrtime(true);
            $providerResult = null;
            $selectedRoute = null;
            $lastProviderResult = null;
            foreach ($routes as $route) {
                // Circuit state, including the half-open probe lease, is
                // claimed once in filterProviderRateLimits(). Checking again
                // here would consume the probe lease and skip the recovery
                // request itself.
                $selectedRoute = $route;
                $attempts = max(0, (int) ($route->retry_limit ?? 0)) + 1;
                for ($attempt = 0; $attempt < $attempts; $attempt++) {
                    $providerLimit = config('apizes.limits.provider');
                    $this->limiter->hit('gateway:provider:'.$route->provider_id, $providerLimit['decay_seconds']);
                    try {
                        $result = $this->adapters->invoke($product, $route, $payload);
                    } catch (Throwable $exception) {
                        $result = ProviderResult::failed('UPSTREAM_UNAVAILABLE', $exception->getMessage(), null, true);
                    }
                    $lastProviderResult = $result;
                    if ($result->status === 'failed' && $result->retryable && $attempt + 1 < $attempts) {
                        continue;
                    }
                    break;
                }
                if ($result->status === 'failed' && $result->retryable) {
                    $this->routing->recordFailure((int) $route->provider_id);
                    continue;
                }
                $providerResult = $result;
                break;
            }
            if ($providerResult === null) {
                return $this->finishFailure($call, $claim['billing_source'], $claim['user_package'], $idempotencyKey, $payload, 'UPSTREAM_UNAVAILABLE', '暂无健康上游', 503, $selectedRoute, $started, $lastProviderResult?->exchange);
            }
            if ($selectedRoute) {
                $configurationFailure = in_array($providerResult->errorCode, [
                    'UPSTREAM_URL_INVALID',
                    'UPSTREAM_CREDENTIAL_INVALID',
                ], true);
                if (! $configurationFailure && ($providerResult->status === 'success' || ($providerResult->status === 'failed' && ! $providerResult->retryable))) {
                    $this->routing->recordSuccess((int) $selectedRoute->provider_id);
                }
                $call->forceFill(['provider_id' => $selectedRoute->provider_id, 'provider_request_id' => $providerResult->providerRequestId])->save();
            }
            if ($providerResult->status === 'unknown') {
                $call->forceFill([
                    'http_status' => 504, 'result_code' => 'UPSTREAM_TIMEOUT', 'status' => 'pending',
                    'latency_ms' => max(1, (int) ((hrtime(true) - $started) / 1_000_000)),
                    'error_message' => $providerResult->errorMessage,
                ])->save();
                $this->savePayload($call, $payload, [], $providerResult->exchange);
                return ['data' => [], 'call' => $call->fresh(), 'replay' => false];
            }
            if ($providerResult->status === 'failed') {
                return $this->finishFailure($call, $claim['billing_source'], $claim['user_package'], $idempotencyKey, $payload,
                    $providerResult->errorCode ?: 'UPSTREAM_BUSINESS_ERROR', $providerResult->errorMessage ?: '调用失败', 422, $selectedRoute, $started, $providerResult->exchange);
            }
            return $this->finishSuccess($call, $claim['billing_source'], $claim['user_package'], $apiKey, $selectedRoute, $idempotencyKey, $payload, $providerResult, $started);
        } catch (Throwable $exception) {
            return $this->handleUnexpectedFailure($call, $claim, $idempotencyKey, $payload, $exception);
        }
    }

    private function claimCall(ApiKey $apiKey, ApiProduct $product, array $resolved, string $idempotencyKey, array $payload, string $fingerprint): array
    {
        $existing = ApiCallLog::query()->where('user_id', $apiKey->user_id)->where('api_key_id', $apiKey->id)->where('idempotency_key', $idempotencyKey)->first();
        if ($existing) {
            return $this->claimExisting($existing, $product, $fingerprint);
        }
        try {
            return DB::transaction(function () use ($apiKey, $product, $resolved, $idempotencyKey, $payload, $fingerprint) {
                $existing = ApiCallLog::query()->where('user_id', $apiKey->user_id)->where('api_key_id', $apiKey->id)->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
                if ($existing) {
                    return $this->claimExisting($existing, $product, $fingerprint);
                }
                $billingSource = 'balance';
                $userPackage = null;
                if (in_array($product->billing_mode, ['package_first', 'package_only'], true)) {
                    try {
                        $userPackage = $this->quotas->reserve($apiKey->user_id, $product->id, 'gateway:'.$apiKey->id.':'.$idempotencyKey);
                        $billingSource = 'package';
                    } catch (RuntimeException $exception) {
                        if ($exception->getMessage() !== 'PACKAGE_QUOTA_INSUFFICIENT') {
                            throw $exception;
                        }
                        if ($product->billing_mode === 'package_only') {
                            throw new GatewayException('PACKAGE_QUOTA_INSUFFICIENT', 402, '没有可用套餐次数');
                        }
                    }
                }
                $sellingAmount = $billingSource === 'package' ? (string) $userPackage->unit_revenue : $resolved['unit_price'];
                $paymentFee = $billingSource === 'package' ? (string) $userPackage->unit_payment_fee : '0.000000';
                if ($billingSource === 'balance') {
                    try {
                        $this->wallets->reserve($apiKey->user_id, $sellingAmount, 'gateway:'.$apiKey->id.':'.$idempotencyKey);
                    } catch (RuntimeException $exception) {
                        if ($exception->getMessage() === 'INSUFFICIENT_BALANCE') {
                            throw new GatewayException('INSUFFICIENT_BALANCE', 402, '余额不足，请先充值后再调用');
                        }
                        throw $exception;
                    }
                }
                $call = ApiCallLog::query()->create([
                    'request_id' => 'req_'.Str::ulid(), 'idempotency_key' => $idempotencyKey,
                    'request_fingerprint' => $fingerprint,
                    'user_id' => $apiKey->user_id, 'api_key_id' => $apiKey->id, 'product_id' => $product->id,
                    'customer_type' => $resolved['customer_type'], 'billing_source' => $billingSource,
                    'user_package_id' => $userPackage?->id, 'http_status' => 102, 'result_code' => 'PROCESSING', 'status' => 'pending',
                    'selling_amount' => $sellingAmount, 'provider_cost' => 0, 'payment_fee' => $paymentFee,
                    'platform_profit' => 0, 'refund_amount' => 0, 'details_status' => 'hot',
                ]);
                ApiCallPayload::query()->create([
                    // The customer owns these platform-level values and needs
                    // the exact payload to reconcile a call. Provider
                    // credentials are never part of this input snapshot.
                    'call_id' => $call->id, 'request_snapshot' => $payload, 'response_snapshot' => [],
                    'payload_size_bytes' => strlen(json_encode($payload)),
                ]);
                return ['call' => $call, 'replay' => false, 'billing_source' => $billingSource, 'user_package' => $userPackage];
            }, 3);
        } catch (QueryException $exception) {
            if ((string) $exception->getCode() !== '23000') {
                throw $exception;
            }
            $existing = ApiCallLog::query()->where('user_id', $apiKey->user_id)->where('api_key_id', $apiKey->id)->where('idempotency_key', $idempotencyKey)->firstOrFail();
            return $this->claimExisting($existing, $product, $fingerprint);
        }
    }

    private function finishSuccess(ApiCallLog $call, string $billingSource, ?UserPackage $userPackage, ApiKey $apiKey, ?object $route, string $idempotencyKey, array $payload, ProviderResult $providerResult, int $started): array
    {
        if (! $route) {
            return $this->finishFailure($call, $billingSource, $userPackage, $idempotencyKey, $payload, 'UPSTREAM_UNAVAILABLE', '暂无可用上游', 503, null, $started);
        }
        $cost = (string) ($providerResult->actualCost ?? $route->cost_price);
        try {
            $call = DB::transaction(function () use ($call, $billingSource, $userPackage, $apiKey, $route, $idempotencyKey, $payload, $providerResult, $started, $cost) {
            $locked = ApiCallLog::query()->lockForUpdate()->findOrFail($call->id);
            if ($locked->status === 'success') {
                return $locked;
            }
            // Keep the reserved amount available until the wallet compensation
            // path has completed. Non-billable upstream results must release
            // the original reservation, even though the recorded sale becomes 0.
            $reservedSellingAmount = (string) $locked->selling_amount;
            $billable = $providerResult->billable;
            $profit = $billable
                ? bcsub(bcsub((string) $locked->selling_amount, $cost, 6), (string) $locked->payment_fee, 6)
                : bcsub('0.000000', $cost, 6);
            $locked->forceFill([
                'provider_id' => $route->provider_id, 'provider_request_id' => $providerResult->providerRequestId,
                'http_status' => 200, 'result_code' => 'OK', 'status' => 'success', 'provider_cost' => $cost,
                'platform_profit' => $profit, 'latency_ms' => max(1, (int) ((hrtime(true) - $started) / 1_000_000)),
            ])->save();
            if (! $billable) {
                $locked->forceFill(['selling_amount' => '0.000000', 'payment_fee' => '0.000000'])->save();
            }
            if (! $billable && $billingSource === 'package' && $userPackage) {
                $this->quotas->release($userPackage->id, 'gateway:'.$apiKey->id.':'.$idempotencyKey, $locked->id);
            } elseif (! $billable && $billingSource === 'balance') {
                $this->wallets->releaseReserved($apiKey->user_id, $reservedSellingAmount, 'gateway:'.$apiKey->id.':'.$idempotencyKey, $locked->id);
            } elseif ($billingSource === 'package') {
                $this->quotas->consume($userPackage->id, 'gateway:'.$apiKey->id.':'.$idempotencyKey, $locked->id);
            } else {
                $this->wallets->commitReserved($apiKey->user_id, (string) $locked->selling_amount, 'gateway:'.$apiKey->id.':'.$idempotencyKey, $locked->id);
            }
                $this->savePayload($locked, $payload, $providerResult->data, $providerResult->exchange);
            if ($billable) {
                $this->commissions->recognize($locked);
            }
            return $locked;
            }, 3);
        } catch (Throwable $exception) {
            // The provider has already returned success. Never release the
            // customer's reservation as if the upstream failed; preserve the
            // result for an idempotent settlement retry/manual reconciliation.
            report($exception);
            $call->forceFill([
                'provider_id' => $route->provider_id,
                'provider_request_id' => $providerResult->providerRequestId,
                'http_status' => 500,
                'result_code' => 'SETTLEMENT_PENDING',
                'status' => 'pending',
                'error_message' => '上游已成功，平台结算待重试',
            ])->saveQuietly();
            $this->savePayload($call, $payload, $providerResult->data, $providerResult->exchange);
            return ['data' => $providerResult->data, 'call' => $call->fresh(), 'replay' => false];
        }
        return ['data' => $providerResult->data, 'call' => $call, 'replay' => false];
    }

    private function finishFailure(ApiCallLog $call, string $billingSource, ?UserPackage $userPackage, string $idempotencyKey, array $payload, string $code, string $message, int $httpStatus, ?object $route, int $started, ?array $exchange = null): array
    {
        $call = DB::transaction(function () use ($call, $billingSource, $userPackage, $idempotencyKey, $payload, $code, $message, $httpStatus, $route, $started, $exchange) {
            $locked = ApiCallLog::query()->lockForUpdate()->findOrFail($call->id);
            if ($locked->status !== 'pending') {
                return $locked;
            }
            $locked->forceFill([
                'provider_id' => $route?->provider_id, 'http_status' => $httpStatus, 'result_code' => $code,
                'status' => 'failed', 'latency_ms' => max(1, (int) ((hrtime(true) - $started) / 1_000_000)), 'error_message' => $message,
            ])->save();
            if ($billingSource === 'package' && $userPackage) {
                $this->quotas->release($userPackage->id, 'gateway:'.$locked->api_key_id.':'.$idempotencyKey, $locked->id);
            } elseif ($billingSource === 'balance') {
                $this->wallets->releaseReserved($locked->user_id, (string) $locked->selling_amount, 'gateway:'.$locked->api_key_id.':'.$idempotencyKey, $locked->id);
            }
            $this->savePayload($locked, $payload, [], $exchange);
            return $locked;
        }, 3);
        return ['data' => [], 'call' => $call, 'replay' => false];
    }

    private function replayExisting(ApiCallLog $call, ApiProduct $product, string $fingerprint): array
    {
        if ((int) $call->product_id !== (int) $product->id || ($call->request_fingerprint && ! hash_equals((string) $call->request_fingerprint, $fingerprint))) {
            throw new GatewayException('REQUEST_DUPLICATED', 409, '同一幂等键已用于其他请求');
        }
        if (! $call->request_fingerprint) {
            $snapshot = ApiCallPayload::query()->where('call_id', $call->id)->value('request_snapshot');
            if (is_string($snapshot)) {
                $snapshot = json_decode($snapshot, true);
            }
            if (is_array($snapshot) && $snapshot !== [] && ! hash_equals($this->fingerprint($snapshot), $fingerprint)) {
                throw new GatewayException('REQUEST_DUPLICATED', 409, '同一幂等键已用于其他请求');
            }
        }
        if ($call->status !== 'success') {
            return ['data' => [], 'call' => $call, 'replay' => true];
        }
        $snapshot = ApiCallPayload::query()->where('call_id', $call->id)->value('response_snapshot') ?? [];
        if (is_string($snapshot)) {
            $snapshot = json_decode($snapshot, true) ?: [];
        }
        return ['data' => is_array($snapshot) ? $snapshot : [], 'call' => $call, 'replay' => true];
    }

    private function claimExisting(ApiCallLog $call, ApiProduct $product, string $fingerprint): array
    {
        $replay = $this->replayExisting($call, $product, $fingerprint);
        return [
            'call' => $replay['call'],
            'replay' => true,
            'billing_source' => $call->billing_source,
            'user_package' => $call->user_package_id ? UserPackage::query()->find($call->user_package_id) : null,
        ];
    }

    private function handleUnexpectedFailure(ApiCallLog $call, array $claim, string $idempotencyKey, array $payload, Throwable $exception): array
    {
        try {
            return $this->finishFailure(
                $call,
                $claim['billing_source'],
                $claim['user_package'],
                $idempotencyKey,
                $payload,
                'INTERNAL_ERROR',
                '调用处理失败，预占已释放',
                502,
                null,
                hrtime(true)
            );
        } catch (Throwable $releaseException) {
            // A broken compensation path must not leave a request indefinitely
            // pending. Keep the record visible for manual reconciliation.
            report($exception);
            report($releaseException);
            $call->forceFill([
                'status' => 'pending',
                'http_status' => 500,
                'result_code' => 'INTERNAL_ERROR',
                'error_message' => '调用处理失败，等待人工对账',
            ])->saveQuietly();
            return ['data' => [], 'call' => $call->fresh(), 'replay' => false];
        }
    }

    private function savePayload(ApiCallLog $call, array $payload, array $response, ?array $exchange = null): void
    {
        $attributes = [
            // Keep the platform contract lossless. Internal upstream exchange
            // fields remain separately controlled by the admin endpoint.
            'request_snapshot' => $payload, 'response_snapshot' => $response,
            'payload_size_bytes' => strlen(json_encode([$payload, $response], JSON_UNESCAPED_UNICODE)),
        ];
        if ($exchange !== null) {
            $request = is_array($exchange['request'] ?? null) ? $exchange['request'] : [];
            $upstreamResponse = is_array($exchange['response'] ?? null) ? $exchange['response'] : [];
            $rawBody = array_key_exists('body', $upstreamResponse) ? (string) $upstreamResponse['body'] : null;
            $rawSize = $rawBody === null ? null : strlen($rawBody);
            $maxResponseBytes = (int) config('apizes.payload_limits.response_bytes', 0);
            $storedBody = $rawBody !== null && $maxResponseBytes > 0 && $rawSize > $maxResponseBytes
                ? substr($rawBody, 0, $maxResponseBytes)
                : $rawBody;
            $attributes += [
                // The adapter keeps the real request for transport purposes;
                // only the masked snapshot is persisted for operator viewing.
                'upstream_request_snapshot' => $this->mask($request),
                'upstream_http_status' => isset($upstreamResponse['http_status']) ? (int) $upstreamResponse['http_status'] : null,
                'upstream_response_headers' => is_array($upstreamResponse['headers'] ?? null)
                    ? $this->maskHeaders($upstreamResponse['headers'])
                    : null,
                'upstream_response_body' => $storedBody,
                'upstream_response_size_bytes' => $rawSize,
                'upstream_response_is_json' => array_key_exists('is_json', $upstreamResponse) ? (bool) $upstreamResponse['is_json'] : null,
                'upstream_transport_error' => isset($exchange['transport_error']) ? $this->maskText((string) $exchange['transport_error']) : null,
            ];
            $attributes['payload_size_bytes'] += $storedBody === null ? 0 : strlen($storedBody);
        }
        ApiCallPayload::query()->updateOrCreate(['call_id' => $call->id], $attributes);
    }

    private function checkRateLimits(ApiKey $apiKey, ApiProduct $product): void
    {
        $limits = config('apizes.limits');
        $checks = [
            ['gateway:key:'.$apiKey->id.':product:'.$product->id, $limits['key_product']],
            ['gateway:product:'.$product->id, $limits['product']],
            ['gateway:user:'.$apiKey->user_id.':product:'.$product->id, $limits['user']],
        ];
        foreach ($checks as [$key, $limit]) {
            if ($this->limiter->tooManyAttempts($key, $limit['max_attempts'])) {
                throw new GatewayException('RATE_LIMITED', 429, '请求频率过高');
            }
        }
        foreach ($checks as [$key, $limit]) {
            $this->limiter->hit($key, $limit['decay_seconds']);
        }
    }

    private function filterProviderRateLimits(array $routes): array
    {
        $limit = config('apizes.limits.provider');
        $allowed = [];
        $limited = false;
        foreach ($routes as $route) {
            if ($this->routing->isOpen((int) $route->provider_id)) {
                continue;
            }
            $key = 'gateway:provider:'.$route->provider_id;
            if ($this->limiter->tooManyAttempts($key, $limit['max_attempts'])) {
                $limited = true;
                continue;
            }
            $allowed[] = $route;
        }
        return [$allowed, $limited];
    }

    private function mask(array $payload): array
    {
        $sensitive = '/(?:^|[_\-.])(key|api[_\-.]?key|id[_\-.]?(?:no|number)|idcard|cert[_\-.]?no|card[_\-.]?(?:no|number)|phone|mobile|bank[_\-.]?card|real[_\-.]?name|full[_\-.]?name|identity[_\-.]?name|password|token|authorization|proxy[_\-.]?authorization|cookie|secret)(?:$|[_\-.])/i';
        foreach ($payload as $key => $value) {
            if (preg_match($sensitive, (string) $key)) {
                $payload[$key] = '***';
            } elseif (is_array($value)) {
                $payload[$key] = $this->mask($value);
            }
        }
        return $payload;
    }

    private function maskText(string $value): string
    {
        $masked = preg_replace("/((?:key|api[_-]?key|token|secret|authorization|password)=)[^&\\s\"']+/i", '$1***', $value) ?? $value;
        return mb_substr($masked, 0, 500);
    }

    /**
     * Response headers are useful for diagnosing upstream behavior, but some
     * providers echo credentials or issue session cookies. Keep the header
     * names and shape while redacting values that must never reach storage or
     * the operator detail endpoint.
     *
     * @param array<string, mixed> $headers
     * @return array<string, mixed>
     */
    private function maskHeaders(array $headers): array
    {
        $sensitive = '/^(?:authorization|proxy-authorization|cookie|set-cookie|x-api-key|api-key|x-auth-token|x-access-token|x-csrf-token|www-authenticate)$/i';
        foreach ($headers as $name => $value) {
            if (preg_match($sensitive, (string) $name)) {
                $headers[$name] = is_array($value) ? array_fill(0, count($value), '***') : '***';
            }
        }

        return $headers;
    }

    private function fingerprint(array $payload): string
    {
        return hash('sha256', json_encode($this->canonicalize($payload), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    private function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (array_keys($value) === range(0, count($value) - 1)) {
            return array_map(fn ($item) => $this->canonicalize($item), $value);
        }
        ksort($value);
        foreach ($value as $key => $item) {
            $value[$key] = $this->canonicalize($item);
        }
        return $value;
    }
}
