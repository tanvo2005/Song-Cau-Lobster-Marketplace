<?php

declare(strict_types=1);

namespace App\Http\Resources\Rfq;

use App\Models\Rfq;
use App\Support\DecimalQuantity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource JSON cho RFQ (S4-01).
 * Tuyệt đối không trả tọa độ bè, số điện thoại/địa chỉ/email riêng tư.
 *
 * @mixin Rfq
 */
final class RfqResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Rfq $rfq */
        $rfq = $this->resource;
        $listing = $rfq->listing;
        $species = $rfq->species;
        $sizeGrade = $rfq->sizeGrade;
        $farm = $rfq->sellerFarm;
        $farmArea = $farm?->area;
        $buyer = $rfq->buyer;
        $traderProfile = $buyer?->traderProfile;

        return [
            'id' => $rfq->id,
            'code' => $rfq->code,
            'listing_id' => $rfq->listing_id,
            'buyer_id' => $rfq->buyer_id,
            'seller_farm_id' => $rfq->seller_farm_id,
            'species_id' => $rfq->species_id,
            'size_grade_id' => $rfq->size_grade_id,
            'requested_quantity_kg' => DecimalQuantity::normalize($rfq->requested_quantity_kg),
            'target_unit_price' => $rfq->target_unit_price,
            'needed_by_date' => $rfq->needed_by_date?->format('Y-m-d'),
            'expires_at' => $rfq->expires_at?->toISOString(),
            'note' => $rfq->note,
            'status' => $rfq->status->value,
            'sent_at' => $rfq->sent_at?->toISOString(),
            'created_at' => $rfq->created_at?->toISOString(),
            'updated_at' => $rfq->updated_at?->toISOString(),
            'listing' => $listing === null ? null : [
                'id' => $listing->id,
                'title' => $listing->title,
                'reference_price' => $listing->reference_price,
                'available_quantity_kg' => DecimalQuantity::normalize($listing->available_quantity_kg),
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
                'min_weight_g' => $sizeGrade->min_weight_g,
                'max_weight_g' => $sizeGrade->max_weight_g,
            ],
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
                'id' => $buyer->id,
                'full_name' => $buyer->full_name,
                'business_name' => $traderProfile?->business_name,
            ],
        ];
    }
}
