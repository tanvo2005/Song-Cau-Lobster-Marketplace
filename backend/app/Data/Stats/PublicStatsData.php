<?php

declare(strict_types=1);

namespace App\Data\Stats;

final readonly class PublicStatsData
{
    public function __construct(
        public int $farmsCount,
        public int $raftsCount,
        public string $openSupplyQuantityKg,
    ) {}
}
