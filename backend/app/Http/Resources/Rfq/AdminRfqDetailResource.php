<?php

declare(strict_types=1);

namespace App\Http\Resources\Rfq;

use App\Data\Rfq\AdminRfqDetailData;
use App\Enums\QuotationSide;
use App\Enums\QuotationStatus;
use App\Enums\RfqStatus;
use App\Models\Quotation;
use App\Models\Rfq;
use App\Support\DecimalQuantity;
use App\Support\VndMoney;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource JSON riêng cho Admin xem chi tiết RFQ & dòng thời gian thương lượng chỉ đọc (S4-A1, ADR-0006 §19).
 * Tuyệt đối không trả SĐT, email, địa chỉ, tọa độ bè, closed_by hay user id nội bộ.
 *
 * @property AdminRfqDetailData $resource
 */
final class AdminRfqDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var AdminRfqDetailData $detail */
        $detail = $this->resource;
        $rfq = $detail->rfq;
        $now = now();

        $farm = $rfq->sellerFarm;
        $farmArea = $farm?->area;
        $buyer = $rfq->buyer;
        $listing = $rfq->listing;
        $listingArea = $listing?->area;
        $species = $rfq->species;
        $sizeGrade = $rfq->sizeGrade;

        return [
            'id' => $rfq->id,
            'code' => $rfq->code,
            'status' => $rfq->status->value,
            'display_status' => $rfq->resolveDisplayStatus($now),
            'is_expired' => $rfq->isEffectivelyExpired($now),
            'requested_quantity_kg' => DecimalQuantity::normalize($rfq->requested_quantity_kg),
            'target_unit_price' => $rfq->target_unit_price,
            'needed_by_date' => $rfq->needed_by_date?->format('Y-m-d'),
            'expires_at' => $rfq->expires_at?->toISOString(),
            'deadline_at' => $rfq->resolveDeadlineAt()?->toISOString(),
            'note' => $rfq->note,
            'close_reason' => $rfq->close_reason,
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
                'reference_price' => $listing->reference_price,
                'available_quantity_kg' => DecimalQuantity::normalize($listing->available_quantity_kg),
                'status' => $listing->status->value,
                'area' => $listingArea === null ? null : [
                    'id' => $listingArea->id,
                    'code' => $listingArea->code,
                    'name' => $listingArea->name,
                    'level' => $listingArea->level->value,
                ],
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
            'quotations' => $rfq->relationLoaded('quotations')
                ? AdminQuotationResource::collection($rfq->quotations)->resolve($request)
                : [],
            'agreement' => $this->resolveAgreement($rfq),
            'timeline' => $detail->timeline,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolveAgreement(Rfq $rfq): ?array
    {
        if ($rfq->status !== RfqStatus::Accepted || ! $rfq->relationLoaded('quotations')) {
            return null;
        }

        /** @var Quotation|null $accepted */
        $accepted = $rfq->quotations->first(
            static fn (Quotation $quotation): bool => $quotation->status === QuotationStatus::Accepted
        );

        if ($accepted === null) {
            return null;
        }

        $normalizedQty = DecimalQuantity::normalize($accepted->quantity_kg);
        $confirmedBySide = $accepted->proposer_side === QuotationSide::Seller
            ? QuotationSide::Buyer->value
            : QuotationSide::Seller->value;

        return [
            'quotation_id' => $accepted->id,
            'version_no' => $accepted->version_no,
            'unit_price' => $accepted->unit_price,
            'quantity_kg' => $normalizedQty,
            'estimated_total_vnd' => VndMoney::calculateRoundedTotal($normalizedQty, $accepted->unit_price),
            'delivery_terms' => $accepted->delivery_terms,
            'payment_terms' => $accepted->payment_terms,
            'delivery_date' => $accepted->delivery_date?->format('Y-m-d'),
            'proposed_by_side' => $accepted->proposer_side->value,
            'confirmed_by_side' => $confirmedBySide,
            'confirmed_at' => $accepted->responded_at?->toISOString(),
        ];
    }
}
