<?php

namespace App\Services\Payments;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

interface PaymentGateway
{
    public function channel(): string;

    public function createNativePayment(
        string $outTradeNo,
        string $subject,
        string $amount,
        string $notifyUrl,
        CarbonImmutable $expiresAt,
    ): PaymentResult;

    public function queryPayment(string $outTradeNo): PaymentResult;

    public function closePayment(string $outTradeNo): PaymentResult;

    public function refund(
        string $outTradeNo,
        string $outRefundNo,
        string $amount,
        string $reason,
        string $notifyUrl,
    ): RefundResult;

    public function queryRefund(string $outRefundNo, ?string $outTradeNo = null): RefundResult;

    public function parsePaymentNotification(Request $request): PaymentResult;

    public function parseRefundNotification(Request $request): RefundResult;
}
