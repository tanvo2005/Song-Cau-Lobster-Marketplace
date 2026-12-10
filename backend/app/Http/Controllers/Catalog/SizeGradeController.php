<?php

declare(strict_types=1);

namespace App\Http\Controllers\Catalog;

use App\Http\Requests\Catalog\ListCatalogRequest;
use App\Http\Resources\Catalog\SizeGradeResource;
use App\Services\Catalog\CatalogService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class SizeGradeController
{
    public function __invoke(
        ListCatalogRequest $request,
        CatalogService $catalogService,
    ): AnonymousResourceCollection {
        return SizeGradeResource::collection(
            $catalogService->listActiveSizeGrades($request->perPage())
        );
    }
}
