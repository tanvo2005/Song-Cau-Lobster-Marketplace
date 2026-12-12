<?php

declare(strict_types=1);

namespace App\Data\Map;

final readonly class MapAreasResultData
{
    /**
     * @param  list<MapAreaSummaryData>  $areas
     */
    public function __construct(
        public array $areas,
        public string $locationPrecision,
        public int $totalAreas,
        public int $totalOpenListings,
    ) {}
}
