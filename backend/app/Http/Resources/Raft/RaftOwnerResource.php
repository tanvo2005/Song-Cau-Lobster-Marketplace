<?php

declare(strict_types=1);

namespace App\Http\Resources\Raft;

use App\Models\Raft;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource dành riêng cho chủ hộ nuôi (endpoint /api/v1/farmer/rafts*), bao gồm tọa độ riêng tư.
 *
 * @mixin Raft
 */
final class RaftOwnerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Raft $raft */
        $raft = $this->resource;
        $area = $raft->area;

        return [
            'id' => $raft->id,
            'farm_id' => $raft->farm_id,
            'code' => $raft->code,
            'name' => $raft->name,
            'area_id' => $raft->area_id,
            'area' => $area === null ? null : [
                'id' => $area->id,
                'code' => $area->code,
                'name' => $area->name,
                'level' => $area->level->value,
            ],
            'latitude' => $raft->latitude,
            'longitude' => $raft->longitude,
            'location_visibility' => $raft->location_visibility->value,
            'status' => $raft->status->value,
            'note' => $raft->note,
            'created_at' => $raft->created_at,
            'updated_at' => $raft->updated_at,
        ];
    }
}
