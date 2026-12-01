<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FolioAndPaymentTest extends TestCase
{
    use RefreshDatabase;

    private string $propSanur = '20000000-0000-4000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function loginAs(string $email): string
    {
        $res = $this->postJson('/api/v1/auth/login', [
            'email' => $email,
            'password' => 'PuriBali2026!',
        ]);
        $res->assertOk();
        return $res->json('data.token');
    }

    public function test_post_charge_computes_bali_compounded_tax_and_xendit_webhook_is_idempotent(): void
    {
        $token = $this->loginAs('finance@puribali.local');
        $headers = ['Authorization' => "Bearer {$token}", 'X-Property-ID' => $this->propSanur];

        $folioId = DB::table('folios')->where('property_id', $this->propSanur)->value('id');

        // Post 500,000 IDR -> 10% service (50,000) + 11% PB1 on 550,000 (60,500) = 610,500
        $chargeRes = $this->withHeaders($headers)->postJson("/api/v1/finance/folios/{$folioId}/charges", [
            'item_type' => 'spa',
            'description' => 'Balinese Massage',
            'quantity' => 1,
            'unit_amount' => 500000,
            'apply_bali_tax' => true,
        ]);
        $chargeRes->assertStatus(201);
        $this->assertEquals('610500.00', $chargeRes->json('data.item.total_amount'));

        // Create Xendit payment link
        $gwRes = $this->withHeaders($headers)->postJson("/api/v1/finance/folios/{$folioId}/gateway-link", [
            'provider' => 'xendit',
            'amount' => 610500,
            'payer_currency' => 'IDR',
        ]);
        $gwRes->assertStatus(201);
        $txId = $gwRes->json('data.payment.provider_transaction_id');

        // Invalid signature rejected with 401
        $badWebhook = $this->withHeaders(['x-callback-token' => 'wrong_token'])
            ->postJson('/api/v1/webhooks/xendit', [
                'event_id' => 'evt_bad_1',
                'provider_transaction_id' => $txId,
                'status' => 'PAID',
            ]);
        $badWebhook->assertStatus(401);

        // Valid Xendit webhook captures payment
        $goodWebhook = $this->withHeaders(['x-callback-token' => 'xendit_dev_callback_token'])
            ->postJson('/api/v1/webhooks/xendit', [
                'event_id' => 'evt_xnd_001',
                'provider_transaction_id' => $txId,
                'status' => 'PAID',
            ]);
        $goodWebhook->assertOk();
        $this->assertFalse($goodWebhook->json('data.duplicate_ignored'));

        // Replay same event_id -> duplicate_ignored = true, no double credit
        $replay = $this->withHeaders(['x-callback-token' => 'xendit_dev_callback_token'])
            ->postJson('/api/v1/webhooks/xendit', [
                'event_id' => 'evt_xnd_001',
                'provider_transaction_id' => $txId,
                'status' => 'PAID',
            ]);
        $replay->assertOk();
        $this->assertTrue($replay->json('data.duplicate_ignored'));
    }
}
