<?php

namespace App\Services\Gateway;

use RuntimeException;

class GatewayException extends RuntimeException
{
    public function __construct(public readonly string $errorCode, public readonly int $httpStatus, string $message)
    {
        parent::__construct($message);
    }
}

