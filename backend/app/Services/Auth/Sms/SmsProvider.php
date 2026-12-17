<?php

namespace App\Services\Auth\Sms;

interface SmsProvider
{
    /**
     * Send a registration verification message.
     *
     * @return array<string, mixed>
     */
    public function send(string $phone, string $code, int $expiresInSeconds, string $purpose = 'register'): array;
}
