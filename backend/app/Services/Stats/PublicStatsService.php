<?php

declare(strict_types=1);

namespace App\Services\Stats;

use App\Data\Stats\PublicStatsData;
use App\Enums\RaftStatus;
use App\Enums\SupplyListingStatus;
use App\Enums\UserStatus;
use App\Support\DecimalQuantity;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class PublicStatsService
{
    private const ZERO_QUANTITY = '0.000';

    /**
     * Trả 3 chỉ số tổng hợp công khai toàn hệ thống (BR24, NFR15), có cache ngắn.
     * Ngoại lệ truy vấn CSDL sẽ không được lưu vào cache.
     */
    public function getStats(): PublicStatsData
    {
        $cacheKey = (string) config('public_stats.cache_key', 'public:stats:v1');
        $ttlSeconds = max(1, (int) config('public_stats.cache_ttl_seconds', 300));

        /** @var array{farms_count: int, rafts_count: int, open_supply_quantity_kg: string} $cached */
        $cached = Cache::remember(
            $cacheKey,
            $ttlSeconds,
            fn (): array => $this->computeFromDatabase()
        );

        return new PublicStatsData(
            farmsCount: (int) $cached['farms_count'],
            raftsCount: (int) $cached['rafts_count'],
            openSupplyQuantityKg: DecimalQuantity::normalize((string) $cached['open_supply_quantity_kg']),
        );
    }

    /**
     * @return array{farms_count: int, rafts_count: int, open_supply_quantity_kg: string}
     */
    public function computeFromDatabase(): array
    {
        $farmsCount = (int) DB::table('farms')
            ->join('users', static function (JoinClause $join): void {
                $join->on('users.id', '=', 'farms.owner_user_id')
                    ->whereNull('users.deleted_at')
                    ->where('users.status', '=', UserStatus::Active->value);
            })
            ->whereNull('farms.deleted_at')
            ->count('farms.id');

        $raftsCount = (int) DB::table('rafts')
            ->join('farms', static function (JoinClause $join): void {
                $join->on('farms.id', '=', 'rafts.farm_id')
                    ->whereNull('farms.deleted_at');
            })
            ->join('users', static function (JoinClause $join): void {
                $join->on('users.id', '=', 'farms.owner_user_id')
                    ->whereNull('users.deleted_at')
                    ->where('users.status', '=', UserStatus::Active->value);
            })
            ->where('rafts.status', '=', RaftStatus::Active->value)
            ->whereNull('rafts.deleted_at')
            ->count('rafts.id');

        $rawQuantity = DB::table('supply_listings')
            ->join('farms', static function (JoinClause $join): void {
                $join->on('farms.id', '=', 'supply_listings.farm_id')
                    ->whereNull('farms.deleted_at');
            })
            ->join('users', static function (JoinClause $join): void {
                $join->on('users.id', '=', 'farms.owner_user_id')
                    ->whereNull('users.deleted_at')
                    ->where('users.status', '=', UserStatus::Active->value);
            })
            ->where('supply_listings.status', '=', SupplyListingStatus::Open->value)
            ->whereNull('supply_listings.deleted_at')
            ->selectRaw('COALESCE(SUM(supply_listings.available_quantity_kg), 0.000) AS total_available_kg')
            ->value('total_available_kg');

        $openSupplyQuantityKg = $rawQuantity !== null
            ? DecimalQuantity::normalize((string) $rawQuantity)
            : self::ZERO_QUANTITY;

        return [
            'farms_count' => $farmsCount,
            'rafts_count' => $raftsCount,
            'open_supply_quantity_kg' => $openSupplyQuantityKg,
        ];
    }
}
