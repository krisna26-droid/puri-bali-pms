<?php

namespace Database\Seeders;

use App\Modules\Reservation\Services\ReservationService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Wave2DemoSeeder extends Seeder
{
    public function run(): void
    {
        // Ensure Wave 2 permissions exist even on an already-seeded Wave 1 DB
        $w2Perms = [
            ['reservations.view', 'M06', 'View tape chart and reservations', false],
            ['reservations.create', 'M06', 'Create reservations and assign rooms', false],
            ['reservations.cancel', 'M06', 'Cancel reservations or mark no-show', true],
            ['frontdesk.view', 'M07', 'View front desk queues', false],
            ['frontdesk.checkin', 'M07', 'Execute 4-gate check-in and walk-in', false],
            ['frontdesk.override_dirty_checkin', 'M07', 'Override dirty-room check-in gate (Manager/Owner)', true],
            ['frontdesk.room_move', 'M07', 'Move in-house guest to another ready room', false],
            ['frontdesk.checkout', 'M07', 'Check out in-house guests', false],
        ];
        foreach ($w2Perms as [$code, $mod, $desc, $sens]) {
            if (! DB::table('permissions')->where('code', $code)->exists()) {
                $pid = (string) Str::uuid();
                DB::table('permissions')->insert([
                    'id' => $pid, 'code' => $code, 'module_code' => $mod, 'description' => $desc,
                    'is_sensitive' => $sens, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $roles = $code === 'frontdesk.override_dirty_checkin' ? ['ROL-02', 'ROL-03'] : ['ROL-02', 'ROL-03', 'ROL-04'];
                $roleIds = DB::table('roles')->whereIn('code', $roles)->pluck('id');
                foreach ($roleIds as $rid) {
                    DB::table('role_permissions')->insertOrIgnore(['role_id' => $rid, 'permission_id' => $pid]);
                }
            }
        }

        if (DB::table('reservations')->exists()) {
            return;
        }

        $propA = DB::table('properties')->where('code', 'PBH-SANUR')->first();
        if (! $propA) {
            return;
        }

        $dlx = DB::table('room_types')->where('property_id', $propA->id)->where('code', 'DLX')->first();
        $ste = DB::table('room_types')->where('property_id', $propA->id)->where('code', 'STE')->first();
        $bar = DB::table('rate_plans')->where('property_id', $propA->id)->where('code', 'BAR')->first();
        $room101 = DB::table('rooms')->where('property_id', $propA->id)->where('room_number', '101')->first(); // dirty!
        $room202 = DB::table('rooms')->where('property_id', $propA->id)->where('room_number', '202')->first(); // inspected!
        $admin = DB::table('users')->where('email', 'admin@puribali.local')->first();
        $guest1 = DB::table('guests')->where('id', '40000000-0000-4000-8000-000000000001')->first();

        if (! $dlx || ! $ste || ! $bar || ! $room101 || ! $room202 || ! $admin || ! $guest1) {
            return;
        }

        /** @var ReservationService $svc */
        $svc = app(ReservationService::class);

        // Arrival #1: Assigned to Room 101 (Dirty -> tests Gate 2 block + Rush pin / Manager override)
        $svc->createReservation($propA, $admin->id, 'ROL-01', [
            'primary_guest_id' => $guest1->id,
            'room_type_id' => $dlx->id,
            'rate_plan_id' => $bar->id,
            'room_id' => $room101->id,
            'check_in_date' => '2026-12-01',
            'check_out_date' => '2026-12-04',
            'adults' => 2,
            'source' => 'direct',
            'notes' => 'VIP Gold arrival — assigned to Room 101 (currently Dirty)',
        ]);

        // Arrival #2: Assigned to Room 202 (Inspected -> ready for immediate 4-gate check-in)
        $svc->createReservation($propA, $admin->id, 'ROL-01', [
            'primary_guest_id' => $guest1->id,
            'room_type_id' => $ste->id,
            'rate_plan_id' => $bar->id,
            'room_id' => $room202->id,
            'check_in_date' => '2026-12-01',
            'check_out_date' => '2026-12-03',
            'adults' => 2,
            'source' => 'direct',
            'notes' => 'Ready Ocean Suite arrival',
        ]);
    }
}
