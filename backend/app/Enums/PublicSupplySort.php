<?php

declare(strict_types=1);

namespace App\Enums;

enum PublicSupplySort: string
{
    case Newest = 'newest';
    case QtyDesc = 'qty_desc';
    case PriceAsc = 'price_asc';
    case PriceDesc = 'price_desc';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $sort): string => $sort->value,
            self::cases()
        );
    }
}
