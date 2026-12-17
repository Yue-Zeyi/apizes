<?php

namespace App\Services\Payments;

use RuntimeException;
use Throwable;

final class PaymentGatewayException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly bool $retryable = false,
        public readonly bool $unknownResult = false,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
