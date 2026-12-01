<?php

namespace App\Providers;

use App\Core\Context\PropertyContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(PropertyContext::class, fn () => new PropertyContext());
    }

    public function boot(): void
    {
        date_default_timezone_set(config('app.timezone', 'UTC'));

        RateLimiter::for('pms-login', function (Request $request): Limit {
            $max = app()->environment('testing') ? 600 : 20;
            $key = strtolower((string) $request->input('email', '')) . '|' . $request->ip();
            return Limit::perMinute($max)->by($key);
        });

        RateLimiter::for('pms-public-booking', function (Request $request): Limit {
            $max = app()->environment('testing') ? 600 : 60;
            return Limit::perMinute($max)->by($request->ip());
        });

        RateLimiter::for('pms-webhooks', function (Request $request): Limit {
            $max = app()->environment('testing') ? 600 : 120;
            return Limit::perMinute($max)->by($request->ip());
        });
    }
}
