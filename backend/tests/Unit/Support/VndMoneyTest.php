<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\VndMoney;
use InvalidArgumentException;
use OverflowException;
use PHPUnit\Framework\TestCase;

class VndMoneyTest extends TestCase
{
    public function test_calculates_exact_and_half_away_from_zero_rounded_vnd_totals(): void
    {
        $this->assertSame(62790000, VndMoney::calculateRoundedTotal('45.500', 1380000));
        $this->assertSame(0, VndMoney::calculateRoundedTotal('0.000', 1500000));
        $this->assertSame(0, VndMoney::calculateRoundedTotal('10.000', 0));

        // Làm tròn nửa (ROUND(..., 0) kiểu MySQL DECIMAL: half away from zero)
        $this->assertSame(1, VndMoney::calculateRoundedTotal('0.001', 500));   // 0.500 -> 1
        $this->assertSame(0, VndMoney::calculateRoundedTotal('0.001', 499));   // 0.499 -> 0
        $this->assertSame(2, VndMoney::calculateRoundedTotal('0.001', 1500));  // 1.500 -> 2
        $this->assertSame(1, VndMoney::calculateRoundedTotal('0.001', 1499));  // 1.499 -> 1
        $this->assertSame(3, VndMoney::calculateRoundedTotal('0.001', 2500));  // 2.500 -> 3

        // Số lượng 3 chữ số thập phân
        $this->assertSame(17900250, VndMoney::calculateRoundedTotal('12.345', 1450000));
        $this->assertSame(33333033, VndMoney::calculateRoundedTotal('33.333', 1000001)); // 33333033.333 -> 33333033
        $this->assertSame(33333067, VndMoney::calculateRoundedTotal('33.333', 1000002)); // 33333066.666 -> 33333067
        $this->assertSame(154321, VndMoney::calculateRoundedTotal('0.125', 1234567));    // 154320.875 -> 154321
    }

    public function test_handles_large_values_exceeding_float_53_bit_mantissa_without_precision_loss(): void
    {
        // 123456789.123 * 99999999 = 12345678788843210.877 -> 12345678788843211 (> 2^53 = 9007199254740992)
        $this->assertSame(
            12345678788843211,
            VndMoney::calculateRoundedTotal('123456789.123', 99999999),
        );
    }

    public function test_throws_overflow_exception_when_product_exceeds_64_bit_int(): void
    {
        $this->expectException(OverflowException::class);

        VndMoney::calculateRoundedTotal('999999999.999', 999999999999999);
    }

    public function test_rejects_negative_unit_price_or_invalid_quantity(): void
    {
        $this->expectException(InvalidArgumentException::class);

        VndMoney::calculateRoundedTotal('10.000', -1);
    }
}
