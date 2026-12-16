<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\PersonalAccessToken;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to your application's "home" route.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/dashboard';

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     */
    public function boot(): void
    {
        RateLimiter::for('api-ip', fn (Request $request) => Limit::perMinute(180)->by($request->ip()));

        RateLimiter::for('api', function (Request $request) {
            // Multiple readers can have tokens issued by the same supervisor.
            $user = $request->user();
            $token = $user?->currentAccessToken();

            if ($token instanceof PersonalAccessToken) {
                return Limit::perMinute(60)->by('token:'.$token->getKey());
            }

            return Limit::perMinute(60)->by($user ? 'user:'.$user->getKey() : 'ip:'.$request->ip());
        });

        RateLimiter::for('web-post', function (Request $request) {
            if (! $request->isMethod('post')) {
                return Limit::none();
            }

            $route = $request->route()->uri();
            $user = $request->user();
            $actor = $user ? 'user:'.$user->getKey() : 'ip:'.$request->ip();
            $maxAttempts = match ($route) {
                'login' => 10,
                'confirm-password' => 6,
                default => 30,
            };

            return Limit::perMinute($maxAttempts)->by($route.'|'.$actor);
        });

        $this->routes(function () {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }
}
