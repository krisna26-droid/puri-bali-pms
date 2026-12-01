<?php

use App\Health\Services\SystemHealthService;
use Illuminate\Support\Facades\Artisan;

Artisan::command('pms:diagnose {--live : Check application runtime only}', function (SystemHealthService $health): int {
    if ($this->option('live')) {
        $live = $health->liveness();
        $this->info(json_encode($live, JSON_PRETTY_PRINT));
        return 0;
    }

    $report = $health->readiness();
    $this->line(json_encode($report, JSON_PRETTY_PRINT));

    return $report['overall_status'] === 'ready' ? 0 : 1;
})->purpose('Run Wave 0 startup diagnostics for application, MySQL 8.4, and Redis.');
