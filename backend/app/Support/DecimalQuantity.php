<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

final class DecimalQuantity
{
    public const SCALE = 3;

    /**
     * Khớp DECIMAL(12,3) không âm: tối đa 9 chữ số nguyên và tối đa 3 chữ số thập phân.
     */
    public const FORMAT_REGEX = '/^\d{1,9}(?:\.\d{1,3})?$/';

    public static function normalize(string $value): string
    {
        $trimmed = trim($value);

        if (preg_match(self::FORMAT_REGEX, $trimmed) !== 1) {
            throw new InvalidArgumentException('Invalid decimal quantity string.');
        }

        return bcadd($trimmed, '0', self::SCALE);
    }

    public static function compare(string $left, string $right): int
    {
        return bccomp($left, $right, self::SCALE);
    }

    public static function isGreaterThanZero(string $value): bool
    {
        return bccomp($value, '0.000', self::SCALE) === 1;
    }

    public static function isZero(string $value): bool
    {
        return bccomp($value, '0.000', self::SCALE) === 0;
    }

    public static function add(string $left, string $right): string
    {
        return bcadd(self::normalize($left), self::normalize($right), self::SCALE);
    }

    public static function subtract(string $left, string $right): string
    {
        return bcsub(self::normalize($left), self::normalize($right), self::SCALE);
    }

    /**
     * Định dạng khối lượng theo chuẩn tiếng Việt cho văn bản thông báo (thuần chuỗi, không dùng float):
     * - "52.000" -> "52", "52.500" -> "52,5", "0.250" -> "0,25", "1250.500" -> "1.250,5", "0.000" -> "0".
     */
    public static function formatVietnamese(string $value): string
    {
        $normalized = self::normalize($value);
        [$intPart, $fracPart] = explode('.', $normalized, 2);

        $intPart = ltrim($intPart, '0');
        if ($intPart === '') {
            $intPart = '0';
        }

        if (strlen($intPart) >= 4) {
            $intPart = (string) preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $intPart);
        }

        $trimmedFrac = rtrim($fracPart, '0');

        return $trimmedFrac !== '' ? "{$intPart},{$trimmedFrac}" : $intPart;
    }
}
