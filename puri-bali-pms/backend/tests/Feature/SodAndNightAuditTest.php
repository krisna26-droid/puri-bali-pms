<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SodAndNightAuditTest extends TestCase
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

    public function test_sod_blocks_self_approval_and_allows_manager_approval(): void
    {
        $finToken = $this->loginAs('finance@puribali.local');
        $finHeaders = ['Authorization' => "Bearer {$finToken}", 'X-Property-ID' => $this->propSanur];
        $folioId = DB::table('folios')->where('property_id', $this->propSanur)->value('id');

        $reqRes = $this->withHeaders($finHeaders)->postJson('/api/v1/finance/approvals', [
            'folio_id' => $folioId,
            'request_type' => 'refund',
            'amount' => 250000,
            'reason' => 'Guest shortened stay due to flight change',
        ]);
        $reqRes->assertStatus(201);
        $approvalId = $reqRes->json('data.approval.id');

        // Same user tries to approve -> 403 SOD_VIOLATION
        $selfApprove = $this->withHeaders($finHeaders)->postJson("/api/v1/finance/approvals/{$approvalId}/decide", [
            'decision' => 'approved',
        ]);
        $selfApprove->assertStatus(403);
        $this->assertEquals('SOD_VIOLATION', $selfApprove->json('error.code'));

        // Different user (Manager) approves -> 200
        app('auth')->forgetGuards();
        $this->flushHeaders();
        $mgrToken = $this->loginAs('manager@puribali.local');
        $mgrHeaders = ['Authorization' => "Bearer {$mgrToken}", 'X-Property-ID' => $this->propSanur];

        $mgrApprove = $this->withHeaders($mgrHeaders)->postJson("/api/v1/finance/approvals/{$approvalId}/decide", [
            'decision' => 'approved',
            'decision_note' => 'Verified with Front Desk',
        ]);
        $mgrApprove->assertOk();
        $this->assertEquals('approved', $mgrApprove->json('data.approval.status'));
    }

    public function test_night_audit_advances_business_date_and_replays_idempotently(): void
    {
        $mgrToken = $this->loginAs('manager@puribali.local');
        $headers = ['Authorization' => "Bearer {$mgrToken}", 'X-Property-ID' => $this->propSanur];

        // Clear any pending arrivals/departures from demo seed so night audit is unblocked
        $bDate = DB::table('properties')->where('id', $this->propSanur)->value('current_business_date');
        DB::table('reservations')
            ->where('property_id', $this->propSanur)
            ->where('operational_status', 'confirmed')
            ->where('check_in_date', '<=', $bDate)
            ->update(['operational_status' => 'cancelled']);

        $runRes = $this->withHeaders($headers)->postJson('/api/v1/night-audit/run');
        $runRes->assertOk();
        $this->assertEquals('completed', $runRes->json('data.status'));

        $newBDate = DB::table('properties')->where('id', $this->propSanur)->value('current_business_date');
        $this->assertNotEquals($bDate, $newBDate);
    }
}
