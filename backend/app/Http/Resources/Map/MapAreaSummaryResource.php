<?php

declare(strict_types=1);

namespace App\Http\Resources\Map;

use App\Data\Map\MapAreaSummaryData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource công khai cho dữ liệu bản đồ cấp khu vực (S3-03).
 * Tuyệt đối không trả is_active, tọa độ bè nuôi hay thông tin hộ nuôi riêng tư.
 *
 * @mixin MapAreaSummaryData
 */
final class MapAreaSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var MapAreaSummaryData $summary */
        $summary = $this->resource;

        return [
            'id' => $summary->id,
            'code' => $summary->code,
            'name' => $summary->name,
            'level' => $summary->level,
            'sort_order' => $summary->sortOrder,
            'latitude' => $summary->latitude,
            'longitude' => $summary->longitude,
            'open_listings_count' => $summary->openListingsCount,
            'total_available_quantity_kg' => $summary->totalAvailableQuantityKg,
            'verified_farms_count' => $summary->verifiedFarmsCount,
        ];
    }
}
