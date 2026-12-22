<?php

declare(strict_types=1);

namespace App\Http\Resources\Stats;

use App\Data\Stats\PublicStatsData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PublicStatsData
 */
final class PublicStatsResource extends JsonResource
{
    /**
     * @return array{farms_count: int, rafts_count: int, open_supply_quantity_kg: string}
     */
    public function toArray(Request $request): array
    {
        /** @var PublicStatsData $data */
        $data = $this->resource;

        return [
            'farms_count' => $data->farmsCount,
            'rafts_count' => $data->raftsCount,
            'open_supply_quantity_kg' => $data->openSupplyQuantityKg,
        ];
    }
}
