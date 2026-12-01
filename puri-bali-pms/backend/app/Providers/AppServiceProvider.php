<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Future modular service bindings will be registered per module provider in Waves 1-5.
    }

    public function boot(): void
    {
        // Enforce strict UTC handling at PHP runtime; property-local dates use Asia/Makassar (WITA).
        date_default_timezone_set(config('app.timezone', 'UTC'));
    }
}
