<?php

namespace App\Providers;

use App\Core\Context\PropertyContext;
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
    }
}
