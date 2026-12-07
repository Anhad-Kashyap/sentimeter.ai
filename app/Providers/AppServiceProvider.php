<?php

namespace App\Providers;

use App\Services\Ai\AiGateway;
use App\Services\Ai\OpenRouterGateway;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The model gateway is a boundary: everything depends on the contract,
        // so a different provider or a test double swaps in here.
        $this->app->singleton(AiGateway::class, OpenRouterGateway::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('login', function (Request $request): Limit {
            return Limit::perMinute(5)->by(mb_strtolower((string) $request->string('email')).'|'.$request->ip());
        });

        RateLimiter::for('chat', function (Request $request): Limit {
            // Keyed on the account and the address together: the account stops a
            // single student burning the school's quota, and the address stops
            // one shared school network being throttled as a group.
            return Limit::perMinute(30)->by(
                $request->user()?->id.'|'.$request->ip()
            );
        });

        RateLimiter::for('analysis', function (Request $request): Limit {
            return Limit::perMinute(10)->by($request->user()?->id.'|'.$request->ip());
        });

        RateLimiter::for('speech', function (Request $request): Limit {
            // Speech renders synchronously upstream and is billed per character,
            // so it gets its own tighter bucket than chat messages.
            return Limit::perMinute(20)->by($request->user()?->id.'|'.$request->ip());
        });
    }
}
