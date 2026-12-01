<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class Wave4DemoSeeder extends Seeder
{
    public function run(): void
    {
        $w4Perms = [
            ['finance.view', 'M11', 'View guest folios, invoices, and approval queues', false, ['ROL-02', 'ROL-03', 'ROL-04', 'ROL-05', 'ROL-06']],
            ['finance.post_charge', 'M11', 'Post charges and transfer folio items', false, ['ROL-02', 'ROL-03', 'ROL-04', 'ROL-05']],
            ['finance.payment', 'M12', 'Record payments and initiate Xendit/Flywire links', false, ['ROL-02', 'ROL-03', 'ROL-04', 'ROL-05']],
            ['finance.void', 'M11', 'Void folio items with mandatory audit reason', true, ['ROL-02', 'ROL-03', 'ROL-05']],
            ['finance.approve_sod', 'M13', 'Approve or reject refund/adjustment SoD requests', true, ['ROL-02', 'ROL-03', 'ROL-05']],
            ['cashier.manage', 'M14', 'Open and close cashier shifts', false, ['ROL-02', 'ROL-03', 'ROL-04', 'ROL-05']],
            ['ar.manage', 'M14', 'Manage Direct Bill AR corporate accounts and invoices', false, ['ROL-02', 'ROL-03', 'ROL-05']],
            ['night_audit.run', 'M15', 'Execute idempotent Night Audit and business date rollover', true, ['ROL-02', 'ROL-03', 'ROL-05']],
            ['reports.view', 'M16', 'View and export 18 operational & financial reports', false, ['ROL-02', 'ROL-03', 'ROL-05', 'ROL-06']],
            ['audit.verify', 'M16', 'Inspect audit trail and verify SHA-256 hash chain', true, ['ROL-02', 'ROL-03', 'ROL-06']],
        ];

        foreach ($w4Perms as [$code, $mod, $desc, $sens, $roleCodes]) {
            $perm = DB::table('permissions')->where('code', $code)->first();
            $pid = $perm ? $perm->id : (string) Str::uuid();
            if (! $perm) {
                DB::table('permissions')->insert([
                    'id' => $pid, 'code' => $code, 'module_code' => $mod, 'description' => $desc,
                    'is_sensitive' => $sens, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            $roleIds = DB::table('roles')->whereIn('code', $roleCodes)->pluck('id');
            foreach ($roleIds as $rid) {
                DB::table('role_permissions')->insertOrIgnore(['role_id' => $rid, 'permission_id' => $pid]);
            }
        }

        $orgId = '10000000-0000-4000-8000-000000000001';
        $propA = '20000000-0000-4000-8000-000000000001';
        $finEmail = 'finance@puribali.local';
        if (! DB::table('users')->where('email', $finEmail)->exists() && DB::table('properties')->where('id', $propA)->exists()) {
            $uid = '30000000-0000-4000-8000-000000000007';
            $rol05 = DB::table('roles')->where('code', 'ROL-05')->value('id');
            DB::table('users')->insert([
                'id' => $uid, 'organization_id' => $orgId, 'full_name' => 'Ni Luh Sari (Finance Sanur)',
                'email' => $finEmail, 'password' => Hash::make('PuriBali2026!'), 'status' => 'active',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('user_property_roles')->insert([
                'id' => (string) Str::uuid(), 'user_id' => $uid, 'property_id' => $propA,
                'role_id' => $rol05, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // Seed Direct Bill AR corporate account
        if (! DB::table('ar_accounts')->where('property_id', $propA)->exists() && DB::table('properties')->where('id', $propA)->exists()) {
            DB::table('ar_accounts')->insert([
                'id' => (string) Str::uuid(),
                'property_id' => $propA,
                'account_code' => 'AR-BALI-DMC',
                'company_name' => 'PT Bali Holidays DMC',
                'contact_email' => 'ap@baliholidays.example',
                'credit_limit' => 100000000.00,
                'current_balance' => 0.00,
                'payment_terms_days' => 30,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Seed sample Folio & Charge for existing demo reservation
        if (! DB::table('folios')->where('property_id', $propA)->exists()) {
            $res = DB::table('reservations')->where('property_id', $propA)->first();
            $prop = DB::table('properties')->where('id', $propA)->first();
            if ($res && $prop) {
                $folioId = (string) Str::uuid();
                DB::table('folios')->insert([
                    'id' => $folioId,
                    'property_id' => $propA,
                    'reservation_id' => $res->id,
                    'guest_id' => $res->primary_guest_id,
                    'folio_number' => 'FOL-2026-0001',
                    'folio_type' => 'guest',
                    'label' => 'Primary Guest Folio',
                    'currency' => 'IDR',
                    'status' => 'open',
                    'total_charges' => 1221000.00,
                    'total_payments' => 0.00,
                    'balance' => 1221000.00,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                DB::table('folio_items')->insert([
                    'id' => (string) Str::uuid(),
                    'property_id' => $propA,
                    'folio_id' => $folioId,
                    'reservation_id' => $res->id,
                    'business_date' => $prop->current_business_date,
                    'item_type' => 'fnb',
                    'description' => 'Welcome Sunset Dinner & Spa Package',
                    'quantity' => 1,
                    'unit_amount' => 1000000.00,
                    'subtotal_amount' => 1000000.00,
                    'service_charge_amount' => 100000.00,
                    'tax_amount' => 121000.00,
                    'total_amount' => 1221000.00,
                    'is_voided' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }
}
