<?php

declare(strict_types=1);

namespace App\Http\Controllers\Supply;

use App\Http\Requests\Supply\StoreSupplyImagesRequest;
use App\Http\Requests\Supply\UpdateSupplyImageRequest;
use App\Http\Resources\Supply\SupplyImageResource;
use App\Models\SupplyImage;
use App\Models\SupplyListing;
use App\Models\User;
use App\Services\Supply\SupplyImageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

final class SupplyImageController
{
    public function store(
        StoreSupplyImagesRequest $request,
        SupplyListing $listing,
        SupplyImageService $imageService,
    ): JsonResponse {
        $result = $imageService->uploadImages($listing, $request->toData());

        return SupplyImageResource::collection($result->images)
            ->additional([
                'meta' => [
                    'total_images' => $result->totalImages,
                    'listing_status' => $result->listingStatus->value,
                ],
                'message' => __('supply.images_uploaded'),
            ])
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(
        UpdateSupplyImageRequest $request,
        SupplyListing $listing,
        SupplyImage $image,
        SupplyImageService $imageService,
    ): SupplyImageResource {
        $result = $imageService->updateImage($listing, $image, $request->toData());

        return (new SupplyImageResource($result->image))
            ->additional([
                'meta' => [
                    'listing_status' => $result->listingStatus->value,
                ],
                'message' => __('supply.image_updated'),
            ]);
    }

    public function destroy(
        Request $request,
        SupplyListing $listing,
        SupplyImage $image,
        SupplyImageService $imageService,
    ): Response {
        $user = $request->user();
        abort_unless($user instanceof User, Response::HTTP_UNAUTHORIZED);

        $listing->loadMissing('farm');
        Gate::forUser($user)->authorize('update', $listing);

        $imageService->deleteImage($listing, $image);

        return response()->noContent();
    }
}
