<?php

namespace App\Services\Payments;

use RuntimeException;

final class PaymentAmount
{
    public static function toFen(string $amount): int
    {
        $amount = trim($amount);
        if (preg_match('/^(?:0|[1-9][0-9]*)(?:\.[0-9]{1,6})?$/D', $amount) !== 1) {
            throw new RuntimeException('PAYMENT_AMOUNT_INVALID');
        }

        $normalized = bcadd($amount, '0', 6);
        if (bccomp($normalized, '0.000000', 6) <= 0) {
            throw new RuntimeException('PAYMENT_AMOUNT_INVALID');
        }

        $fenWithRemainder = bcmul($normalized, '100', 6);
        $fen = bcmul($normalized, '100', 0);
        if (bccomp($fenWithRemainder, $fen, 6) !== 0) {
            throw new RuntimeException('PAYMENT_AMOUNT_SCALE_INVALID');
        }
        if (bccomp($fen, (string) PHP_INT_MAX, 0) > 0) {
            throw new RuntimeException('PAYMENT_AMOUNT_INVALID');
        }

        return (int) $fen;
    }

    public static function fromFen(int $fen): string
    {
        if ($fen <= 0) {
            throw new RuntimeException('PAYMENT_AMOUNT_INVALID');
        }

        return bcdiv((string) $fen, '100', 6);
    }
}
