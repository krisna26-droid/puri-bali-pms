<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EndToEndHospitalityFlowTest extends TestCase
{
    use RefreshDatabase;

    private string $propSanur = '20000000-0000-4000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function loginHeaders(string $email): array
    {
        app('auth')->forgetGuards();
        $this->flushHeaders();
        $res = $this->postJson('/api/v1/auth/login', [
            'email' => $email,
            'password' => 'PuriBali2026!',
        ])->assertOk();

        return [
            'Authorization' => 'Bearer ' . $res->json('data.token'),
            'X-Property-ID' => $this->propSanur,
        ];
    }

    public function test_full_guest_journey_from_direct_booking_to_checkout_hk_inspect_and_audit_chain(): void
    {
        $prop = DB::table('properties')->where('id', $this->propSanur)->first();
        $checkIn = $prop->current_business_date;
        $checkOut = date('Y-m-d', strtotime($checkIn . ' +2 days'));

        // 1. Wave 5: Guest books directly with BALI15 promo
        $avail = $this->getJson("/api/v1/public/booking/{$prop->code}/availability?check_in={$checkIn}&check_out={$checkOut}&promo_code=BALI15")->assertOk();
        $offer = $avail->json('data.offers.0');

        $booking = $this->postJson("/api/v1/public/booking/{$prop->code}/reserve", [
            'room_type_id' => $offer['room_type_id'],
            'rate_plan_id' => $offer['rate_plan_id'],
            'check_in_date' => $checkIn,
            'check_out_date' => $checkOut,
            'guest_full_name' => 'Made Wijaya E2E',
            'guest_email' => 'made.e2e@example.com',
            'guest_phone' => '+628111222333',
            'adults' => 2,
            'promo_code' => 'BALI15',
        ])->assertStatus(201);

        $resId = $booking->json('data.reservation_id');
        $folioId = $booking->json('data.folio_id');

        // 2. Wave 2: Front Desk checks guest into an Inspected Vacant room of that type
        $room = DB::table('rooms')
            ->where('property_id', $this->propSanur)
            ->where('room_type_id', $offer['room_type_id'])
            ->where('occupancy_status', 'vacant')
            ->first();
        DB::table('rooms')->where('id', $room->id)->update(['hk_status' => 'inspected', 'restriction_status' => 'none']);
        $resRoomId = DB::table('reservation_rooms')->where('reservation_id', $resId)->value('id');
        DB::table('room_assignments')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'property_id' => $this->propSanur,
            'reservation_id' => $resId,
            'reservation_room_id' => $resRoomId,
            'room_id' => $room->id,
            'start_date' => $checkIn,
            'end_date' => $checkOut,
            'status' => 'assigned',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('guests')->where('email', 'made.e2e@example.com')->update(['id_type' => 'passport', 'id_number_last4' => '8899']);

        $fdHeaders = $this->loginHeaders('frontdesk@puribali.local');
        $this->withHeaders($fdHeaders)->postJson("/api/v1/reservations/{$resId}/check-in", [
            'room_id' => $room->id,
        ])->assertOk();

        // 3. Wave 4: Finance posts Spa charge (+Bali tax) and settles full balance via Xendit webhook
        $finHeaders = $this->loginHeaders('finance@puribali.local');
        $charge = $this->withHeaders($finHeaders)->postJson("/api/v1/finance/folios/{$folioId}/charges", [
            'item_type' => 'spa',
            'description' => 'E2E Couple Spa',
            'quantity' => 1,
            'unit_amount' => 400000,
            'apply_bali_tax' => true,
        ])->assertStatus(201);

        $balance = (float) $charge->json('data.folio.balance');
        $gw = $this->withHeaders($finHeaders)->postJson("/api/v1/finance/folios/{$folioId}/gateway-link", [
            'provider' => 'xendit',
            'amount' => $balance,
            'payer_currency' => 'IDR',
        ])->assertStatus(201);

        $this->flushHeaders();
        $this->withHeaders(['x-callback-token' => 'xendit_dev_callback_token'])
            ->postJson('/api/v1/webhooks/xendit', [
                'event_id' => 'evt_e2e_' . uniqid(),
                'provider_transaction_id' => $gw->json('data.payment.provider_transaction_id'),
                'status' => 'PAID',
            ])->assertOk();

        // 4. Wave 2: Front Desk checks out guest -> room becomes vacant + dirty
        $fdHeaders = $this->loginHeaders('frontdesk@puribali.local');
        $this->withHeaders($fdHeaders)->postJson("/api/v1/reservations/{$resId}/check-out")->assertOk();
        $afterOut = DB::table('rooms')->where('id', $room->id)->first();
        $this->assertEquals('vacant', $afterOut->occupancy_status);
        $this->assertEquals('dirty', $afterOut->hk_status);

        // 5. Wave 3: Housekeeping cleans room (dirty -> clean) and Manager inspects (clean -> inspected)
        $hkHeaders = $this->loginHeaders('housekeeping@puribali.local');
        $this->withHeaders($hkHeaders)->patchJson("/api/v1/housekeeping/rooms/{$room->id}/status", [
            'hk_status' => 'clean',
            'expected_version' => $afterOut->version,
        ])->assertOk();

        $cleanRoom = DB::table('rooms')->where('id', $room->id)->first();
        $mgrHeaders = $this->loginHeaders('manager@puribali.local');
        $this->withHeaders($mgrHeaders)->patchJson("/api/v1/housekeeping/rooms/{$room->id}/status", [
            'hk_status' => 'inspected',
            'expected_version' => $cleanRoom->version,
        ])->assertOk();

        // 6. Wave 4: Manager verifies SHA-256 Audit Trail remains unbroken across all waves
        $verify = $this->withHeaders($mgrHeaders)->getJson('/api/v1/audit-logs/verify-chain')->assertOk();
        $this->assertTrue($verify->json('data.chain_valid'));
        $this->assertGreaterThanOrEqual(4, $verify->json('data.verified_records'));
    }
}
