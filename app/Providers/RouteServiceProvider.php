<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    public const HOME = '/portal';

    public function boot(): void
    {
        $this->configureRateLimiting();

        $this->routes(function () {
            // Versioned API for mobile releases; `/api/*` stays as a backward-compatible alias.
            Route::middleware('api')
                ->prefix('api/v1')
                ->group(base_path('routes/api.php'));

            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }

    protected function configureRateLimiting(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('auth-login', function (Request $request) {
            $identifier = strtolower(trim((string) ($request->input('email') ?? $request->input('phone') ?? 'guest')));

            return Limit::perMinute(10)
                ->by($request->ip() . '|' . $identifier)
                ->response(function (Request $request, array $headers) {
                    $message = 'Too many login attempts. Please wait a minute and try again.';
                    if ($request->expectsJson() || $request->is('api/*')) {
                        return response()->json([
                            'status' => false,
                            'success' => false,
                            'message' => $message,
                            'data' => null,
                        ], 429, $headers);
                    }

                    return back()
                        ->withErrors(['email' => $message])
                        ->withInput($request->only('email'));
                });
        });

        RateLimiter::for('public-leads', function (Request $request) {
            return Limit::perMinute(12)->by($request->ip());
        });

        RateLimiter::for('password-reset', function (Request $request) {
            return Limit::perMinute(3)->by($request->ip());
        });

        RateLimiter::for('password-reset-per-email', function (Request $request) {
            return Limit::perHour(5)->by($request->input('email') . '|' . $request->ip());
        });
    }
}
