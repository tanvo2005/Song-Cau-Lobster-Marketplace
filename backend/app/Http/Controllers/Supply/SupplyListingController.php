<?php

declare(strict_types=1);

namespace App\Http\Controllers\Supply;

use App\Http\Requests\Supply\ListSupplyListingsRequest;
use App\Http\Requests\Supply\ReopenSupplyListingRequest;
use App\Http\Requests\Supply\StoreSupplyListingRequest;
use App\Http\Requests\Supply\UpdateSupplyListingQuantityRequest;
use App\Http\Requests\Supply\UpdateSupplyListingRequest;
use App\Http\Resources\Supply\SupplyListingResource;
use App\Models\SupplyListing;
use App\Models\User;
use App\Services\Supply\SupplyListingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

final class SupplyListingController
{
    public function index(
        ListSupplyListingsRequest $request,
        SupplyListingService $listingService,
    ): AnonymousResourceCollection {
        $user = $this->authenticatedUser($request);

        return SupplyListingResource::collection(
            $listingService->listOwnedListings($user, $request->toFilter())
        );
    }

    public function store(
        StoreSupplyListingRequest $request,
        SupplyListingService $listingService,
    ): JsonResponse {
        $user = $this->authenticatedUser($request);
        Gate::forUser($user)->authorize('create', SupplyListing::class);

        $listing = $listingService->createListing($user, $request->toData());

        return (new SupplyListingResource($listing))
            ->additional(['message' => __('supply.created')])
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(
        Request $request,
        SupplyListing $listing,
        SupplyListingService $listingService,
    ): SupplyListingResource {
        $user = $this->authenticatedUser($request);
        $listing->loadMissing('farm');
        Gate::forUser($user)->authorize('view', $listing);

        return new SupplyListingResource($listingService->getListing($listing));
    }

    public function update(
        UpdateSupplyListingRequest $request,
        SupplyListing $listing,
        SupplyListingService $listingService,
    ): SupplyListingResource {
        $updated = $listingService->updateListing($listing, $request->toData());

        return (new SupplyListingResource($updated))
            ->additional(['message' => __('supply.updated')]);
    }

    public function destroy(
        Request $request,
        SupplyListing $listing,
        SupplyListingService $listingService,
    ): Response {
        $user = $this->authenticatedUser($request);
        $listing->loadMissing('farm');
        Gate::forUser($user)->authorize('delete', $listing);

        $listingService->deleteListing($listing);

        return response()->noContent();
    }

    public function updateQuantity(
        UpdateSupplyListingQuantityRequest $request,
        SupplyListing $listing,
        SupplyListingService $listingService,
    ): SupplyListingResource {
        $updated = $listingService->updateQuantity($listing, $request->toData());

        return (new SupplyListingResource($updated))
            ->additional(['message' => __('supply.quantity_updated')]);
    }

    public function submit(
        Request $request,
        SupplyListing $listing,
        SupplyListingService $listingService,
    ): SupplyListingResource {
        $user = $this->authenticatedUser($request);
        $listing->loadMissing('farm');
        Gate::forUser($user)->authorize('update', $listing);

        $updated = $listingService->submitListing($listing);

        return (new SupplyListingResource($updated))
            ->additional(['message' => __('supply.submitted')]);
    }

    public function markSoldOut(
        Request $request,
        SupplyListing $listing,
        SupplyListingService $listingService,
    ): SupplyListingResource {
        $user = $this->authenticatedUser($request);
        $listing->loadMissing('farm');
        Gate::forUser($user)->authorize('update', $listing);

        $updated = $listingService->markSoldOut($listing);

        return (new SupplyListingResource($updated))
            ->additional(['message' => __('supply.marked_sold_out')]);
    }

    public function reopen(
        ReopenSupplyListingRequest $request,
        SupplyListing $listing,
        SupplyListingService $listingService,
    ): SupplyListingResource {
        $updated = $listingService->reopenListing($listing, $request->toData());

        return (new SupplyListingResource($updated))
            ->additional(['message' => __('supply.reopened')]);
    }

    public function close(
        Request $request,
        SupplyListing $listing,
        SupplyListingService $listingService,
    ): SupplyListingResource {
        $user = $this->authenticatedUser($request);
        $listing->loadMissing('farm');
        Gate::forUser($user)->authorize('update', $listing);

        $updated = $listingService->closeListing($listing);

        return (new SupplyListingResource($updated))
            ->additional(['message' => __('supply.closed')]);
    }

    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, Response::HTTP_UNAUTHORIZED);

        return $user;
    }
}
