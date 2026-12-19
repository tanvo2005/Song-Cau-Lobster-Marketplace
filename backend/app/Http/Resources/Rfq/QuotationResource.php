<?php

declare(strict_types=1);

namespace App\Http\Resources\Rfq;

use App\Models\Quotation;
use App\Support\DecimalQuantity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource JSON cho một phiên bản báo giá / đề xuất điều chỉnh (S4-03b).
 * Tuyệt đối không lộ thông tin liên hệ (BR23), tọa độ bè (NFR15) hay cột nội bộ.
 *
 * @mixin Quotation
 */
final class QuotationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Quotation $quotation */
        $quotation = $this->resource;
        $proposer = $quotation->proposer;

        return [
            'id' => $quotation->id,
            'rfq_id' => $quotation->rfq_id,
            'version_no' => $quotation->version_no,
            'proposer_side' => $quotation->proposer_side->value,
            'unit_price' => $quotation->unit_price,
            'quantity_kg' => DecimalQuantity::normalize($quotation->quantity_kg),
            'delivery_terms' => $quotation->delivery_terms,
            'payment_terms' => $quotation->payment_terms,
            'delivery_date' => $quotation->delivery_date?->format('Y-m-d'),
            'note' => $quotation->note,
            'valid_until' => $quotation->valid_until?->toISOString(),
            'status' => $quotation->status->value,
            'proposed_by' => $proposer === null ? null : [
                'id' => $proposer->id,
                'full_name' => $proposer->full_name,
            ],
            'responded_at' => $quotation->responded_at?->toISOString(),
            'reject_reason' => $quotation->reject_reason,
            'created_at' => $quotation->created_at?->toISOString(),
        ];
    }
}
