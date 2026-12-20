<?php

declare(strict_types=1);

namespace App\Http\Resources\B2c;

use App\Models\PurchaseRequest;
use App\Support\DecimalQuantity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PurchaseRequest
 */
final class PurchaseRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var PurchaseRequest $pr */
        $pr = $this->resource;

        return [
            'id' => $pr->id,
            'code' => $pr->code,
            'listing_id' => $pr->listing_id,
            'quantity_kg' => DecimalQuantity::normalize($pr->quantity_kg),
            'contact_name' => $pr->contact_name,
            'contact_phone' => $pr->contact_phone,
            'note' => $pr->note,
            'status' => $pr->status->value,
            'response_note' => $pr->response_note,
            'responded_at' => $pr->responded_at?->toISOString(),
            'created_at' => $pr->created_at?->toISOString(),
            'updated_at' => $pr->updated_at?->toISOString(),
            'listing' => $pr->relationLoaded('listing') && $pr->listing !== null ? [
                'id' => $pr->listing->id,
                'title' => $pr->listing->title,
                'reference_price' => $pr->listing->reference_price,
                'status' => $pr->listing->status->value,
                'species' => $pr->listing->relationLoaded('species') && $pr->listing->species !== null ? [
                    'id' => $pr->listing->species->id,
                    'name' => $pr->listing->species->name,
                ] : null,
                'size_grade' => $pr->listing->relationLoaded('sizeGrade') && $pr->listing->sizeGrade !== null ? [
                    'id' => $pr->listing->sizeGrade->id,
                    'name' => $pr->listing->sizeGrade->name,
                ] : null,
                'area' => $pr->listing->relationLoaded('area') && $pr->listing->area !== null ? [
                    'id' => $pr->listing->area->id,
                    'name' => $pr->listing->area->name,
                ] : null,
            ] : null,
            'seller_farm' => $pr->relationLoaded('sellerFarm') && $pr->sellerFarm !== null ? [
                'id' => $pr->sellerFarm->id,
                'name' => $pr->sellerFarm->name,
                'verification_status' => $pr->sellerFarm->verification_status->value,
            ] : null,
        ];
    }
}
