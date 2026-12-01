<?php

namespace App\Health\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

class SystemHealthService
{
    /**
     * Application liveness check — verifies PHP/Laravel runtime only (no external I/O).
     */
    public function liveness(): array
    {
        return [
            'service' => config('app.name'),
            'status' => 'up',
            'environment' => config('app.env'),
            'blueprint_version' => config('pms.blueprint_version'),
            'wave' => config('pms.wave'),
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'timezone' => config('app.timezone'),
        ];
    }

    /**
     * Infrastructure readiness check — verifies MySQL 8.4 InnoDB and Redis connectivity.
     */
    public function readiness(): array
    {
        $mysql = $this->checkDatabase();
        $redis = $this->checkRedis();

        $healthy = $mysql['status'] === 'up' && $redis['status'] === 'up';

        return [
            'overall_status' => $healthy ? 'ready' : 'degraded',
            'application' => $this->liveness(),
            'dependencies' => [
                'database' => $mysql,
                'redis' => $redis,
            ],
        ];
    }

    public function checkDatabase(): array
    {
        $start = microtime(true);

        try {
            $connection = DB::connection('mysql');
            $row = $connection->selectOne('SELECT VERSION() AS version, @@default_storage_engine AS engine, @@character_set_database AS charset');
            $latencyMs = round((microtime(true) - $start) * 1000, 2);

            return [
                'status' => 'up',
                'driver' => 'mysql',
                'version' => $row->version ?? 'unknown',
                'engine' => $row->engine ?? 'InnoDB',
                'charset' => $row->charset ?? 'utf8mb4',
                'latency_ms' => $latencyMs,
            ];
        } catch (Throwable $e) {
            return [
                'status' => 'down',
                'driver' => 'mysql',
                'error' => config('app.debug') ? $e->getMessage() : 'Database connection unavailable',
                'latency_ms' => round((microtime(true) - $start) * 1000, 2),
            ];
        }
    }

    public function checkRedis(): array
    {
        $start = microtime(true);

        try {
            $pong = Redis::connection('default')->ping();
            $cacheKey = 'pms_health_probe';
            Cache::store('redis')->put($cacheKey, 'ok', 10);
            $cacheRead = Cache::store('redis')->get($cacheKey);
            $latencyMs = round((microtime(true) - $start) * 1000, 2);

            return [
                'status' => ($cacheRead === 'ok') ? 'up' : 'degraded',
                'driver' => 'redis',
                'ping' => is_bool($pong) ? ($pong ? 'PONG' : 'FAILED') : (string) $pong,
                'cache_store' => config('cache.default'),
                'queue_connection' => config('queue.default'),
                'latency_ms' => $latencyMs,
            ];
        } catch (Throwable $e) {
            return [
                'status' => 'down',
                'driver' => 'redis',
                'error' => config('app.debug') ? $e->getMessage() : 'Redis connection unavailable',
                'latency_ms' => round((microtime(true) - $start) * 1000, 2),
            ];
        }
    }
}
