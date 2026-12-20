<?php

declare(strict_types=1);

namespace App\Http\Resources\Rfq;

use App\Enums\QuotationSide;
use App\Enums\QuotationStatus;
use App\Enums\RfqStatus;
use App\Enums\RoleCode;
use App\Models\Quotation;
use App\Models\Rfq;
use App\Models\User;
use App\Support\DecimalQuantity;
use App\Support\VndMoney;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource JSON chi tiết cho một RFQ theo vai trò (S4-02b).
 * Tuyệt đối không lộ thông tin liên hệ trước S4-06b (BR23), tọa độ bè (NFR15) hay cột nội bộ.
 *
 * @mixin Rfq
 */
final class RfqDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Rfq $rfq */
        $rfq = $this->resource;
        $user = $request->user();
        $viewerSide = ($user instanceof User && $user->hasRole(RoleCode::Trader)) ? 'buyer' : 'seller';

        $listing = $rfq->listing;
        $listingArea = $listing?->area;
        $species = $rfq->species;
        $sizeGrade = $rfq->sizeGrade;

        $counterparty = null;
        if ($viewerSide === 'buyer') {
            $farm = $rfq->sellerFarm;
            $farmArea = $farm?->area;
            if ($farm !== null) {
                $counterparty = [
                    'type' => 'seller_farm',
                    'id' => $farm->id,
                    'name' => $farm->name,
                    'verification_status' => $farm->verification_status->value,
                    'area' => $farmArea === null ? null : [
                        'id' => $farmArea->id,
                        'code' => $farmArea->code,
                        'name' => $farmArea->name,
                        'level' => $farmArea->level->value,
                    ],
                ];
            }
        } else {
            $buyer = $rfq->buyer;
            if ($buyer !== null) {
                $counterparty = [
                    'type' => 'buyer',
                    'id' => $buyer->id,
                    'full_name' => $buyer->full_name,
                    'business_name' => $buyer->traderProfile?->business_name,
                ];
            }
        }

        $now = now();
        $isExpired = $rfq->isEffectivelyExpired($now);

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
            'deadline_at' => $rfq->resolveDeadlineAt()?->toISOString(),
            'close_reason' => $rfq->close_reason,
            'closed_at' => $rfq->closed_at?->toISOString(),
            'closed_by_side' => $rfq->resolveClosedBySide(),
            'note' => $rfq->note,
            'status' => $rfq->status->value,
            'display_status' => $rfq->resolveDisplayStatus($now),
            'is_expired' => $isExpired,
            'sent_at' => $rfq->sent_at?->toISOString(),
            'created_at' => $rfq->created_at?->toISOString(),
            'updated_at' => $rfq->updated_at?->toISOString(),
            'viewer_side' => $viewerSide,
            'turn' => $rfq->resolveEffectiveTurn($now),
            'can_view_contact' => $rfq->status === RfqStatus::Accepted,
            'order_id' => $rfq->relationLoaded('order') ? $rfq->order?->id : null,
            'agreement' => $this->resolveAgreement($rfq),
            'quotations' => $rfq->relationLoaded('quotations')
                ? QuotationResource::collection($rfq->quotations)->resolve($request)
                : [],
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
            'counterparty' => $counterparty,
        ];
    }

    /**
     * Suy ra bản chụp điều kiện thỏa thuận trực tiếp từ phiên bản quotation accepted (không lưu bản sao).
     *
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
