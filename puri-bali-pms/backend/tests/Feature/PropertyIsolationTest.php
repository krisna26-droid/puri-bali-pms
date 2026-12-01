<?php

namespace Tests\Feature;

use Database\Seeders\Wave1DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PropertyIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(Wave1DemoSeeder::class);
    }

    public function test_cross_property_header_and_guest_idor_are_blocked(): void
    {
        // Manager assigned ONLY to Property A (Sanur)
        $mgrLogin = $this->postJson('/api/v1/auth/login', [
            'email' => 'manager@puribali.local',
            'password' => 'PuriBali2026!',
        ])->assertStatus(200);

        $token = $mgrLogin->json('data.token');
        $propB = '20000000-0000-4000-8000-000000000002';
        $ubudGuestId = '40000000-0000-4000-8000-000000000003';

        // Attempting to switch to unassigned Property B via header -> HTTP 403 (TC-059 / A-012)
        $this->withToken($token)
            ->withHeader('X-Property-ID', $propB)
            ->getJson('/api/v1/rooms')
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'PROPERTY_ACCESS_DENIED');

        // Attempting to fetch Property B guest ID while scoped to Property A -> HTTP 404 (TC-060)
        $this->flushHeaders()->withToken($token)
            ->getJson("/api/v1/guests/{$ubudGuestId}")
            ->assertStatus(404);
    }
}
