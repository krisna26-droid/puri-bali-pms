<?php

namespace Tests\Feature;

use Database\Seeders\Wave1DemoSeeder;
use Database\Seeders\Wave2DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FrontDeskLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(Wave1DemoSeeder::class);
        $this->seed(Wave2DemoSeeder::class);
    }

    public function test_four_gate_checkin_dirty_block_room_move_and_checkout(): void
    {
        $fd = $this->postJson('/api/v1/auth/login', [
            'email' => 'frontdesk@puribali.local',
            'password' => 'PuriBali2026!',
        ])->assertStatus(200);
        $fdToken = $fd->json('data.token');

        $queue = $this->withToken($fdToken)->getJson('/api/v1/front-desk/queue')->assertStatus(200);
        $arrivals = collect($queue->json('data.arrivals'));

        $dirtyArrival = $arrivals->firstWhere('room_number', '101');
        $readyArrival = $arrivals->firstWhere('room_number', '202');

        // 1. Dirty Room 101 hard-blocked at Gate 2 for Front Desk (TC-012)
        $this->withToken($fdToken)->postJson("/api/v1/reservations/{$dirtyArrival['id']}/check-in")
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'CHECKIN_GATE2_ROOM_NOT_READY');

        // 2. Front Desk cannot invoke Manager dirty override (BR-015)
        $this->withToken($fdToken)->postJson("/api/v1/reservations/{$dirtyArrival['id']}/check-in", [
            'override_dirty_room' => true,
            'override_reason' => 'Trying override',
        ])->assertStatus(403);

        // 3. Ready Room 202 passes all 4 gates -> checked_in (TC-011)
        $this->withToken($fdToken)->postJson("/api/v1/reservations/{$readyArrival['id']}/check-in")
            ->assertStatus(200)
            ->assertJsonPath('data.operational_status', 'checked_in');

        $this->assertSame('occupied', DB::table('rooms')->where('room_number', '202')->value('occupancy_status'));

        // 4. Atomic Room Move from 202 -> 203 sets 202 to Vacant + Dirty and 203 to Occupied (TC-014)
        $room203Id = DB::table('rooms')->where('room_number', '203')->value('id');
        $this->withToken($fdToken)->postJson("/api/v1/reservations/{$readyArrival['id']}/room-move", [
            'target_room_id' => $room203Id,
            'reason' => 'Guest requested quieter ocean view',
        ])->assertStatus(200);

        $room202 = DB::table('rooms')->where('room_number', '202')->first();
        $this->assertSame('vacant', $room202->occupancy_status);
        $this->assertSame('dirty', $room202->hk_status);
        $this->assertSame('occupied', DB::table('rooms')->where('room_number', '203')->value('occupancy_status'));

        // 5. Check-out sets Room 203 to Vacant + Dirty (TC-016)
        $this->withToken($fdToken)->postJson("/api/v1/reservations/{$readyArrival['id']}/check-out")
            ->assertStatus(200)
            ->assertJsonPath('data.operational_status', 'checked_out');

        $room203 = DB::table('rooms')->where('room_number', '203')->first();
        $this->assertSame('vacant', $room203->occupancy_status);
        $this->assertSame('dirty', $room203->hk_status);
    }
}
