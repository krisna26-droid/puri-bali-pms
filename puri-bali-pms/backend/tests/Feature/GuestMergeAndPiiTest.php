<?php

namespace Tests\Feature;

use Database\Seeders\Wave1DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GuestMergeAndPiiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(Wave1DemoSeeder::class);
    }

    public function test_guest_pii_masking_audited_reveal_and_survivorship_merge(): void
    {
        $mgrLogin = $this->postJson('/api/v1/auth/login', [
            'email' => 'manager@puribali.local',
            'password' => 'PuriBali2026!',
        ])->assertStatus(200);

        $token = $mgrLogin->json('data.token');
        $survivorId = '40000000-0000-4000-8000-000000000001';
        $dupId = '40000000-0000-4000-8000-000000000002';

        // Guest show returns masked ID only
        $this->withToken($token)->getJson("/api/v1/guests/{$survivorId}")
            ->assertStatus(200)
            ->assertJsonPath('data.id_number_masked', '****3941');

        // Audited reveal returns decrypted passport & writes SHA-256 hash-chained audit log
        $this->withToken($token)->postJson("/api/v1/guests/{$survivorId}/reveal-pii", ['reason' => 'Check-in ID verify'])
            ->assertStatus(200)
            ->assertJsonPath('data.id_number', 'PA8823941');

        $auditRow = DB::table('audit_logs')->where('event_code', 'privacy.guest_pii_revealed')->first();
        $this->assertNotNull($auditRow);
        $this->assertSame(64, strlen($auditRow->entry_hash));

        // Duplicate detection + merge (BR-031 / TC-026)
        $this->withToken($token)->getJson('/api/v1/guests/duplicates')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        $this->withToken($token)->postJson('/api/v1/guests/merge', [
            'survivor_guest_id' => $survivorId,
            'merged_guest_id' => $dupId,
            'reason' => 'OTA duplicate consolidation',
        ])->assertStatus(200);

        $this->assertSame('merged', DB::table('guests')->where('id', $dupId)->value('status'));
    }
}
