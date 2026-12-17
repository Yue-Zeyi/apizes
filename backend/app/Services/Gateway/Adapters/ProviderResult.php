<?php

namespace App\Services\Gateway\Adapters;

final readonly class ProviderResult
{
    private function __construct(
        public string $status,
        public array $data,
        public ?string $providerRequestId,
        public ?string $errorCode,
        public ?string $errorMessage,
        public bool $retryable = false,
        public ?string $actualCost = null,
        public bool $billable = true,
        /** Raw upstream exchange metadata, never returned to downstream callers. */
        public ?array $exchange = null,
    ) {
    }

    public static function success(array $data, ?string $providerRequestId = null, ?string $actualCost = null, bool $billable = true, ?array $exchange = null): self
    {
        return new self('success', $data, $providerRequestId, null, null, false, $actualCost, $billable, $exchange);
    }

    public static function failed(string $code, string $message, ?string $providerRequestId = null, bool $retryable = false, ?array $exchange = null): self
    {
        return new self('failed', [], $providerRequestId, $code, $message, $retryable, null, true, $exchange);
    }

    public static function unknown(string $message, ?string $providerRequestId = null, bool $retryable = false, ?array $exchange = null): self
    {
        return new self('unknown', [], $providerRequestId, 'UPSTREAM_TIMEOUT', $message, $retryable, null, true, $exchange);
    }
}
