<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\AreaLevel;
use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AdminAreaResource;
use App\Http\Resources\Admin\AdminSizeGradeResource;
use App\Http\Resources\Admin\AdminSpeciesResource;
use App\Models\User;
use App\Services\Admin\AdminCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class AdminCatalogController extends Controller
{
    public function __construct(
        private readonly AdminCatalogService $catalogService,
    ) {}

    public function indexAreas(Request $request): JsonResponse
    {
        $items = $this->catalogService->listAreas($this->parseNullableBool($request));

        return response()->json([
            'data' => AdminAreaResource::collection($items)->resolve($request),
        ]);
    }

    public function storeArea(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'parent_id' => ['nullable', 'integer', 'exists:areas,id'],
            'code' => ['required', 'string', 'max:50', Rule::unique('areas', 'code')],
            'name' => ['required', 'string', 'max:120'],
            'level' => ['required', 'string', Rule::in(AreaLevel::values())],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:32767'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        /** @var User $admin */
        $admin = $request->user();
        $area = $this->catalogService->createArea($admin, $validated, $request->ip());

        return response()->json([
            'message' => __('admin.catalog_created'),
            'data' => (new AdminAreaResource($area))->resolve($request),
        ], 201);
    }

    public function updateArea(Request $request, string $area): JsonResponse
    {
        $ignoreId = ctype_digit($area) ? (int) $area : null;
        $validated = $request->validate([
            'parent_id' => ['sometimes', 'nullable', 'integer', 'exists:areas,id'],
            'code' => ['sometimes', 'required', 'string', 'max:50', Rule::unique('areas', 'code')->ignore($ignoreId)],
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'level' => ['sometimes', 'required', 'string', Rule::in(AreaLevel::values())],
            'latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:32767'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        /** @var User $admin */
        $admin = $request->user();
        $updated = $this->catalogService->updateArea($admin, $area, $validated, $request->ip());

        return response()->json([
            'message' => __('admin.catalog_updated'),
            'data' => (new AdminAreaResource($updated))->resolve($request),
        ]);
    }

    public function indexSpecies(Request $request): JsonResponse
    {
        $items = $this->catalogService->listSpecies($this->parseNullableBool($request));

        return response()->json([
            'data' => AdminSpeciesResource::collection($items)->resolve($request),
        ]);
    }

    public function storeSpecies(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('lobster_species', 'code')],
            'name' => ['required', 'string', 'max:120'],
            'scientific_name' => ['nullable', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:32767'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        /** @var User $admin */
        $admin = $request->user();
        $species = $this->catalogService->createSpecies($admin, $validated, $request->ip());

        return response()->json([
            'message' => __('admin.catalog_created'),
            'data' => (new AdminSpeciesResource($species))->resolve($request),
        ], 201);
    }

    public function updateSpecies(Request $request, string $species): JsonResponse
    {
        $ignoreId = ctype_digit($species) ? (int) $species : null;
        $validated = $request->validate([
            'code' => ['sometimes', 'required', 'string', 'max:50', Rule::unique('lobster_species', 'code')->ignore($ignoreId)],
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'scientific_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:32767'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        /** @var User $admin */
        $admin = $request->user();
        $updated = $this->catalogService->updateSpecies($admin, $species, $validated, $request->ip());

        return response()->json([
            'message' => __('admin.catalog_updated'),
            'data' => (new AdminSpeciesResource($updated))->resolve($request),
        ]);
    }

    public function indexSizeGrades(Request $request): JsonResponse
    {
        $items = $this->catalogService->listSizeGrades($this->parseNullableBool($request));

        return response()->json([
            'data' => AdminSizeGradeResource::collection($items)->resolve($request),
        ]);
    }

    public function storeSizeGrade(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', Rule::unique('size_grades', 'code')],
            'name' => ['required', 'string', 'max:120'],
            'min_weight_g' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'max_weight_g' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:32767'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        /** @var User $admin */
        $admin = $request->user();
        $grade = $this->catalogService->createSizeGrade($admin, $validated, $request->ip());

        return response()->json([
            'message' => __('admin.catalog_created'),
            'data' => (new AdminSizeGradeResource($grade))->resolve($request),
        ], 201);
    }

    public function updateSizeGrade(Request $request, string $sizeGrade): JsonResponse
    {
        $ignoreId = ctype_digit($sizeGrade) ? (int) $sizeGrade : null;
        $validated = $request->validate([
            'code' => ['sometimes', 'required', 'string', 'max:50', Rule::unique('size_grades', 'code')->ignore($ignoreId)],
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'min_weight_g' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100000'],
            'max_weight_g' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100000'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:32767'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        /** @var User $admin */
        $admin = $request->user();
        $updated = $this->catalogService->updateSizeGrade($admin, $sizeGrade, $validated, $request->ip());

        return response()->json([
            'message' => __('admin.catalog_updated'),
            'data' => (new AdminSizeGradeResource($updated))->resolve($request),
        ]);
    }

    private function parseNullableBool(Request $request): ?bool
    {
        if (! $request->has('is_active') || $request->input('is_active') === '') {
            return null;
        }

        return filter_var($request->input('is_active'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    }
}
