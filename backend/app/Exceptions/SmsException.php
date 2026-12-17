<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A safe, user-facing exception raised while delivering an SMS.
 *
 * Provider responses are intentionally reduced to a small error code and
 * non-sensitive metadata so that access keys, request payloads, and phone
 * numbers never leak through an API response or audit entry.
 */
class SmsException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 503,
        public readonly array $details = [],
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
