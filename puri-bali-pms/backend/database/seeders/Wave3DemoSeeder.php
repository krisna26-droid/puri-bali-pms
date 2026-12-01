<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class Wave3DemoSeeder extends Seeder
{
    public function run(): void
    {
        $w3Perms = [
            ['housekeeping.view', 'M09', 'View prioritized housekeeping board', false, ['ROL-02', 'ROL-03', 'ROL-04', 'ROL-07', 'ROL-08']],
            ['housekeeping.update_status', 'M09', 'Update room cleaning status (dirty/cleaning/clean)', false, ['ROL-02', 'ROL-03', 'ROL-07']],
            ['housekeeping.inspect', 'M09', 'Mark clean rooms as Inspected', true, ['ROL-02', 'ROL-03']],
            ['housekeeping.report_discrepancy', 'M09', 'Report Sleeper/Skipper/DND discrepancies', false, ['ROL-02', 'ROL-03', 'ROL-04', 'ROL-07']],
            ['maintenance.view', 'M10', 'View maintenance tickets and room restrictions', false, ['ROL-02', 'ROL-03', 'ROL-04', 'ROL-07', 'ROL-08']],
            ['maintenance.manage', 'M10', 'Create and update maintenance tickets', false, ['ROL-02', 'ROL-03', 'ROL-04', 'ROL-07', 'ROL-08']],
            ['restrictions.oos', 'M10', 'Flag minor Out-of-Service (OOS) warnings', false, ['ROL-02', 'ROL-03', 'ROL-08']],
            ['restrictions.ooo', 'M10', 'Activate Out-of-Order (OOO) inventory deduction', true, ['ROL-02', 'ROL-03']],
            ['restrictions.release', 'M10', 'Release OOS/OOO restrictions to Housekeeping', true, ['ROL-02', 'ROL-03']],
        ];

        foreach ($w3Perms as [$code, $mod, $desc, $sens, $roleCodes]) {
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

        // Seed Maintenance Technician demo account (ROL-08)
        $orgId = '10000000-0000-4000-8000-000000000001';
        $propA = '20000000-0000-4000-8000-000000000001';
        $maintEmail = 'maintenance@puribali.local';
        if (! DB::table('users')->where('email', $maintEmail)->exists() && DB::table('properties')->where('id', $propA)->exists()) {
            $uid = '30000000-0000-4000-8000-000000000006';
            $rol08 = DB::table('roles')->where('code', 'ROL-08')->value('id');
            DB::table('users')->insert([
                'id' => $uid, 'organization_id' => $orgId, 'full_name' => 'Ketut Dharma (Maintenance Sanur)',
                'email' => $maintEmail, 'password' => Hash::make('PuriBali2026!'), 'status' => 'active',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('user_property_roles')->insert([
                'id' => (string) Str::uuid(), 'user_id' => $uid, 'property_id' => $propA,
                'role_id' => $rol08, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // Seed 1 sample Maintenance Ticket with estimated_cost (to verify BR-024 strip for ROL-08)
        if (! DB::table('maintenance_tickets')->exists() && DB::table('properties')->where('id', $propA)->exists()) {
            $room104 = DB::table('rooms')->where('property_id', $propA)->where('room_number', '104')->first();
            $mgrId = DB::table('users')->where('email', 'manager@puribali.local')->value('id');
            if ($room104 && $mgrId) {
                DB::table('maintenance_tickets')->insert([
                    'id' => (string) Str::uuid(), 'property_id' => $propA, 'room_id' => $room104->id,
                    'ticket_number' => 'MT-AC104', 'title' => 'AC Filter & Drain Inspection',
                    'description' => 'Preventive AC condensation drain check before peak weekend.',
                    'severity' => 'medium', 'status' => 'open', 'reported_by' => $mgrId,
                    'estimated_cost' => 350000.00, 'version' => 1, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }
}
