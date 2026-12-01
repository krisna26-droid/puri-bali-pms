<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DirectBookingEngineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_public_availability_with_bali15_promo_and_atomic_direct_reservation(): void
    {
        $prop = DB::table('properties')->where('id', '20000000-0000-4000-8000-000000000001')->first();
        $checkIn = $prop->current_business_date;
        $checkOut = date('Y-m-d', strtotime($checkIn . ' +2 days'));

        $avail = $this->getJson("/api/v1/public/booking/{$prop->code}/availability?check_in={$checkIn}&check_out={$checkOut}&promo_code=BALI15");
        $avail->assertOk();
        $this->assertTrue($avail->json('data.promo_valid'));
        $offer = $avail->json('data.offers.0');
        $this->assertNotNull($offer);
        $this->assertEquals('BALI15', $offer['promo_applied']);
        $this->assertGreaterThan(0, (float) $offer['discount_amount']);

        $reserve = $this->postJson("/api/v1/public/booking/{$prop->code}/reserve", [
            'room_type_id' => $offer['room_type_id'],
            'rate_plan_id' => $offer['rate_plan_id'],
            'check_in_date' => $checkIn,
            'check_out_date' => $checkOut,
            'guest_full_name' => 'Ayu Lestari Direct',
            'guest_email' => 'ayu.direct@example.com',
            'guest_phone' => '+6281234567890',
            'adults' => 2,
            'promo_code' => 'BALI15',
        ]);

        $reserve->assertStatus(201);
        $this->assertStringStartsWith('PB-WEB-', $reserve->json('data.confirmation_code'));
        $this->assertEquals('BALI15', $reserve->json('data.promo_applied'));
    }
}
