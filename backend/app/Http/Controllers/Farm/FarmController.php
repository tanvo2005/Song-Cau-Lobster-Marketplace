<?php

declare(strict_types=1);

namespace App\Http\Controllers\Farm;

use App\Http\Requests\Farm\StoreFarmRequest;
use App\Http\Requests\Farm\UpdateFarmRequest;
use App\Http\Resources\Farm\FarmResource;
use App\Models\Farm;
use App\Models\User;
use App\Services\Farm\FarmService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

final class FarmController
{
    public function show(Request $request, FarmService $farmService): FarmResource
    {
        $user = $this->authenticatedUser($request);
        $farm = $farmService->getOwnedFarm($user);
        Gate::forUser($user)->authorize('view', $farm);

        return new FarmResource($farm);
    }

    public function store(StoreFarmRequest $request, FarmService $farmService): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        Gate::forUser($user)->authorize('create', Farm::class);

        $farm = $farmService->createFarm($user, $request->toData());

        return (new FarmResource($farm))
            ->additional(['message' => __('farm.created')])
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(UpdateFarmRequest $request, FarmService $farmService): FarmResource
    {
        $user = $this->authenticatedUser($request);
        $farm = $farmService->getOwnedFarm($user);
        Gate::forUser($user)->authorize('update', $farm);

        $updatedFarm = $farmService->updateFarm($farm, $request->toData());

        return (new FarmResource($updatedFarm))
            ->additional(['message' => __('farm.updated')]);
    }

    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, Response::HTTP_UNAUTHORIZED);

        return $user;
    }
}
