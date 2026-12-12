<?php

declare(strict_types=1);

namespace App\Services\Supply;

use App\Data\Supply\PublicSupplyFilterData;
use App\Enums\PublicSupplySort;
use App\Enums\SupplyListingStatus;
use App\Exceptions\Domain\ResourceNotFoundException;
use App\Models\SupplyListing;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class PublicSupplyQueryService
{
    public const DEFAULT_PER_PAGE = 12;

    public const MAX_PER_PAGE = 50;

    private const LIKE_ESCAPE_CHAR = '!';

    /**
     * Tìm kiếm, lọc và phân trang các tin đăng nguồn cung đang mở bán công khai.
     *
     * @return LengthAwarePaginator<int, SupplyListing>
     */
    public function paginate(PublicSupplyFilterData $filter): LengthAwarePaginator
    {
        $query = SupplyListing::query()
            ->where('supply_listings.status', SupplyListingStatus::Open->value)
            ->whereHas('farm')
            ->with(['area', 'species', 'sizeGrade', 'farm', 'images']);

        if ($filter->speciesId !== null) {
            $query->where('supply_listings.species_id', $filter->speciesId);
        }

        if ($filter->sizeGradeId !== null) {
            $query->where('supply_listings.size_grade_id', $filter->sizeGradeId);
        }

        if ($filter->areaId !== null) {
            $query->where('supply_listings.area_id', $filter->areaId);
        }

        if ($filter->minQty !== null) {
            $query->where('supply_listings.available_quantity_kg', '>=', $filter->minQty);
        }

        if ($filter->maxQty !== null) {
            $query->where('supply_listings.available_quantity_kg', '<=', $filter->maxQty);
        }

        if ($filter->keyword !== null) {
            $normalizedKeyword = str_replace(['Đ', 'đ'], 'd', $filter->keyword);
            $pattern = '%'.$this->escapeLikePattern($normalizedKeyword).'%';

            $query->where(static function (Builder $keywordQuery) use ($pattern): void {
                $keywordQuery
                    ->whereRaw("REPLACE(REPLACE(supply_listings.title, 'Đ', 'd'), 'đ', 'd') LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("REPLACE(REPLACE(supply_listings.description, 'Đ', 'd'), 'đ', 'd') LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereHas('species', static function (Builder $speciesQuery) use ($pattern): void {
                        $speciesQuery->whereRaw("REPLACE(REPLACE(lobster_species.name, 'Đ', 'd'), 'đ', 'd') LIKE ? ESCAPE '!'", [$pattern]);
                    });
            });
        }

        $this->applySorting($query, $filter->sort);

        return $query->paginate($filter->perPage);
    }

    /**
     * Lấy chi tiết một tin đăng nguồn cung đang mở bán công khai theo ID.
     * Mọi ID không phải số nguyên dương hoặc tin không đáp ứng điều kiện công khai đều trả 404 thống nhất.
     */
    public function findOpenOrFail(string $listingId): SupplyListing
    {
        if (preg_match('/^[1-9]\d*$/', $listingId) !== 1) {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }

        $validatedId = filter_var($listingId, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        if ($validatedId === false) {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }

        $listing = SupplyListing::query()
            ->where('supply_listings.id', $validatedId)
            ->where('supply_listings.status', SupplyListingStatus::Open->value)
            ->whereHas('farm')
            ->with(['area', 'species', 'sizeGrade', 'farm.area', 'images'])
            ->first();

        if ($listing === null) {
            throw new ResourceNotFoundException((string) __('validation.not_found'));
        }

        return $listing;
    }

    /**
     * @param  Builder<SupplyListing>  $query
     */
    private function applySorting(Builder $query, PublicSupplySort $sort): void
    {
        match ($sort) {
            PublicSupplySort::Newest => $query
                ->orderByDesc('supply_listings.published_at')
                ->orderByDesc('supply_listings.id'),
            PublicSupplySort::QtyDesc => $query
                ->orderByDesc('supply_listings.available_quantity_kg')
                ->orderByDesc('supply_listings.id'),
            PublicSupplySort::PriceAsc => $query
                ->orderByRaw('supply_listings.reference_price IS NULL ASC')
                ->orderBy('supply_listings.reference_price')
                ->orderByDesc('supply_listings.id'),
            PublicSupplySort::PriceDesc => $query
                ->orderByRaw('supply_listings.reference_price IS NULL ASC')
                ->orderByDesc('supply_listings.reference_price')
                ->orderByDesc('supply_listings.id'),
        };
    }

    private function escapeLikePattern(string $keyword): string
    {
        return str_replace(
            [self::LIKE_ESCAPE_CHAR, '%', '_'],
            [self::LIKE_ESCAPE_CHAR.self::LIKE_ESCAPE_CHAR, self::LIKE_ESCAPE_CHAR.'%', self::LIKE_ESCAPE_CHAR.'_'],
            $keyword
        );
    }
}
