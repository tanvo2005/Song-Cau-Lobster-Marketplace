<?php

declare(strict_types=1);

namespace App\Http\Resources\Supply;

use App\Models\ListingReview;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ListingReview
 */
final class ListingReviewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var ListingReview $review */
        $review = $this->resource;
        $admin = $review->admin;

        return [
            'id' => $review->id,
            'action' => $review->action->value,
            'reason' => $review->reason,
            'admin' => $admin === null ? null : [
                'id' => $admin->id,
                'full_name' => $admin->full_name,
                'email' => $admin->email,
            ],
            'created_at' => $review->created_at?->toISOString(),
        ];
    }
}
