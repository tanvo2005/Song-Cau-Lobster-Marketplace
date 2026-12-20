<?php

declare(strict_types=1);

namespace App\Http\Resources\Rfq;

use App\Models\Rfq;
use App\Support\DecimalQuantity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource JSON riêng cho Admin xem danh sách RFQ chỉ đọc (S4-A1, ADR-0006 §19).
 * Không trả SĐT, email, địa chỉ, tọa độ bè, closed_by hay user id nội bộ.
 *
 * @mixin Rfq
 */
final class AdminRfqSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Rfq $rfq */
        $rfq = $this->resource;
        $now = now();
        $farm = $rfq->sellerFarm;
        $farmArea = $farm?->area;
        $buyer = $rfq->buyer;
        $listing = $rfq->listing;
        $species = $rfq->species;
        $sizeGrade = $rfq->sizeGrade;
        $latest = $rfq->relationLoaded('latestQuotation') ? $rfq->latestQuotation : null;

        return [
            'id' => $rfq->id,
            'code' => $rfq->code,
            'status' => $rfq->status->value,
            'display_status' => $rfq->resolveDisplayStatus($now),
            'is_expired' => $rfq->isEffectivelyExpired($now),
            'requested_quantity_kg' => DecimalQuantity::normalize($rfq->requested_quantity_kg),
            'target_unit_price' => $rfq->target_unit_price,
            'needed_by_date' => $rfq->needed_by_date?->format('Y-m-d'),
            'deadline_at' => $rfq->resolveDeadlineAt()?->toISOString(),
            'closed_at' => $rfq->closed_at?->toISOString(),
            'closed_by_side' => $rfq->resolveClosedBySide(),
            'sent_at' => $rfq->sent_at?->toISOString(),
            'created_at' => $rfq->created_at?->toISOString(),
            'updated_at' => $rfq->updated_at?->toISOString(),
            'seller_farm' => $farm === null ? null : [
                'id' => $farm->id,
                'name' => $farm->name,
                'verification_status' => $farm->verification_status->value,
                'area' => $farmArea === null ? null : [
                    'id' => $farmArea->id,
                    'code' => $farmArea->code,
                    'name' => $farmArea->name,
                    'level' => $farmArea->level->value,
                ],
            ],
            'buyer' => $buyer === null ? null : [
                'display_name' => $buyer->full_name,
                'business_name' => $buyer->traderProfile?->business_name,
            ],
            'listing' => $listing === null ? null : [
                'id' => $listing->id,
                'title' => $listing->title,
                'status' => $listing->status->value,
            ],
            'species' => $species === null ? null : [
                'id' => $species->id,
                'code' => $species->code,
                'name' => $species->name,
            ],
            'size_grade' => $sizeGrade === null ? null : [
                'id' => $sizeGrade->id,
                'code' => $sizeGrade->code,
                'name' => $sizeGrade->name,
            ],
            'latest_quotation' => $latest === null ? null : [
                'version_no' => $latest->version_no,
                'proposer_side' => $latest->proposer_side->value,
                'unit_price' => $latest->unit_price,
                'quantity_kg' => DecimalQuantity::normalize($latest->quantity_kg),
                'status' => $latest->status->value,
                'valid_until' => $latest->valid_until?->toISOString(),
            ],
        ];
    }
}
