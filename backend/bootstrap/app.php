<?php

declare(strict_types=1);

use App\Enums\UserStatus;
use App\Exceptions\Auth\AccountStatusException;
use App\Exceptions\Auth\InvalidCredentialsException;
use App\Exceptions\Domain\BusinessConflictException;
use App\Exceptions\Domain\ResourceNotFoundException;
use App\Exceptions\Domain\ServiceTemporarilyUnavailableException;
use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\EnsureUserHasRole;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'active' => EnsureActiveAccount::class,
            'role' => EnsureUserHasRole::class,
        ]);
        $middleware->redirectGuestsTo(
            static fn (Request $request): ?string => $request->is('api/*')
                ? null
                : route('login')
        );
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(
            static function (ValidationException $exception, Request $request) {
                if (! $request->is('api/*')) {
                    return null;
                }

                return response()->json([
                    'message' => __('validation.invalid'),
                    'errors' => $exception->errors(),
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        );

        $exceptions->render(
            static function (AuthenticationException $exception, Request $request) {
                if (! $request->is('api/*')) {
                    return null;
                }

                return response()->json(
                    ['message' => __('auth.unauthenticated')],
                    Response::HTTP_UNAUTHORIZED
                );
            }
        );

        $exceptions->render(
            static function (InvalidCredentialsException $exception, Request $request) {
                if (! $request->is('api/*')) {
                    return null;
                }

                return response()->json(
                    ['message' => __('auth.invalid_credentials')],
                    Response::HTTP_UNAUTHORIZED
                );
            }
        );

        $exceptions->render(
            static function (AccountStatusException $exception, Request $request) {
                if (! $request->is('api/*')) {
                    return null;
                }

                $message = match ($exception->status) {
                    UserStatus::Locked => __('auth.account_locked'),
                    UserStatus::Pending => __('auth.account_pending'),
                    UserStatus::Active => __('auth.inactive_account'),
                };

                return response()->json(
                    ['message' => $message],
                    Response::HTTP_FORBIDDEN
                );
            }
        );

        $exceptions->render(
            static function (AuthorizationException|AccessDeniedHttpException $exception, Request $request) {
                if (! $request->is('api/*')) {
                    return null;
                }

                return response()->json(
                    ['message' => __('auth.role_forbidden')],
                    Response::HTTP_FORBIDDEN
                );
            }
        );

        $exceptions->render(
            static function (ResourceNotFoundException $exception, Request $request) {
                if (! $request->is('api/*')) {
                    return null;
                }

                return response()->json(
                    ['message' => $exception->getMessage()],
                    Response::HTTP_NOT_FOUND
                );
            }
        );

        $exceptions->render(
            static function (BusinessConflictException $exception, Request $request) {
                if (! $request->is('api/*')) {
                    return null;
                }

                return response()->json(
                    ['message' => $exception->getMessage()],
                    Response::HTTP_CONFLICT
                );
            }
        );

        $exceptions->dontReport([
            ServiceTemporarilyUnavailableException::class,
        ]);

        $exceptions->render(
            static function (ServiceTemporarilyUnavailableException $exception, Request $request) {
                if (! $request->is('api/*')) {
                    return null;
                }

                return response()->json(
                    ['message' => $exception->getMessage()],
                    Response::HTTP_SERVICE_UNAVAILABLE
                );
            }
        );

        $exceptions->render(
            static function (NotFoundHttpException $exception, Request $request) {
                if (! $request->is('api/*')) {
                    return null;
                }

                if (! $exception->getPrevious() instanceof ModelNotFoundException) {
                    return null;
                }

                return response()->json(
                    ['message' => __('validation.not_found')],
                    Response::HTTP_NOT_FOUND
                );
            }
        );

        $exceptions->shouldRenderJsonWhen(
            static fn (Request $request, Throwable $exception): bool => $request->is('api/*')
                || $request->expectsJson()
        );
    })->create();
