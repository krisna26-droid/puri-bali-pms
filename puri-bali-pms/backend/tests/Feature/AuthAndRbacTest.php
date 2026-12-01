<?php

namespace Tests\Feature;

use Database\Seeders\Wave1DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthAndRbacTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(Wave1DemoSeeder::class);
    }

    public function test_staff_login_and_immediate_token_revocation_on_deactivation(): void
    {
        $fdLogin = $this->postJson('/api/v1/auth/login', [
            'email' => 'frontdesk@puribali.local',
            'password' => 'PuriBali2026!',
        ])->assertStatus(200);

        $fdToken = $fdLogin->json('data.token');
        $fdId = $fdLogin->json('data.user.id');

        // Front desk token works before deactivation
        $this->withToken($fdToken)->getJson('/api/v1/auth/me')->assertStatus(200);

        // Manager deactivates front desk staff (BR-058 / TC-055)
        $mgrLogin = $this->postJson('/api/v1/auth/login', [
            'email' => 'manager@puribali.local',
            'password' => 'PuriBali2026!',
        ])->assertStatus(200);

        app('auth')->forgetGuards();
        $this->withToken($mgrLogin->json('data.token'))
            ->postJson("/api/v1/staff/{$fdId}/deactivate", ['reason' => 'End of contract'])
            ->assertStatus(200);

        // Revoked token immediately fails with 401
        app('auth')->forgetGuards();
        $this->withToken($fdToken)->getJson('/api/v1/auth/me')->assertStatus(401);
    }

    public function test_housekeeping_role_enforces_strict_data_minimization(): void
    {
        $hkLogin = $this->postJson('/api/v1/auth/login', [
            'email' => 'housekeeping@puribali.local',
            'password' => 'PuriBali2026!',
        ])->assertStatus(200);

        $token = $hkLogin->json('data.token');

        // HK cannot access rates or guests (BR-024)
        $this->withToken($token)->getJson('/api/v1/rate-plans')->assertStatus(403);
        $this->withToken($token)->getJson('/api/v1/guests')->assertStatus(403);

        // HK rooms payload strips base_rate
        $roomsRes = $this->withToken($token)->getJson('/api/v1/rooms')->assertStatus(200);
        $firstRoom = $roomsRes->json('data.0');
        $this->assertArrayNotHasKey('base_rate', $firstRoom);
    }
}
