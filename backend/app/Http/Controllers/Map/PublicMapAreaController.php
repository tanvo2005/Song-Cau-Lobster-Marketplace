<?php

declare(strict_types=1);

namespace App\Http\Controllers\Map;

use App\Http\Resources\Map\MapAreaSummaryResource;
use App\Services\Map\PublicMapAreaService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class PublicMapAreaController
{
    public function __invoke(PublicMapAreaService $mapAreaService): AnonymousResourceCollection
    {
        $result = $mapAreaService->getActiveAreaSummaries();

        return MapAreaSummaryResource::collection($result->areas)->additional([
            'meta' => [
                'location_precision' => $result->locationPrecision,
                'total_areas' => $result->totalAreas,
                'total_open_listings' => $result->totalOpenListings,
            ],
        ]);
    }
}
