<?php

namespace Tests\Feature;

use Tests\TestCase;

class ApiResponseConventionTest extends TestCase
{
    public function test_unknown_api_route_returns_standardized_404_error_envelope(): void
    {
        $response = $this->getJson('/api/v1/does-not-exist');

        $response->assertStatus(404)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('error.code', 'RESOURCE_NOT_FOUND')
            ->assertJsonStructure([
                'status',
                'error' => ['code', 'message', 'correlation_id', 'details'],
                'meta' => ['timestamp', 'api_version'],
            ])
            ->assertHeader('X-Correlation-ID');
    }

    public function test_client_correlation_id_header_is_preserved(): void
    {
        $uuid = '11111111-2222-4333-8444-555555555555';

        $response = $this->withHeader('X-Correlation-ID', $uuid)
            ->getJson('/api/v1/health/live');

        $response->assertStatus(200)
            ->assertHeader('X-Correlation-ID', $uuid)
            ->assertJsonPath('meta.correlation_id', $uuid);
    }
}
