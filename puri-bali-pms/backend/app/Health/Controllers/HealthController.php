<?php

namespace App\Health\Controllers;

use App\Core\Http\Controllers\ApiController;
use App\Health\Services\SystemHealthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HealthController extends ApiController
{
    public function __construct(private readonly SystemHealthService $healthService) {}

    public function live(Request $request): JsonResponse
    {
        return $this->ok(
            data: $this->healthService->liveness(),
            message: 'Application is live.',
            status: 200,
            request: $request,
        );
    }

    public function ready(Request $request): JsonResponse
    {
        $report = $this->healthService->readiness();
        $isReady = $report['overall_status'] === 'ready';

        return $this->ok(
            data: $report,
            message: $isReady ? 'All infrastructure dependencies are ready.' : 'One or more dependencies are degraded.',
            status: $isReady ? 200 : 503,
            request: $request,
        );
    }

    public function systemInfo(Request $request): JsonResponse
    {
        return $this->ok(
            data: [
                'application' => $this->healthService->liveness(),
                'defaults' => [
                    'property_timezone' => config('pms.default_property_timezone'),
                    'currency' => config('pms.default_currency'),
                ],
                'modules' => config('pms.modules'),
            ],
            message: 'Wave 0 system metadata retrieved.',
            status: 200,
            request: $request,
        );
    }
}
