<?php

use App\Health\Services\SystemHealthService;
use App\Modules\Inventory\Services\InventoryLockService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

Artisan::command('pms:diagnose {--live : Check application runtime only}', function (SystemHealthService $health): int {
    if ($this->option('live')) {
        $this->info(json_encode($health->liveness(), JSON_PRETTY_PRINT));
        return 0;
    }

    $report = $health->readiness();
    $this->line(json_encode($report, JSON_PRETTY_PRINT));
    return $report['overall_status'] === 'ready' ? 0 : 1;
})->purpose('Run startup diagnostics for application, MySQL 8.4, and Redis.');

Artisan::command('pms:inventory:audit-drift {--property= : Optional property UUID}', function (InventoryLockService $lockService): int {
    $propIds = $this->option('property')
        ? [$this->option('property')]
        : DB::table('properties')->where('status', 'active')->pluck('id')->all();

    $totalDrifts = 0;
    foreach ($propIds as $pid) {
        $res = $lockService->auditDrift($pid);
        $totalDrifts += $res['drift_count'];
        $this->line(json_encode($res));
    }

    return $totalDrifts === 0 ? 0 : 1;
})->purpose('Audit inventory_date_buckets drift against authoritative tables (Blueprint v1.1 A-007).');
