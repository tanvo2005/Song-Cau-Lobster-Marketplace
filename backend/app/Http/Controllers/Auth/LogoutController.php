<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Requests\Auth\LogoutRequest;
use App\Http\Resources\Auth\LogoutResponseResource;
use App\Models\User;
use App\Services\Auth\LogoutUserService;
use Illuminate\Http\JsonResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

final class LogoutController
{
    public function __invoke(
        LogoutRequest $request,
        LogoutUserService $logoutUserService,
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user instanceof User, Response::HTTP_UNAUTHORIZED);

        /** @var mixed $token */
        $token = $user->currentAccessToken();
        abort_unless($token instanceof PersonalAccessToken, Response::HTTP_UNAUTHORIZED);

        $logoutUserService->logout($token);

        return (new LogoutResponseResource)
            ->response()
            ->setStatusCode(Response::HTTP_OK);
    }
}
