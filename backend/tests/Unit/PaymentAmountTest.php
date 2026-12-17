<?php

namespace Tests\Unit;

use App\Services\Payments\PaymentAmount;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class PaymentAmountTest extends TestCase
{
    public function test_exact_cny_amounts_convert_to_and_from_fen_without_float_math(): void
    {
        $this->assertSame(1, PaymentAmount::toFen('0.010000'));
        $this->assertSame(1001, PaymentAmount::toFen('10.010000'));
        $this->assertSame('10.010000', PaymentAmount::fromFen(1001));
    }

    public function test_fractional_fen_is_rejected_instead_of_rounded(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('PAYMENT_AMOUNT_SCALE_INVALID');

        PaymentAmount::toFen('10.010001');
    }

    #[DataProvider('invalidAmounts')]
    public function test_non_positive_and_overflow_amounts_are_rejected(string $amount): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('PAYMENT_AMOUNT_INVALID');

        PaymentAmount::toFen($amount);
    }

    /** @return array<string, array{string}> */
    public static function invalidAmounts(): array
    {
        return [
            'zero' => ['0.000000'],
            'negative' => ['-1.000000'],
            'integer overflow after conversion' => ['92233720368547758.080000'],
        ];
    }
}
