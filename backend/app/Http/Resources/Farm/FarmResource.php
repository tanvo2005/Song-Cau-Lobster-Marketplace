<?php

declare(strict_types=1);

namespace App\Http\Resources\Farm;

use App\Models\Farm;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Farm
 */
final class FarmResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Farm $farm */
        $farm = $this->resource;
        $area = $farm->area;

        return [
            'id' => $farm->id,
            'name' => $farm->name,
            'representative_name' => $farm->representative_name,
            'phone' => $farm->phone,
            'address' => $farm->address,
            'area_id' => $farm->area_id,
            'area' => $area === null ? null : [
                'id' => $area->id,
                'code' => $area->code,
                'name' => $area->name,
                'level' => $area->level->value,
            ],
            'description' => $farm->description,
            'verification_status' => $farm->verification_status->value,
            'verified_at' => $farm->verified_at,
            'created_at' => $farm->created_at,
            'updated_at' => $farm->updated_at,
        ];
    }
}
