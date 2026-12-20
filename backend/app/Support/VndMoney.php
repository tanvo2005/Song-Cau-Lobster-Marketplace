<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;
use OverflowException;

/**
 * Tính toán tổng tiền VNĐ chính xác bằng bcmath (tuyệt đối không dùng float).
 * Dùng chung cho giá trị tạm tính ở thỏa thuận RFQ (S4-06a) và đối soát đơn hàng (Sprint 5).
 */
final class VndMoney
{
    /**
     * Tính ROUND(quantity_kg * unit_price_vnd, 0) theo chuẩn làm tròn nửa xa 0 (half away from zero)
     * khớp với hàm ROUND() trên kiểu DECIMAL của MySQL 8.
     */
    public static function calculateRoundedTotal(string $quantityKg, int $unitPriceVnd): int
    {
        if ($unitPriceVnd < 0) {
            throw new InvalidArgumentException('Unit price in VND must be non-negative.');
        }

        $normalizedQty = DecimalQuantity::normalize($quantityKg);
        $exactProduct = bcmul($normalizedQty, (string) $unitPriceVnd, DecimalQuantity::SCALE);

        // Vì cả hai thừa số đều không âm, cộng 0.500 rồi cắt ở scale 0 tương đương ROUND(x, 0) half-away-from-zero.
        $roundedString = bcadd($exactProduct, '0.500', 0);

        if (bccomp($roundedString, (string) PHP_INT_MAX, 0) === 1) {
            throw new OverflowException('Calculated VND total exceeds 64-bit integer range.');
        }

        return (int) $roundedString;
    }
}
