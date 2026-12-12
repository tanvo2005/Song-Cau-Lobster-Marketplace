<?php

declare(strict_types=1);

namespace App\Http\Controllers\Supply;

use App\Http\Requests\Supply\PublicSupplyListingFilterRequest;
use App\Http\Resources\Supply\PublicSupplyListingDetailResource;
use App\Http\Resources\Supply\PublicSupplyListingResource;
use App\Services\Supply\PublicSupplyQueryService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class PublicSupplyListingController
{
    public function index(
        PublicSupplyListingFilterRequest $request,
        PublicSupplyQueryService $queryService,
    ): AnonymousResourceCollection {
        return PublicSupplyListingResource::collection(
            $queryService->paginate($request->toFilter())
        );
    }

    public function show(
        string $listing,
        PublicSupplyQueryService $queryService,
    ): PublicSupplyListingDetailResource {
        return new PublicSupplyListingDetailResource(
            $queryService->findOpenOrFail($listing)
        );
    }
}
