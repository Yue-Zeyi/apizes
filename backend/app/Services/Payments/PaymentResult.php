<?php

namespace App\Services\Payments;

use Carbon\CarbonImmutable;

final readonly class PaymentResult
{
    /** @param array<string, mixed> $summary */
    public function __construct(
        public string $status,
        public string $outTradeNo,
        public string $amount,
        public ?string $providerTradeNo = null,
        public ?string $providerPrepayId = null,
        public ?string $payUrl = null,
        public ?string $notificationId = null,
        public ?CarbonImmutable $expiresAt = null,
        public ?CarbonImmutable $occurredAt = null,
        public array $summary = [],
        public ?string $channel = null,
    ) {
    }
}
