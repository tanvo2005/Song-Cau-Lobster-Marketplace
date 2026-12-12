<?php

declare(strict_types=1);

namespace App\Http\Controllers\Supply;

use App\Http\Requests\Supply\PublicSupplyListingFilterRequest;
use App\Http\Resources\Supply\PublicSupplyListingResource;
use App\Services\Supply\PublicSupplyQueryService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class PublicSupplyListingController
{
    public function __invoke(
        PublicSupplyListingFilterRequest $request,
        PublicSupplyQueryService $queryService,
    ): AnonymousResourceCollection {
        return PublicSupplyListingResource::collection(
            $queryService->paginate($request->toFilter())
        );
    }
}
