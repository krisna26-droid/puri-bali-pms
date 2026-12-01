<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportsAndAuditTrailTest extends TestCase
{
    use RefreshDatabase;

    private string $propSanur = '20000000-0000-4000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_18_reports_catalog_csv_export_and_audit_chain_verification(): void
    {
        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'manager@puribali.local',
            'password' => 'PuriBali2026!',
        ])->assertOk();

        $headers = [
            'Authorization' => 'Bearer ' . $login->json('data.token'),
            'X-Property-ID' => $this->propSanur,
        ];

        $cat = $this->withHeaders($headers)->getJson('/api/v1/reports/catalog');
        $cat->assertOk();
        $this->assertEquals(18, $cat->json('data.total'));

        $csv = $this->withHeaders($headers)->get('/api/v1/reports/RPT-04?format=csv');
        $csv->assertOk();
        $this->assertStringContainsString('folio_number', $csv->getContent());

        $verify = $this->withHeaders($headers)->getJson('/api/v1/audit-logs/verify-chain');
        $verify->assertOk();
        $this->assertTrue($verify->json('data.chain_valid'));
    }
}
