<?php

namespace App\Providers;

use App\Http\Requests\Auth\RegisterRequest;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpFoundation\Response;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('registration', static fn (Request $request): Limit => Limit::perMinute(
            RegisterRequest::MAX_REQUESTS_PER_MINUTE
        )
            ->by((string) $request->ip())
            ->response(static fn (): JsonResponse => response()->json(
                ['message' => __('auth.rate_limited')],
                Response::HTTP_TOO_MANY_REQUESTS
            )));
    }
}
