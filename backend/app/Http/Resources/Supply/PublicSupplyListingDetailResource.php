<?php

declare(strict_types=1);

namespace App\Http\Resources\Supply;

use App\Models\SupplyImage;
use App\Models\SupplyListing;
use App\Support\DecimalQuantity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * Resource công khai cho chi tiết tin đăng nguồn cung (S3-02).
 * Tuyệt đối không trả tọa độ bè, thông tin liên hệ hộ nuôi, tài liệu xác minh hay cờ sở hữu.
 *
 * @mixin SupplyListing
 */
final class PublicSupplyListingDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var SupplyListing $listing */
        $listing = $this->resource;
        $area = $listing->area;
        $species = $listing->species;
        $sizeGrade = $listing->sizeGrade;
        $farm = $listing->farm;
        $farmArea = $farm?->area;

        /** @var SupplyImage|null $cover */
        $cover = $listing->images->firstWhere('is_cover', true) ?? $listing->images->first();
        $disk = (string) config('uploads.supply_images.disk', 'public');

        return [
            'id' => $listing->id,
            'title' => $listing->title,
            'description' => $listing->description,
            'reference_price' => $listing->reference_price,
            'expected_quantity_kg' => DecimalQuantity::normalize($listing->expected_quantity_kg),
            'available_quantity_kg' => DecimalQuantity::normalize($listing->available_quantity_kg),
            'expected_harvest_date' => $listing->expected_harvest_date?->format('Y-m-d'),
            'status' => $listing->status->value,
            'published_at' => $listing->published_at?->toISOString(),
            'updated_at' => $listing->updated_at?->toISOString(),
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
                'scientific_name' => $species->scientific_name,
            ],
            'size_grade' => $sizeGrade === null ? null : [
                'id' => $sizeGrade->id,
                'code' => $sizeGrade->code,
                'name' => $sizeGrade->name,
                'min_weight_g' => $sizeGrade->min_weight_g,
                'max_weight_g' => $sizeGrade->max_weight_g,
            ],
            'farm' => $farm === null ? null : [
                'id' => $farm->id,
                'name' => $farm->name,
                'description' => $farm->description,
                'verification_status' => $farm->verification_status->value,
                'verified_at' => $farm->verified_at?->toISOString(),
                'area' => $farmArea === null ? null : [
                    'id' => $farmArea->id,
                    'code' => $farmArea->code,
                    'name' => $farmArea->name,
                    'level' => $farmArea->level->value,
                ],
            ],
            'cover_image' => $cover === null ? null : [
                'id' => $cover->id,
                'url' => Storage::disk($disk)->url($cover->url),
            ],
            'images' => SupplyImageResource::collection($listing->images)->resolve($request),
        ];
    }
}
