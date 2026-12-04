<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\Auth\AuthenticatedUserResource;
use App\Services\Auth\LoginUserService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class LoginController
{
    public function __invoke(
        LoginRequest $request,
        LoginUserService $loginUserService,
    ): JsonResponse {
        $result = $loginUserService->login($request->toData());

        return (new AuthenticatedUserResource($result, __('auth.logged_in')))
            ->response()
            ->setStatusCode(Response::HTTP_OK);
    }
}
