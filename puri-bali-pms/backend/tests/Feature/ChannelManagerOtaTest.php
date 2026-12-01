<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ChannelManagerOtaTest extends TestCase
{
    use RefreshDatabase;

    private string $propSanur = '20000000-0000-4000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_ari_push_and_signed_idempotent_ota_inbound_booking(): void
    {
        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'manager@puribali.local',
            'password' => 'PuriBali2026!',
        ])->assertOk();

        $headers = [
            'Authorization' => 'Bearer ' . $login->json('data.token'),
            'X-Property-ID' => $this->propSanur,
        ];

        $list = $this->withHeaders($headers)->getJson('/api/v1/channels');
        $list->assertOk();
        $channel = collect($list->json('data.channels'))->firstWhere('channel_code', 'BOOKING_COM');
        $this->assertNotNull($channel);

        $push = $this->withHeaders($headers)->postJson("/api/v1/channels/{$channel['id']}/push-ari");
        $push->assertOk();
        $this->assertGreaterThan(0, $push->json('data.mapped_room_types'));

        $prop = DB::table('properties')->where('id', $this->propSanur)->first();
        $mapping = DB::table('ota_room_mappings')->where('ota_channel_id', $channel['id'])->first();
        $checkIn = $prop->current_business_date;
        $checkOut = date('Y-m-d', strtotime($checkIn . ' +2 days'));

        $payload = [
            'property_code' => $prop->code,
            'external_booking_id' => 'BDC-2026-998811',
            'external_room_id' => $mapping->external_room_id,
            'check_in_date' => $checkIn,
            'check_out_date' => $checkOut,
            'guest_full_name' => 'Liam Turner (Booking.com)',
            'guest_email' => 'liam.ota@example.com',
            'adults' => 2,
        ];

        // Bad secret rejected with 401
        $this->withHeaders(['X-OTA-Secret' => 'invalid'])
            ->postJson('/api/v1/webhooks/ota/BOOKING_COM', $payload)
            ->assertStatus(401);

        // Valid secret creates OTA reservation
        $ok = $this->withHeaders(['X-OTA-Secret' => 'ota_booking_dev_secret'])
            ->postJson('/api/v1/webhooks/ota/BOOKING_COM', $payload);
        $ok->assertStatus(201);
        $this->assertFalse($ok->json('data.duplicate_ignored'));

        // Replay same external_booking_id -> idempotent duplicate_ignored
        $replay = $this->withHeaders(['X-OTA-Secret' => 'ota_booking_dev_secret'])
            ->postJson('/api/v1/webhooks/ota/BOOKING_COM', $payload);
        $replay->assertOk();
        $this->assertTrue($replay->json('data.duplicate_ignored'));
    }
}
