<?php

declare(strict_types=1);

namespace App\Services\Map;

use App\Data\Map\MapAreasResultData;
use App\Data\Map\MapAreaSummaryData;
use App\Enums\FarmVerificationStatus;
use App\Enums\SupplyListingStatus;
use App\Models\Area;
use App\Support\DecimalQuantity;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use stdClass;

final class PublicMapAreaService
{
    public const LOCATION_PRECISION = 'area_only';

    private const ZERO_QUANTITY = '0.000';

    /**
     * Tổng hợp số liệu nguồn cung công khai theo từng khu vực đang hoạt động (FR24, BR24, NFR15).
     * Tuyệt đối không truy vấn bảng rafts hoặc suy ra tọa độ từ bè nuôi.
     */
    public function getActiveAreaSummaries(): MapAreasResultData
    {
        $areas = Area::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'code', 'name', 'level', 'sort_order', 'latitude', 'longitude']);

        if ($areas->isEmpty()) {
            return new MapAreasResultData(
                areas: [],
                locationPrecision: self::LOCATION_PRECISION,
                totalAreas: 0,
                totalOpenListings: 0,
            );
        }

        $areaIds = $areas->pluck('id')->all();

        $aggregatesByAreaId = DB::table('supply_listings')
            ->join('farms', static function (JoinClause $join): void {
                $join->on('farms.id', '=', 'supply_listings.farm_id')
                    ->whereNull('farms.deleted_at');
            })
            ->whereIn('supply_listings.area_id', $areaIds)
            ->where('supply_listings.status', SupplyListingStatus::Open->value)
            ->whereNull('supply_listings.deleted_at')
            ->groupBy('supply_listings.area_id')
            ->select([
                'supply_listings.area_id',
                DB::raw('COUNT(supply_listings.id) AS open_listings_count'),
                DB::raw('COALESCE(SUM(supply_listings.available_quantity_kg), 0.000) AS total_available_quantity_kg'),
                DB::raw('COUNT(DISTINCT CASE WHEN farms.verification_status = ? THEN farms.id ELSE NULL END) AS verified_farms_count'),
            ])
            ->addBinding(FarmVerificationStatus::Verified->value, 'select')
            ->get()
            ->keyBy('area_id');

        $items = [];
        $totalOpenListings = 0;

        foreach ($areas as $area) {
            /** @var stdClass|null $aggregate */
            $aggregate = $aggregatesByAreaId->get($area->id);

            $openListingsCount = $aggregate !== null ? (int) $aggregate->open_listings_count : 0;
            $rawQuantity = $aggregate !== null && $aggregate->total_available_quantity_kg !== null
                ? (string) $aggregate->total_available_quantity_kg
                : null;
            $verifiedFarmsCount = $aggregate !== null ? (int) $aggregate->verified_farms_count : 0;

            $totalOpenListings += $openListingsCount;

            $items[] = new MapAreaSummaryData(
                id: $area->id,
                code: $area->code,
                name: $area->name,
                level: $area->level->value,
                sortOrder: $area->sort_order,
                latitude: $area->latitude,
                longitude: $area->longitude,
                openListingsCount: $openListingsCount,
                totalAvailableQuantityKg: $this->normalizeTotalQuantity($rawQuantity),
                verifiedFarmsCount: $verifiedFarmsCount,
            );
        }

        return new MapAreasResultData(
            areas: $items,
            locationPrecision: self::LOCATION_PRECISION,
            totalAreas: count($items),
            totalOpenListings: $totalOpenListings,
        );
    }

    private function normalizeTotalQuantity(?string $rawTotal): string
    {
        if ($rawTotal === null) {
            return self::ZERO_QUANTITY;
        }

        $trimmed = trim($rawTotal);

        if (preg_match('/^\d+(?:\.\d{1,3})?$/', $trimmed) !== 1) {
            return self::ZERO_QUANTITY;
        }

        return bcadd($trimmed, '0', DecimalQuantity::SCALE);
    }
}
