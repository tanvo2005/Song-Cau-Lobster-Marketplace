<?php

declare(strict_types=1);

namespace App\Http\Resources\Raft;

use App\Models\Raft;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource công khai rút gọn cho bè nuôi (BR24, NFR15): tuyệt đối không trả tọa độ chính xác hoặc ghi chú nội bộ.
 *
 * @mixin Raft
 */
final class RaftPublicSummaryResource extends JsonResource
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
            'code' => $raft->code,
            'name' => $raft->name,
            'area_id' => $raft->area_id,
            'area' => $area === null ? null : [
                'id' => $area->id,
                'code' => $area->code,
                'name' => $area->name,
                'level' => $area->level->value,
            ],
            'status' => $raft->status->value,
        ];
    }
}
