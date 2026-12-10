<?php

declare(strict_types=1);

namespace App\Services\Catalog;

use App\Data\Catalog\AreaFilterData;
use App\Models\Area;
use App\Models\LobsterSpecies;
use App\Models\SizeGrade;
use Illuminate\Pagination\LengthAwarePaginator;

final class CatalogService
{
    public const DEFAULT_PER_PAGE = 20;

    public const MAX_PER_PAGE = 100;

    /**
     * @return LengthAwarePaginator<int, Area>
     */
    public function listActiveAreas(AreaFilterData $filter): LengthAwarePaginator
    {
        $query = Area::query()->where('is_active', true);

        if ($filter->level !== null) {
            $query->where('level', $filter->level->value);
        }

        if ($filter->parentId !== null) {
            $query->where('parent_id', $filter->parentId);
        }

        return $query
            ->orderBy('sort_order')
            ->orderBy('id')
            ->paginate($filter->perPage);
    }

    /**
     * @return LengthAwarePaginator<int, LobsterSpecies>
     */
    public function listActiveSpecies(int $perPage): LengthAwarePaginator
    {
        return LobsterSpecies::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->paginate($perPage);
    }

    /**
     * @return LengthAwarePaginator<int, SizeGrade>
     */
    public function listActiveSizeGrades(int $perPage): LengthAwarePaginator
    {
        return SizeGrade::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->paginate($perPage);
    }
}
