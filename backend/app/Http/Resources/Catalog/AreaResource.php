<?php

declare(strict_types=1);

namespace App\Http\Resources\Catalog;

use App\Models\Area;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Area
 */
final class AreaResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Area $area */
        $area = $this->resource;

        return [
            'id' => $area->id,
            'parent_id' => $area->parent_id,
            'code' => $area->code,
            'name' => $area->name,
            'level' => $area->level->value,
            'latitude' => $area->latitude,
            'longitude' => $area->longitude,
            'sort_order' => $area->sort_order,
        ];
    }
}
