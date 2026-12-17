<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->configureSecurity();
        $this->configureRateLimiting();
    }

    private function configureSecurity(): void
    {
        // HTTPS only in production (AGENTS.md, rule 3).
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        // Fail loudly on lazy loading, unknown attributes and silently discarded fields (not in production).
        Model::shouldBeStrict(! $this->app->isProduction());

        // Password policy (AGENTS.md, rule 1).
        Password::defaults(fn () => Password::min(10)->max(255)->letters()->numbers());
    }

    /**
     * Rate limits (AGENTS.md, rule 5). Requests reach the API through the frontend server, so the
     * client IP comes from X-Forwarded-For, trusted only from the private networks in TRUSTED_PROXIES.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $email = mb_strtolower((string) $request->input('email'));

            return [
                Limit::perMinute(5)->by('login:'.$email.'|'.$request->ip()),
                // Stops one IP from trying many different e-mails.
                Limit::perMinute(20)->by('login-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)
            ->by($request->user()?->id ?: $request->ip()));

        RateLimiter::for('reports', fn (Request $request) => Limit::perMinute(10)
            ->by($request->user()?->id ?: $request->ip()));
    }
}
