<?php

namespace App\Services\Payments;

use Carbon\CarbonImmutable;

final readonly class RefundResult
{
    /** @param array<string, mixed> $summary */
    public function __construct(
        public string $status,
        public string $outRefundNo,
        public string $amount,
        public ?string $providerRefundNo = null,
        public ?string $notificationId = null,
        public ?CarbonImmutable $occurredAt = null,
        public array $summary = [],
        public ?string $channel = null,
    ) {
    }
}
