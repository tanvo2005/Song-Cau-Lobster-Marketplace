<?php

declare(strict_types=1);

namespace App\Http\Resources\Supply;

use App\Models\SupplyImage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin SupplyImage
 */
final class SupplyImageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var SupplyImage $image */
        $image = $this->resource;
        $disk = (string) config('uploads.supply_images.disk', 'public');

        return [
            'id' => $image->id,
            'listing_id' => $image->listing_id,
            'url' => Storage::disk($disk)->url($image->url),
            'sort_order' => $image->sort_order,
            'is_cover' => $image->is_cover,
            'created_at' => $image->created_at?->toISOString(),
        ];
    }
}
