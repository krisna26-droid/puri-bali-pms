<?php

namespace Tests\Feature;

use Database\Seeders\Wave1DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InventoryAndTaxQuoteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(Wave1DemoSeeder::class);
    }

    public function test_bali_compounded_tax_quote_and_room_block_deduction(): void
    {
        $mgrLogin = $this->postJson('/api/v1/auth/login', [
            'email' => 'manager@puribali.local',
            'password' => 'PuriBali2026!',
        ])->assertStatus(200);

        $token = $mgrLogin->json('data.token');
        $propA = '20000000-0000-4000-8000-000000000001';
        $rt = DB::table('room_types')->where('property_id', $propA)->where('code', 'DLX')->first();
        $rp = DB::table('rate_plans')->where('property_id', $propA)->where('code', 'BAR')->first();

        // Quote 2 nights @ 1,200,000 -> Subtotal 2,400,000 + 10% Service (240,000) + 11% PB1 on 2,640,000 (290,400) = 2,930,400
        $quote = $this->withToken($token)->postJson('/api/v1/rates/quote', [
            'room_type_id' => $rt->id,
            'rate_plan_id' => $rp->id,
            'check_in_date' => '2026-12-05',
            'check_out_date' => '2026-12-07',
        ])->assertStatus(200);

        $quote->assertJsonPath('data.valid', true)
            ->assertJsonPath('data.subtotal', '2400000.00')
            ->assertJsonPath('data.service_charge_total', '240000.00')
            ->assertJsonPath('data.tax_total', '290400.00')
            ->assertJsonPath('data.grand_total', '2930400.00');

        // Create room block of 2 rooms -> sellable drops from 4 to 2 (BR-001 / A-006)
        $this->withToken($token)->postJson('/api/v1/inventory/room-blocks', [
            'group_name' => 'Bali Tech Summit',
            'room_type_id' => $rt->id,
            'start_date' => '2026-12-05',
            'end_date' => '2026-12-07',
            'cutoff_date' => '2026-12-03',
            'rooms_count' => 2,
            'negotiated_rate' => 1100000,
        ])->assertStatus(201);

        $avail = $this->withToken($token)
            ->getJson('/api/v1/inventory/availability?start_date=2026-12-05&end_date=2026-12-06')
            ->assertStatus(200);

        $dlxBucket = collect($avail->json('data.buckets'))->firstWhere('room_type_code', 'DLX');
        $this->assertSame(2, $dlxBucket['sellable_count']);

        // Drift audit reports 0 drift (A-007)
        $this->withToken($token)->getJson('/api/v1/inventory/drift-audit')
            ->assertStatus(200)
            ->assertJsonPath('data.drift_count', 0);
    }
}
