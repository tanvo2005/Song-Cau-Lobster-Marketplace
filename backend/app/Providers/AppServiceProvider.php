<?php

declare(strict_types=1);

namespace App\Providers;

use App\Http\Requests\Auth\LoginRequest;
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
        RateLimiter::for('login', static function (Request $request): Limit {
            $email = $request->input('email');
            $normalizedEmail = is_string($email) ? strtolower(trim($email)) : '';
            $key = hash('sha256', $normalizedEmail.'|'.(string) $request->ip());

            return Limit::perMinute(LoginRequest::MAX_REQUESTS_PER_MINUTE)
                ->by($key)
                ->response(static fn (): JsonResponse => response()->json(
                    ['message' => __('auth.login_rate_limited')],
                    Response::HTTP_TOO_MANY_REQUESTS
                ));
        });

        RateLimiter::for('registration', static fn (Request $request): Limit => Limit::perMinute(
            RegisterRequest::MAX_REQUESTS_PER_MINUTE
        )
            ->by((string) $request->ip())
            ->response(static fn (): JsonResponse => response()->json(
                ['message' => __('auth.rate_limited')],
                Response::HTTP_TOO_MANY_REQUESTS
            )));

        RateLimiter::for('public-stats', static function (Request $request): Limit {
            $maxAttempts = max(1, (int) config('public_stats.rate_limit_max_attempts', 120));
            $decayMinutes = max(1, (int) config('public_stats.rate_limit_decay_minutes', 1));

            return Limit::perMinutes($decayMinutes, $maxAttempts)
                ->by('public-stats:ip:'.(string) $request->ip())
                ->response(static fn (): JsonResponse => response()->json(
                    ['message' => 'Bạn đã gửi quá nhiều yêu cầu xem thống kê. Vui lòng thử lại sau ít phút.'],
                    Response::HTTP_TOO_MANY_REQUESTS
                ));
        });

        RateLimiter::for('verification-upload', static function (Request $request): Limit {
            $maxAttempts = max(1, (int) config('uploads.verification.rate_limit_max_attempts', 10));
            $decayMinutes = max(1, (int) config('uploads.verification.rate_limit_decay_minutes', 15));
            $userId = $request->user()?->getAuthIdentifier();
            $key = $userId !== null
                ? 'verif-upload:user:'.(string) $userId
                : 'verif-upload:ip:'.(string) $request->ip();

            return Limit::perMinutes($decayMinutes, $maxAttempts)
                ->by($key)
                ->response(static fn (): JsonResponse => response()->json(
                    ['message' => __('verification.rate_limited')],
                    Response::HTTP_TOO_MANY_REQUESTS
                ));
        });

        RateLimiter::for('supply-image-upload', static function (Request $request): Limit {
            $maxAttempts = max(1, (int) config('uploads.supply_images.rate_limit_max_attempts', 30));
            $decayMinutes = max(1, (int) config('uploads.supply_images.rate_limit_decay_minutes', 10));
            $userId = $request->user()?->getAuthIdentifier();
            $key = $userId !== null
                ? 'supply-img-upload:user:'.(string) $userId
                : 'supply-img-upload:ip:'.(string) $request->ip();

            return Limit::perMinutes($decayMinutes, $maxAttempts)
                ->by($key)
                ->response(static fn (): JsonResponse => response()->json(
                    ['message' => __('supply.image_rate_limited')],
                    Response::HTTP_TOO_MANY_REQUESTS
                ));
        });

        RateLimiter::for('rfq-create', static function (Request $request): Limit {
            $maxAttempts = max(1, (int) config('rfq.create_rate_limit_max_attempts', 30));
            $decayMinutes = max(1, (int) config('rfq.create_rate_limit_decay_minutes', 10));
            $userId = $request->user()?->getAuthIdentifier();
            $key = $userId !== null
                ? 'rfq-create:user:'.(string) $userId
                : 'rfq-create:ip:'.(string) $request->ip();

            return Limit::perMinutes($decayMinutes, $maxAttempts)
                ->by($key)
                ->response(static fn (): JsonResponse => response()->json(
                    ['message' => __('rfq.rate_limited')],
                    Response::HTTP_TOO_MANY_REQUESTS
                ));
        });

        RateLimiter::for('rfq-read', static function (Request $request): Limit {
            $maxAttempts = max(1, (int) config('rfq.read_rate_limit_max_attempts', 120));
            $decayMinutes = max(1, (int) config('rfq.read_rate_limit_decay_minutes', 1));
            $userId = $request->user()?->getAuthIdentifier();
            $key = $userId !== null
                ? 'rfq-read:user:'.(string) $userId
                : 'rfq-read:ip:'.(string) $request->ip();

            return Limit::perMinutes($decayMinutes, $maxAttempts)
                ->by($key)
                ->response(static fn (): JsonResponse => response()->json(
                    ['message' => __('rfq.read_rate_limited')],
                    Response::HTTP_TOO_MANY_REQUESTS
                ));
        });

        RateLimiter::for('rfq-negotiate', static function (Request $request): Limit {
            $maxAttempts = max(1, (int) config('rfq.negotiate_rate_limit_max_attempts', 30));
            $decayMinutes = max(1, (int) config('rfq.negotiate_rate_limit_decay_minutes', 10));
            $userId = $request->user()?->getAuthIdentifier();
            $key = $userId !== null
                ? 'rfq-negotiate:user:'.(string) $userId
                : 'rfq-negotiate:ip:'.(string) $request->ip();

            return Limit::perMinutes($decayMinutes, $maxAttempts)
                ->by($key)
                ->response(static fn (): JsonResponse => response()->json(
                    ['message' => __('rfq.negotiate_rate_limited')],
                    Response::HTTP_TOO_MANY_REQUESTS
                ));
        });

        RateLimiter::for('rfq-action', static function (Request $request): Limit {
            $maxAttempts = max(1, (int) config('rfq.action_rate_limit_max_attempts', 60));
            $decayMinutes = max(1, (int) config('rfq.action_rate_limit_decay_minutes', 10));
            $userId = $request->user()?->getAuthIdentifier();
            $key = $userId !== null
                ? 'rfq-action:user:'.(string) $userId
                : 'rfq-action:ip:'.(string) $request->ip();

            return Limit::perMinutes($decayMinutes, $maxAttempts)
                ->by($key)
                ->response(static fn (): JsonResponse => response()->json(
                    ['message' => __('rfq.action_rate_limited')],
                    Response::HTTP_TOO_MANY_REQUESTS
                ));
        });

        RateLimiter::for('order-read', static function (Request $request): Limit {
            $maxAttempts = max(1, (int) config('order.read_rate_limit_max_attempts', 120));
            $decayMinutes = max(1, (int) config('order.read_rate_limit_decay_minutes', 1));
            $userId = $request->user()?->getAuthIdentifier();
            $key = $userId !== null
                ? 'order-read:user:'.(string) $userId
                : 'order-read:ip:'.(string) $request->ip();

            return Limit::perMinutes($decayMinutes, $maxAttempts)
                ->by($key)
                ->response(static fn (): JsonResponse => response()->json(
                    ['message' => __('order.read_rate_limited')],
                    Response::HTTP_TOO_MANY_REQUESTS
                ));
        });

        RateLimiter::for('order-write', static function (Request $request): Limit {
            $maxAttempts = max(1, (int) config('order.write_rate_limit_max_attempts', 60));
            $decayMinutes = max(1, (int) config('order.write_rate_limit_decay_minutes', 10));
            $userId = $request->user()?->getAuthIdentifier();
            $key = $userId !== null
                ? 'order-write:user:'.(string) $userId
                : 'order-write:ip:'.(string) $request->ip();

            return Limit::perMinutes($decayMinutes, $maxAttempts)
                ->by($key)
                ->response(static fn (): JsonResponse => response()->json(
                    ['message' => __('order.write_rate_limited')],
                    Response::HTTP_TOO_MANY_REQUESTS
                ));
        });
    }
}
