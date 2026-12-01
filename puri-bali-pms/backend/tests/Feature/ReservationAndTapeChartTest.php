<?php

namespace Tests\Feature;

use Database\Seeders\Wave1DemoSeeder;
use Database\Seeders\Wave2DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReservationAndTapeChartTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(Wave1DemoSeeder::class);
        $this->seed(Wave2DemoSeeder::class);
    }

    public function test_reservation_creation_overlap_prevention_and_cancellation_release(): void
    {
        $mgr = $this->postJson('/api/v1/auth/login', [
            'email' => 'manager@puribali.local',
            'password' => 'PuriBali2026!',
        ])->assertStatus(200);
        $token = $mgr->json('data.token');

        $propA = '20000000-0000-4000-8000-000000000001';
        $dlx = DB::table('room_types')->where('property_id', $propA)->where('code', 'DLX')->first();
        $bar = DB::table('rate_plans')->where('property_id', $propA)->where('code', 'BAR')->first();
        $room102 = DB::table('rooms')->where('property_id', $propA)->where('room_number', '102')->first();

        // 1. Create booking on Room 102 (Dec 10-12)
        $res1 = $this->withToken($token)->postJson('/api/v1/reservations', [
            'primary_guest_id' => '40000000-0000-4000-8000-000000000001',
            'room_type_id' => $dlx->id,
            'rate_plan_id' => $bar->id,
            'room_id' => $room102->id,
            'check_in_date' => '2026-12-10',
            'check_out_date' => '2026-12-12',
        ])->assertStatus(201);

        $resId = $res1->json('data.id');

        // 2. Overlapping booking on SAME physical Room 102 (Dec 11-13) rejected by DB UNIQUE guard (A-004 / TC-085)
        $this->withToken($token)->postJson('/api/v1/reservations', [
            'primary_guest_id' => '40000000-0000-4000-8000-000000000001',
            'room_type_id' => $dlx->id,
            'rate_plan_id' => $bar->id,
            'room_id' => $room102->id,
            'check_in_date' => '2026-12-11',
            'check_out_date' => '2026-12-13',
        ])->assertStatus(409)->assertJsonPath('error.code', 'ROOM_ASSIGNMENT_OVERLAP');

        // 3. Tape chart returns rooms & active stay bars
        $this->withToken($token)->getJson('/api/v1/reservations/tape-chart?start_date=2026-12-01&days=14')
            ->assertStatus(200)
            ->assertJsonStructure(['data' => ['business_date', 'dates', 'rooms', 'stays']]);

        // 4. Cancel booking releases inventory & room nights (TC-006)
        $this->withToken($token)->postJson("/api/v1/reservations/{$resId}/cancel", ['reason' => 'Changed plans'])
            ->assertStatus(200)
            ->assertJsonPath('data.operational_status', 'cancelled');

        $this->assertSame(0, DB::table('room_assignment_nights')->where('reservation_id', $resId)->count());
    }
}
