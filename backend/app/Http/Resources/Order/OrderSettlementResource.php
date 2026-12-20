<?php

declare(strict_types=1);

namespace App\Http\Resources\Order;

use App\Models\OrderSettlement;
use App\Support\DecimalQuantity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin OrderSettlement
 */
final class OrderSettlementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var OrderSettlement $settlement */
        $settlement = $this->resource;

        return [
            'id' => $settlement->id,
            'order_id' => $settlement->order_id,
            'actual_weight_kg' => $settlement->actual_weight_kg !== null
                ? DecimalQuantity::normalize($settlement->actual_weight_kg)
                : null,
            'final_unit_price' => $settlement->final_unit_price,
            'adjustment_amount' => $settlement->adjustment_amount,
            'adjustment_note' => $settlement->adjustment_note,
            'final_amount' => $settlement->final_amount,
            'weighed_at' => $settlement->weighed_at?->toISOString(),
            'recorded_by' => $settlement->relationLoaded('recorder') && $settlement->recorder !== null ? [
                'id' => $settlement->recorder->id,
                'full_name' => $settlement->recorder->full_name,
            ] : null,
            'revision_no' => $settlement->revision_no,
            'updated_at' => $settlement->updated_at?->toISOString(),
        ];
    }
}
