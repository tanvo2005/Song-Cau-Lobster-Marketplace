<?php

declare(strict_types=1);

namespace App\Http\Resources\Order;

use App\Models\OrderSettlement;
use App\Models\SettlementConfirmation;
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

        $currentConfirmations = [
            'buyer' => null,
            'seller' => null,
        ];

        if ($settlement->relationLoaded('confirmations')) {
            /** @var SettlementConfirmation $conf */
            foreach ($settlement->confirmations as $conf) {
                if ($conf->revision_no === $settlement->revision_no && array_key_exists($conf->party, $currentConfirmations)) {
                    $currentConfirmations[$conf->party] = [
                        'decision' => $conf->decision,
                        'note' => $conf->note,
                        'user_name' => $conf->relationLoaded('user') ? $conf->user?->full_name : null,
                        'created_at' => $conf->created_at?->toISOString(),
                    ];
                }
            }
        }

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
            'confirmations' => $currentConfirmations,
            'updated_at' => $settlement->updated_at?->toISOString(),
        ];
    }
}
