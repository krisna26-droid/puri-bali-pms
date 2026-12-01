<?php

namespace Tests\Feature;

use Tests\TestCase;

class HealthEndpointTest extends TestCase
{
    public function test_liveness_endpoint_returns_200_and_runtime_diagnostics(): void
    {
        $response = $this->getJson('/api/v1/health/live');

        $response->assertStatus(200)
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('data.status', 'up')
            ->assertJsonStructure([
                'status',
                'message',
                'data' => ['service', 'status', 'environment', 'blueprint_version', 'php_version', 'laravel_version'],
                'meta' => ['correlation_id', 'timestamp', 'api_version'],
            ]);
    }

    public function test_readiness_endpoint_reports_mysql_and_redis_dependencies(): void
    {
        $response = $this->getJson('/api/v1/health/ready');

        $response->assertStatus(200)
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('data.overall_status', 'ready')
            ->assertJsonPath('data.dependencies.database.status', 'up')
            ->assertJsonPath('data.dependencies.database.driver', 'mysql')
            ->assertJsonPath('data.dependencies.redis.status', 'up')
            ->assertJsonPath('data.dependencies.redis.driver', 'redis');
    }
}
