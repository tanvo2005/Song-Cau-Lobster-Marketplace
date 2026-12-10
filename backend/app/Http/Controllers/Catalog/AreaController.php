<?php

declare(strict_types=1);

namespace App\Http\Controllers\Catalog;

use App\Http\Requests\Catalog\ListAreasRequest;
use App\Http\Resources\Catalog\AreaResource;
use App\Services\Catalog\CatalogService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class AreaController
{
    public function __invoke(
        ListAreasRequest $request,
        CatalogService $catalogService,
    ): AnonymousResourceCollection {
        return AreaResource::collection(
            $catalogService->listActiveAreas($request->toFilter())
        );
    }
}
