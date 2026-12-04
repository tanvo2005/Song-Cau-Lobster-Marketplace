<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\Auth\AuthenticatedUserResource;
use App\Services\Auth\RegisterUserService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class RegisterController
{
    public function __invoke(
        RegisterRequest $request,
        RegisterUserService $registerUserService,
    ): JsonResponse {
        $result = $registerUserService->register($request->toData());

        return (new AuthenticatedUserResource($result, __('auth.registered')))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
