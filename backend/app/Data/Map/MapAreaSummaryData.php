<?php

declare(strict_types=1);

namespace App\Data\Map;

final readonly class MapAreaSummaryData
{
    public function __construct(
        public int $id,
        public string $code,
        public string $name,
        public string $level,
        public int $sortOrder,
        public ?float $latitude,
        public ?float $longitude,
        public int $openListingsCount,
        public string $totalAvailableQuantityKg,
        public int $verifiedFarmsCount,
    ) {}
}
