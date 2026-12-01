<?php

namespace Database\Seeders;

use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class Wave1DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (DB::table('organizations')->where('code', 'PURI-BALI-GRP')->exists()) {
            return;
        }

        $orgId = '10000000-0000-4000-8000-000000000001';
        $propA = '20000000-0000-4000-8000-000000000001'; // Puri Bali Boutique Hotel
        $propB = '20000000-0000-4000-8000-000000000002'; // Puri Bali Ubud Villas

        DB::table('organizations')->insert([
            'id' => $orgId, 'code' => 'PURI-BALI-GRP', 'name' => 'Puri Bali Hospitality Group',
            'legal_name' => 'PT Puri Bali Hospitality Indonesia', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach ([
            [$propA, 'PBH-SANUR', 'puri-bali-boutique', 'Puri Bali Boutique Hotel'],
            [$propB, 'PBV-UBUD', 'puri-bali-ubud-villas', 'Puri Bali Ubud Villas'],
        ] as [$pid, $code, $slug, $name]) {
            DB::table('properties')->insert([
                'id' => $pid, 'organization_id' => $orgId, 'code' => $code, 'slug' => $slug,
                'name' => $name, 'timezone' => 'Asia/Makassar', 'default_currency' => 'IDR',
                'current_business_date' => '2026-12-01', 'check_in_time' => '14:00:00',
                'check_out_time' => '12:00:00', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
            ]);

            DB::table('property_settings')->insert([
                'id' => (string) Str::uuid(), 'property_id' => $pid, 'hk_inspection_required' => true,
                'allow_overbooking_override' => false, 'late_checkout_grace_minutes' => 30,
                'refund_manager_threshold' => 500000.00, 'refund_owner_threshold' => 5000000.00,
                'discount_approval_pct' => 10.00, 'default_locale' => 'id',
                'created_at' => now(), 'updated_at' => now(),
            ]);

            // Bali Hospitality Tax Compounding: 10% Service Charge -> 11% PB1 on (Subtotal + Service)
            DB::table('tax_fee_rules')->insert([
                [
                    'id' => (string) Str::uuid(), 'property_id' => $pid, 'code' => 'SRV-10', 'version' => 1,
                    'name' => 'Service Charge (10%)', 'calc_type' => 'percentage', 'rate' => 10.0000,
                    'is_compounded' => false, 'apply_order' => 1, 'effective_from' => '2026-01-01',
                    'effective_to' => null, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
                ],
                [
                    'id' => (string) Str::uuid(), 'property_id' => $pid, 'code' => 'PB1-11', 'version' => 1,
                    'name' => 'Government Hotel Tax PB1 (11%)', 'calc_type' => 'percentage', 'rate' => 11.0000,
                    'is_compounded' => true, 'apply_order' => 2, 'effective_from' => '2026-01-01',
                    'effective_to' => null, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
                ],
            ]);
        }

        // 9 System Roles (Blueprint v1.1)
        $roleDefs = [
            ['ROL-01', 'Super Admin', 'organization'],
            ['ROL-02', 'Organization Owner', 'organization'],
            ['ROL-03', 'Property Manager', 'property'],
            ['ROL-04', 'Front Desk Agent', 'property'],
            ['ROL-05', 'Night Auditor', 'property'],
            ['ROL-06', 'Finance / Cashier', 'property'],
            ['ROL-07', 'Housekeeping Staff', 'property'],
            ['ROL-08', 'Maintenance Technician', 'property'],
            ['ROL-09', 'Guest (Booking Engine)', 'public'],
        ];
        $roleIds = [];
        foreach ($roleDefs as [$code, $name, $scope]) {
            $rid = (string) Str::uuid();
            $roleIds[$code] = $rid;
            DB::table('roles')->insert([
                'id' => $rid, 'code' => $code, 'name' => $name, 'scope_level' => $scope,
                'is_system' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // Granular Wave 1 Permissions
        $permDefs = [
            ['settings.view', 'M01', 'View property settings & tax rules', false],
            ['settings.manage', 'M01', 'Edit property settings & versioned tax rules', false],
            ['staff.manage', 'M02', 'List and create staff accounts', false],
            ['staff.deactivate', 'M02', 'Deactivate staff & revoke active tokens', true],
            ['rbac.manage', 'M02', 'View and modify role permissions', true],
            ['inventory.view', 'M04', 'View room types, rooms, and availability', false],
            ['inventory.manage_setup', 'M04', 'Create/edit room types, rooms, and drift audit', false],
            ['inventory.manage_blocks', 'M04', 'Create and manage group room blocks', false],
            ['rates.view', 'M05', 'View rate plans and calculate quotes', false],
            ['rates.manage', 'M05', 'Manage rate plans and nightly rates', false],
            ['guests.view', 'M08', 'Search and view masked guest profiles', false],
            ['guests.create', 'M08', 'Create guest profiles', false],
            ['guests.view_pii', 'M08', 'Reveal encrypted guest ID numbers (audited)', true],
            ['guests.merge', 'M08', 'Detect duplicates and merge guest profiles', true],
            ['reservations.view', 'M06', 'View tape chart and reservations', false],
            ['reservations.create', 'M06', 'Create reservations and assign rooms', false],
            ['reservations.cancel', 'M06', 'Cancel reservations or mark no-show', true],
            ['frontdesk.view', 'M07', 'View front desk queues', false],
            ['frontdesk.checkin', 'M07', 'Execute 4-gate check-in and walk-in', false],
            ['frontdesk.override_dirty_checkin', 'M07', 'Override dirty-room check-in gate (Manager/Owner)', true],
            ['frontdesk.room_move', 'M07', 'Move in-house guest to another ready room', false],
            ['frontdesk.checkout', 'M07', 'Check out in-house guests', false],
        ];
        $permIds = [];
        foreach ($permDefs as [$pcode, $mcode, $desc, $sens]) {
            $pid = (string) Str::uuid();
            $permIds[$pcode] = $pid;
            DB::table('permissions')->insert([
                'id' => $pid, 'code' => $pcode, 'module_code' => $mcode, 'description' => $desc,
                'is_sensitive' => $sens, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $rolePermMap = [
            'ROL-02' => array_keys($permIds),
            'ROL-03' => ['settings.view', 'settings.manage', 'staff.manage', 'staff.deactivate', 'inventory.view', 'inventory.manage_setup', 'inventory.manage_blocks', 'rates.view', 'rates.manage', 'guests.view', 'guests.create', 'guests.view_pii', 'guests.merge', 'reservations.view', 'reservations.create', 'reservations.cancel', 'frontdesk.view', 'frontdesk.checkin', 'frontdesk.override_dirty_checkin', 'frontdesk.room_move', 'frontdesk.checkout'],
            'ROL-04' => ['settings.view', 'inventory.view', 'rates.view', 'guests.view', 'guests.create', 'reservations.view', 'reservations.create', 'reservations.cancel', 'frontdesk.view', 'frontdesk.checkin', 'frontdesk.room_move', 'frontdesk.checkout'],
            'ROL-07' => ['inventory.view'], // Strict data minimization (BR-024): zero rates/guests/financials
            'ROL-08' => ['inventory.view'],
        ];
        foreach ($rolePermMap as $rc => $pcodes) {
            foreach ($pcodes as $pc) {
                DB::table('role_permissions')->insert(['role_id' => $roleIds[$rc], 'permission_id' => $permIds[$pc]]);
            }
        }

        // Demo Staff Users (password: PuriBali2026!)
        $hash = Hash::make('PuriBali2026!');
        $users = [
            ['30000000-0000-4000-8000-000000000001', 'Made Arya (Super Admin)', 'admin@puribali.local', [[$propA, 'ROL-01'], [$propB, 'ROL-01']]],
            ['30000000-0000-4000-8000-000000000002', 'Ni Luh Sari (Manager Sanur)', 'manager@puribali.local', [[$propA, 'ROL-03']]],
            ['30000000-0000-4000-8000-000000000003', 'Putu Gede (Front Desk Sanur)', 'frontdesk@puribali.local', [[$propA, 'ROL-04']]],
            ['30000000-0000-4000-8000-000000000004', 'Kadek Ayu (Housekeeping Sanur)', 'housekeeping@puribali.local', [[$propA, 'ROL-07']]],
            ['30000000-0000-4000-8000-000000000005', 'Wayan Bima (Manager Ubud)', 'ubud.manager@puribali.local', [[$propB, 'ROL-03']]],
        ];
        foreach ($users as [$uid, $name, $email, $assigns]) {
            DB::table('users')->insert([
                'id' => $uid, 'organization_id' => $orgId, 'full_name' => $name,
                'email' => $email, 'password' => $hash, 'status' => 'active',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($assigns as [$pid, $rc]) {
                DB::table('user_property_roles')->insert([
                    'id' => (string) Str::uuid(), 'user_id' => $uid, 'property_id' => $pid,
                    'role_id' => $roleIds[$rc], 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        // Seed Room Types, Rooms, Rate Plans & 30-Day Buckets for Property A & B
        $this->seedPropertyInventory($propA, [
            ['DLX', 'Deluxe Garden Room', 1200000.00, ['101', '102', '103', '104']],
            ['STE', 'Ocean Suite', 2100000.00, ['201', '202', '203', '204']],
            ['PVL', 'Private Pool Villa', 3800000.00, ['301', '302', '303', '304']],
        ]);
        $this->seedPropertyInventory($propB, [
            ['UVL', 'Ubud Jungle Villa', 4500000.00, ['V01', 'V02', 'V03', 'V04']],
        ]);

        // Seed Sample Guests (including duplicate email pair in Property A for merge testing)
        DB::table('guests')->insert([
            [
                'id' => '40000000-0000-4000-8000-000000000001', 'property_id' => $propA,
                'first_name' => 'Sarah', 'last_name' => 'Mitchell', 'email' => 'sarah.mitchell@example.com',
                'phone' => '+61-412-555-019', 'nationality' => 'AU', 'id_type' => 'passport',
                'id_number_encrypted' => Crypt::encryptString('PA8823941'), 'id_number_last4' => '3941',
                'vip_tier' => 'gold', 'preferences' => 'High floor, non-smoking, late arrival',
                'status' => 'active', 'created_at' => now()->subDays(10), 'updated_at' => now(),
            ],
            [
                'id' => '40000000-0000-4000-8000-000000000002', 'property_id' => $propA,
                'first_name' => 'Sarah M.', 'last_name' => 'Mitchell', 'email' => 'sarah.mitchell@example.com',
                'phone' => '+61-412-555-019', 'nationality' => 'AU', 'id_type' => 'passport',
                'id_number_encrypted' => Crypt::encryptString('PA8823941'), 'id_number_last4' => '3941',
                'vip_tier' => 'none', 'preferences' => 'Duplicate OTA profile',
                'status' => 'active', 'created_at' => now()->subDays(2), 'updated_at' => now(),
            ],
            [
                'id' => '40000000-0000-4000-8000-000000000003', 'property_id' => $propB,
                'first_name' => 'Budi', 'last_name' => 'Santoso', 'email' => 'budi.ubud@example.com',
                'phone' => '+62-812-3456-7890', 'nationality' => 'ID', 'id_type' => 'ktp',
                'id_number_encrypted' => Crypt::encryptString('5171011205880004'), 'id_number_last4' => '0004',
                'vip_tier' => 'platinum', 'preferences' => 'Ubud property exclusive guest',
                'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
            ],
        ]);
    }

    private function seedPropertyInventory(string $propertyId, array $specs): void
    {
        $cpId = (string) Str::uuid();
        $dpId = (string) Str::uuid();
        $rpBarId = (string) Str::uuid();

        DB::table('cancellation_policies')->insert([
            'id' => $cpId, 'property_id' => $propertyId, 'name' => 'Flexible 48h Free Cancel',
            'free_cancel_hours_before_checkin' => 48, 'penalty_type' => 'first_night',
            'noshow_penalty_type' => 'first_night', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('deposit_policies')->insert([
            'id' => $dpId, 'property_id' => $propertyId, 'name' => 'First Night Deposit',
            'deposit_type' => 'first_night', 'due_timing' => 'at_booking', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('rate_plans')->insert([
            'id' => $rpBarId, 'property_id' => $propertyId, 'code' => 'BAR', 'name' => 'Best Available Rate (Breakfast Incl.)',
            'cancellation_policy_id' => $cpId, 'deposit_policy_id' => $dpId, 'meal_plan' => 'breakfast',
            'is_refundable' => true, 'is_public_booking_engine' => true, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $start = Carbon::parse('2026-12-01');
        foreach ($specs as [$code, $name, $rate, $roomNums]) {
            $rtId = (string) Str::uuid();
            DB::table('room_types')->insert([
                'id' => $rtId, 'property_id' => $propertyId, 'code' => $code, 'name' => $name,
                'base_occupancy' => 2, 'max_adults' => 2, 'max_children' => 1, 'bed_config' => '1 King Bed',
                'base_rate' => $rate, 'currency' => 'IDR', 'amenities' => json_encode(['WiFi', 'AC', 'Pool Access']),
                'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);

            foreach ($roomNums as $idx => $num) {
                DB::table('rooms')->insert([
                    'id' => (string) Str::uuid(), 'property_id' => $propertyId, 'room_type_id' => $rtId,
                    'room_number' => $num, 'floor' => substr($num, 0, 1), 'occupancy_status' => 'vacant',
                    'hk_status' => $idx === 0 ? 'dirty' : 'inspected', 'restriction_status' => 'none',
                    'is_rush' => false, 'version' => 1, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            for ($d = 0; $d < 30; $d++) {
                $stayDate = $start->copy()->addDays($d)->toDateString();
                DB::table('inventory_date_buckets')->insert([
                    'id' => (string) Str::uuid(), 'property_id' => $propertyId, 'room_type_id' => $rtId,
                    'stay_date' => $stayDate, 'physical_count' => count($roomNums), 'ooo_count' => 0,
                    'reserved_count' => 0, 'blocked_unpicked_count' => 0, 'hold_count' => 0,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('nightly_rates')->insert([
                    'id' => (string) Str::uuid(), 'property_id' => $propertyId, 'rate_plan_id' => $rpBarId,
                    'room_type_id' => $rtId, 'stay_date' => $stayDate, 'rate_amount' => $rate,
                    'currency' => 'IDR', 'min_los' => 1, 'cta' => false, 'ctd' => false, 'stop_sell' => false,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }
}
