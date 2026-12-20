<?php

declare(strict_types=1);

namespace App\Http\Resources\Rfq;

use App\Models\Quotation;
use App\Support\DecimalQuantity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource JSON riêng cho Admin đọc một phiên bản báo giá (S4-A1, ADR-0006 §19).
 * Tuyệt đối không trả user id nội bộ (proposed_by/responded_by), SĐT, email, địa chỉ hay accepted_rfq_id.
 *
 * @mixin Quotation
 */
final class AdminQuotationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Quotation $quotation */
        $quotation = $this->resource;

        return [
            'id' => $quotation->id,
            'version_no' => $quotation->version_no,
            'proposer_side' => $quotation->proposer_side->value,
            'proposer_display_name' => $quotation->proposer?->full_name,
            'unit_price' => $quotation->unit_price,
            'quantity_kg' => DecimalQuantity::normalize($quotation->quantity_kg),
            'delivery_terms' => $quotation->delivery_terms,
            'payment_terms' => $quotation->payment_terms,
            'delivery_date' => $quotation->delivery_date?->format('Y-m-d'),
            'note' => $quotation->note,
            'valid_until' => $quotation->valid_until?->toISOString(),
            'status' => $quotation->status->value,
            'reject_reason' => $quotation->reject_reason,
            'responded_at' => $quotation->responded_at?->toISOString(),
            'created_at' => $quotation->created_at?->toISOString(),
        ];
    }
}
