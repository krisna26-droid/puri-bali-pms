<?php

namespace Tests\Feature;

use Database\Seeders\Wave1DemoSeeder;
use Database\Seeders\Wave2DemoSeeder;
use Database\Seeders\Wave3DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MaintenanceAndOooTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(Wave1DemoSeeder::class);
        $this->seed(Wave2DemoSeeder::class);
        $this->seed(Wave3DemoSeeder::class);
    }

    public function test_cost_minimization_ooo_occupied_hard_block_and_dirty_release(): void
    {
        // 1. Maintenance Technician (ROL-08) sees tickets with estimated_cost stripped & cannot activate OOO
        $tech = $this->postJson('/api/v1/auth/login', [
            'email' => 'maintenance@puribali.local',
            'password' => 'PuriBali2026!',
        ])->assertStatus(200);
        $techToken = $tech->json('data.token');

        $tickets = $this->withToken($techToken)->getJson('/api/v1/maintenance/tickets')->assertStatus(200);
        $this->assertArrayNotHasKey('estimated_cost', $tickets->json('data.0'));

        $room104 = DB::table('rooms')->where('room_number', '104')->first();
        $this->withToken($techToken)->postJson('/api/v1/maintenance/restrictions', [
            'room_id' => $room104->id,
            'restriction_type' => 'ooo',
            'start_date' => '2026-12-08',
            'end_date' => '2026-12-10',
            'reason' => 'AC compressor replacement',
        ])->assertStatus(403);

        // 2. Manager attempts OOO on Occupied room -> HARD BLOCK (BR-027 / INV-05 / TC-024)
        app('auth')->forgetGuards();
        $mgr = $this->postJson('/api/v1/auth/login', [
            'email' => 'manager@puribali.local',
            'password' => 'PuriBali2026!',
        ])->assertStatus(200);
        $mgrToken = $mgr->json('data.token');

        DB::table('rooms')->where('id', $room104->id)->update(['occupancy_status' => 'occupied']);
        $this->withToken($mgrToken)->postJson('/api/v1/maintenance/restrictions', [
            'room_id' => $room104->id,
            'restriction_type' => 'ooo',
            'start_date' => '2026-12-08',
            'end_date' => '2026-12-10',
            'reason' => 'Pipe leak',
        ])->assertStatus(409)->assertJsonPath('error.code', 'OOO_OCCUPIED_HARD_BLOCK');

        // 3. Vacant room OOO succeeds, deducts Sellable Inventory, and Release forces Dirty + post_maintenance task (BR-030 / INV-06 / TC-025)
        DB::table('rooms')->where('id', $room104->id)->update(['occupancy_status' => 'vacant']);
        $created = $this->withToken($mgrToken)->postJson('/api/v1/maintenance/restrictions', [
            'room_id' => $room104->id,
            'restriction_type' => 'ooo',
            'start_date' => '2026-12-08',
            'end_date' => '2026-12-10',
            'reason' => 'Pipe leak fixed',
        ])->assertStatus(201);

        $restrId = $created->json('data.id');
        $this->assertSame(1, (int) DB::table('inventory_date_buckets')->where('room_type_id', $room104->room_type_id)->where('stay_date', '2026-12-08')->value('ooo_count'));

        $this->withToken($mgrToken)->postJson("/api/v1/maintenance/restrictions/{$restrId}/release")
            ->assertStatus(200)
            ->assertJsonPath('data.room_hk_status', 'dirty');

        $this->assertSame('dirty', DB::table('rooms')->where('id', $room104->id)->value('hk_status'));
        $this->assertSame(0, (int) DB::table('inventory_date_buckets')->where('room_type_id', $room104->room_type_id)->where('stay_date', '2026-12-08')->value('ooo_count'));
        $this->assertTrue(DB::table('housekeeping_tasks')->where('room_id', $room104->id)->where('task_type', 'post_maintenance')->exists());
    }
}
