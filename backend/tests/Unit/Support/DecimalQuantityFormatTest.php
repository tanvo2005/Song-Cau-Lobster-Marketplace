<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\DecimalQuantity;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DecimalQuantityFormatTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function vietnameseFormatCases(): array
    {
        return [
            'whole number drops trailing zeros' => ['52.000', '52'],
            'half decimal uses comma' => ['52.500', '52,5'],
            'sub-unit decimal' => ['0.250', '0,25'],
            'smallest positive 0.001' => ['0.001', '0,001'],
            'four-digit integer uses thousands dot' => ['1250.000', '1.250'],
            'four-digit integer with fraction' => ['1250.5', '1.250,5'],
            'three decimal digits kept' => ['12.345', '12,345'],
            'max DECIMAL(12,3) boundary' => ['999999999.999', '999.999.999,999'],
            'zero normalized' => ['0.000', '0'],
            'integer input without dot' => ['80', '80'],
        ];
    }

    #[DataProvider('vietnameseFormatCases')]
    public function test_formats_vietnamese_quantity_without_float(string $input, string $expected): void
    {
        $this->assertSame($expected, DecimalQuantity::formatVietnamese($input));
    }

    public function test_rejects_invalid_quantity_string(): void
    {
        $this->expectException(InvalidArgumentException::class);

        DecimalQuantity::formatVietnamese('abc');
    }
}
