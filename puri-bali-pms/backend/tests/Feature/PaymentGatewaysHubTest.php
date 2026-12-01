<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PaymentGatewaysHubTest extends TestCase
{
    use RefreshDatabase;

    private string $propSanur = '20000000-0000-4000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_direct_booking_flywire_checkout_hmac_webhook_hub_overview_and_refund(): void
    {
        $prop = DB::table('properties')->where('id', $this->propSanur)->first();
        $checkIn = $prop->current_business_date;
        $checkOut = date('Y-m-d', strtotime($checkIn . ' +2 days'));

        // 1. Direct Booking creates Flywire USD checkout session automatically
        $avail = $this->getJson("/api/v1/public/booking/{$prop->code}/availability?check_in={$checkIn}&check_out={$checkOut}")->assertOk();
        $offer = $avail->json('data.offers.0');

        $reserve = $this->postJson("/api/v1/public/booking/{$prop->code}/reserve", [
            'room_type_id' => $offer['room_type_id'],
            'rate_plan_id' => $offer['rate_plan_id'],
            'check_in_date' => $checkIn,
            'check_out_date' => $checkOut,
            'guest_full_name' => 'Sarah Miller International',
            'guest_email' => 'sarah.flywire@example.com',
            'guest_phone' => '+61400111222',
            'adults' => 2,
            'payment_provider' => 'flywire',
            'payer_currency' => 'USD',
        ])->assertStatus(201);

        $payment = $reserve->json('data.payment_session.payment');
        $this->assertEquals('flywire', $payment['provider']);
        $this->assertEquals('USD', $payment['original_currency']);
        $this->assertStringContainsString('flywire.com', $reserve->json('data.payment_session.checkout_url'));

        // 2. Flywire HMAC-SHA256 signed webhook captures payment idempotently
        $whPayload = [
            'event_id' => 'evt_fly_001',
            'provider_transaction_id' => $payment['provider_transaction_id'],
            'status' => 'guaranteed',
        ];
        $hmac = hash_hmac('sha256', json_encode($whPayload), 'flywire_dev_webhook_secret');

        $this->withHeaders(['x-flywire-signature' => $hmac])
            ->postJson('/api/v1/webhooks/flywire', $whPayload)
            ->assertOk()
            ->assertJsonPath('data.duplicate_ignored', false);

        // Replay is idempotent
        $this->withHeaders(['x-flywire-signature' => $hmac])
            ->postJson('/api/v1/webhooks/flywire', $whPayload)
            ->assertOk()
            ->assertJsonPath('data.duplicate_ignored', true);

        // 3. Manager views Payment Hub overview and executes gateway refund
        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'manager@puribali.local',
            'password' => 'PuriBali2026!',
        ])->assertOk();

        $headers = [
            'Authorization' => 'Bearer ' . $login->json('data.token'),
            'X-Property-ID' => $this->propSanur,
        ];

        $overview = $this->withHeaders($headers)->getJson('/api/v1/payment-gateways/overview')->assertOk();
        $this->assertGreaterThan(0, $overview->json('data.kpis.flywire_captured_idr'));
        $this->assertGreaterThanOrEqual(1, $overview->json('data.kpis.webhooks_verified'));

        $refund = $this->withHeaders($headers)->postJson("/api/v1/payment-gateways/payments/{$payment['id']}/refund", [
            'amount' => (float) $payment['amount'],
            'reason' => 'Guest cancelled international flight',
        ]);
        $refund->assertStatus(201);
        $this->assertEquals('refund', $refund->json('data.refund.direction'));
    }
}
