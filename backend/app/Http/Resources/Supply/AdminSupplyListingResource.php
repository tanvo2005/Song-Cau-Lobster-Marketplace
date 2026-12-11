<?php

declare(strict_types=1);

namespace App\Http\Resources\Supply;

use App\Http\Resources\Raft\RaftPublicSummaryResource;
use App\Models\SupplyListing;
use App\Support\DecimalQuantity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SupplyListing
 */
final class AdminSupplyListingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var SupplyListing $listing */
        $listing = $this->resource;
        $farm = $listing->farm;
        $farmArea = $farm?->area;
        $area = $listing->area;
        $species = $listing->species;
        $sizeGrade = $listing->sizeGrade;
        $raft = $listing->raft;

        return [
            'id' => $listing->id,
            'farm_id' => $listing->farm_id,
            'raft_id' => $listing->raft_id,
            'species_id' => $listing->species_id,
            'size_grade_id' => $listing->size_grade_id,
            'area_id' => $listing->area_id,
            'title' => $listing->title,
            'description' => $listing->description,
            'reference_price' => $listing->reference_price,
            'expected_quantity_kg' => DecimalQuantity::normalize($listing->expected_quantity_kg),
            'available_quantity_kg' => DecimalQuantity::normalize($listing->available_quantity_kg),
            'expected_harvest_date' => $listing->expected_harvest_date?->format('Y-m-d'),
            'status' => $listing->status->value,
            'rejected_reason' => $listing->rejected_reason,
            'published_at' => $listing->published_at?->toISOString(),
            'closed_at' => $listing->closed_at?->toISOString(),
            'farm' => $farm === null ? null : [
                'id' => $farm->id,
                'name' => $farm->name,
                'representative_name' => $farm->representative_name,
                'phone' => $farm->phone,
                'address' => $farm->address,
                'area_id' => $farm->area_id,
                'area' => $farmArea === null ? null : [
                    'id' => $farmArea->id,
                    'code' => $farmArea->code,
                    'name' => $farmArea->name,
                    'level' => $farmArea->level->value,
                ],
                'verification_status' => $farm->verification_status->value,
                'verified_at' => $farm->verified_at?->toISOString(),
            ],
            'area' => $area === null ? null : [
                'id' => $area->id,
                'code' => $area->code,
                'name' => $area->name,
                'level' => $area->level->value,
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
            'raft' => $raft === null ? null : (new RaftPublicSummaryResource($raft))->resolve($request),
            'images' => SupplyImageResource::collection($listing->images)->resolve($request),
            'reviews' => $this->whenLoaded(
                'reviews',
                static fn (): array => ListingReviewResource::collection($listing->reviews)->resolve($request)
            ),
            'created_at' => $listing->created_at?->toISOString(),
            'updated_at' => $listing->updated_at?->toISOString(),
        ];
    }
}
