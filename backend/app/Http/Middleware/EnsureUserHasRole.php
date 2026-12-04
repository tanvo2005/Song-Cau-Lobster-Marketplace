<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\RoleCode;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

final class EnsureUserHasRole
{
    public function handle(
        Request $request,
        Closure $next,
        string ...$configuredRoles,
    ): Response {
        if ($configuredRoles === []) {
            throw new InvalidArgumentException(
                'At least one role code must be configured for role middleware.'
            );
        }

        $allowedRoles = array_map(
            static fn (string $role): RoleCode => RoleCode::tryFrom($role)
                ?? throw new InvalidArgumentException(
                    sprintf('Unknown role code [%s] configured for role middleware.', $role)
                ),
            $configuredRoles,
        );

        $user = $request->user();

        if (! $user instanceof User) {
            return response()->json(
                ['message' => __('auth.unauthenticated')],
                Response::HTTP_UNAUTHORIZED
            );
        }

        if (! $user->hasRole(...$allowedRoles)) {
            return response()->json(
                ['message' => __('auth.role_forbidden')],
                Response::HTTP_FORBIDDEN
            );
        }

        return $next($request);
    }
}
