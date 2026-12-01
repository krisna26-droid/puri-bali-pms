<?php

use App\Health\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    // Observability & Health Probes (distinct app liveness vs infra readiness)
    Route::get('/health/live', [HealthController::class, 'live'])->name('api.v1.health.live');
    Route::get('/health/ready', [HealthController::class, 'ready'])->name('api.v1.health.ready');
    Route::get('/system/info', [HealthController::class, 'systemInfo'])->name('api.v1.system.info');
});
