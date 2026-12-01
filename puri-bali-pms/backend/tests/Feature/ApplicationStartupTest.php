<?php

namespace Tests\Feature;

use Tests\TestCase;

class ApplicationStartupTest extends TestCase
{
    public function test_root_gateway_endpoint_boots_and_returns_standard_envelope(): void
    {
        $response = $this->getJson('/');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'message',
                'data' => ['service', 'wave', 'health_live', 'health_ready'],
                'meta' => ['correlation_id', 'timestamp', 'api_version'],
            ])
            ->assertHeader('X-Correlation-ID')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY');
    }

    public function test_system_info_endpoint_exposes_all_ten_modular_monolith_domains(): void
    {
        $response = $this->getJson('/api/v1/system/info');

        $response->assertStatus(200)
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('data.application.blueprint_version', '1.1')
            ->assertJsonPath('data.defaults.property_timezone', 'Asia/Makassar')
            ->assertJsonPath('data.defaults.currency', 'IDR')
            ->assertJsonCount(10, 'data.modules');
    }
}
