<?php

namespace Tests\Feature;

use Database\Seeders\Wave1DemoSeeder;
use Database\Seeders\Wave2DemoSeeder;
use Database\Seeders\Wave3DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HousekeepingLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(Wave1DemoSeeder::class);
        $this->seed(Wave2DemoSeeder::class);
        $this->seed(Wave3DemoSeeder::class);
    }

    public function test_hk_six_state_version_conflict_inspection_and_discrepancy_alert(): void
    {
        $hk = $this->postJson('/api/v1/auth/login', [
            'email' => 'housekeeping@puribali.local',
            'password' => 'PuriBali2026!',
        ])->assertStatus(200);
        $hkToken = $hk->json('data.token');

        // 1. HK board strips all financial/rate/PII fields (BR-024 / TC-023)
        $board = $this->withToken($hkToken)->getJson('/api/v1/housekeeping/board')->assertStatus(200);
        $room101 = collect($board->json('data.rooms'))->firstWhere('room_number', '101');
        $this->assertArrayNotHasKey('base_rate', $room101);
        $this->assertSame('dirty', $room101['hk_status']);

        // 2. Dirty -> Cleaning -> Clean with optimistic version (TC-018)
        $step1 = $this->withToken($hkToken)->patchJson("/api/v1/housekeeping/rooms/{$room101['id']}/status", [
            'hk_status' => 'cleaning',
            'expected_version' => $room101['version'],
        ])->assertStatus(200);
        $v2 = $step1->json('data.version');

        // 3. Stale version triggers HTTP 409 Conflict Detected (BR-022 / TC-020)
        $this->withToken($hkToken)->patchJson("/api/v1/housekeeping/rooms/{$room101['id']}/status", [
            'hk_status' => 'clean',
            'expected_version' => $room101['version'],
        ])->assertStatus(409)->assertJsonPath('error.code', 'CONFLICT_DETECTED');

        // 4. HK marks Clean, cannot self-Inspect (BR-021)
        $step2 = $this->withToken($hkToken)->patchJson("/api/v1/housekeeping/rooms/{$room101['id']}/status", [
            'hk_status' => 'clean',
            'expected_version' => $v2,
        ])->assertStatus(200);
        $v3 = $step2->json('data.version');

        $this->withToken($hkToken)->patchJson("/api/v1/housekeeping/rooms/{$room101['id']}/status", [
            'hk_status' => 'inspected',
            'expected_version' => $v3,
        ])->assertStatus(403);

        // 5. Sleeper discrepancy fires critical Front Desk/Manager notification (BR-025 / TC-021)
        $this->withToken($hkToken)->postJson('/api/v1/housekeeping/discrepancies', [
            'room_id' => $room101['id'],
            'discrepancy_type' => 'sleeper',
            'notes' => 'Bed untouched at 11:00 AM',
        ])->assertStatus(201);
        $this->assertTrue(DB::table('notifications')->where('event_type', 'OccupancyDiscrepancyReported')->exists());

        // 6. Manager inspects Room 101 -> broadcasts RoomReady notification (TC-018)
        app('auth')->forgetGuards();
        $mgr = $this->postJson('/api/v1/auth/login', [
            'email' => 'manager@puribali.local',
            'password' => 'PuriBali2026!',
        ])->assertStatus(200);

        $this->withToken($mgr->json('data.token'))->patchJson("/api/v1/housekeeping/rooms/{$room101['id']}/status", [
            'hk_status' => 'inspected',
            'expected_version' => $v3,
        ])->assertStatus(200)->assertJsonPath('data.room_ready_broadcast', true);
    }
}
