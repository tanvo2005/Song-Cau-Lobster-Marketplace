<?php

declare(strict_types=1);

namespace App\Http\Controllers\Catalog;

use App\Http\Requests\Catalog\ListCatalogRequest;
use App\Http\Resources\Catalog\LobsterSpeciesResource;
use App\Services\Catalog\CatalogService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class LobsterSpeciesController
{
    public function __invoke(
        ListCatalogRequest $request,
        CatalogService $catalogService,
    ): AnonymousResourceCollection {
        return LobsterSpeciesResource::collection(
            $catalogService->listActiveSpecies($request->perPage())
        );
    }
}
