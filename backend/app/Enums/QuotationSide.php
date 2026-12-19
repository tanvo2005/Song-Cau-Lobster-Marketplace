<?php

declare(strict_types=1);

namespace App\Enums;

enum QuotationSide: string
{
    case Seller = 'seller';
    case Buyer = 'buyer';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $side): string => $side->value,
            self::cases(),
        );
    }

    public function opposite(): self
    {
        return match ($this) {
            self::Seller => self::Buyer,
            self::Buyer => self::Seller,
        };
    }
}
