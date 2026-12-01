<?php

use App\Core\Responses\ApiResponse;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return ApiResponse::success([
        'service' => config('app.name'),
        'wave' => config('pms.wave'),
        'docs' => '/api/v1/system/info',
        'health_live' => '/api/v1/health/live',
        'health_ready' => '/api/v1/health/ready',
    ], 'Puri Bali PMS Lite API Gateway');
});
