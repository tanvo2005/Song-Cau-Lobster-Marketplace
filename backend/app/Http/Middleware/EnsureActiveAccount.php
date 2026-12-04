<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureActiveAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return response()->json(
                ['message' => __('auth.unauthenticated')],
                Response::HTTP_UNAUTHORIZED
            );
        }

        if (! $user->isActive()) {
            return new JsonResponse(
                ['message' => __('auth.inactive_account')],
                Response::HTTP_FORBIDDEN
            );
        }

        return $next($request);
    }
}
