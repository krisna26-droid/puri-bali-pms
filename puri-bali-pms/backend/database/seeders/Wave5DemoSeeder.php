<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Wave5DemoSeeder extends Seeder
{
    public function run(): void
    {
        $w5Perms = [
            ['channels.view', 'M18', 'View connected OTA channels, mappings, and sync logs', false, ['ROL-02', 'ROL-03', 'ROL-04']],
            ['channels.manage', 'M18', 'Push ARI updates and manage OTA mappings', true, ['ROL-02', 'ROL-03']],
            ['booking_engine.manage', 'M17', 'Manage Direct Booking Engine promo codes and offers', false, ['ROL-02', 'ROL-03']],
        ];

        foreach ($w5Perms as [$code, $mod, $desc, $sens, $roleCodes]) {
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

        $propA = '20000000-0000-4000-8000-000000000001';
        if (! DB::table('properties')->where('id', $propA)->exists()) {
            return;
        }

        // Seed Direct Booking Promo Codes
        $promos = [
            ['BALI15', 'percentage', 15.00],
            ['SANUR250K', 'fixed', 250000.00],
        ];
        foreach ($promos as [$code, $type, $val]) {
            if (! DB::table('promo_codes')->where('property_id', $propA)->where('code', $code)->exists()) {
                DB::table('promo_codes')->insert([
                    'id' => (string) Str::uuid(),
                    'property_id' => $propA,
                    'code' => $code,
                    'discount_type' => $type,
                    'discount_value' => $val,
                    'valid_from' => '2026-01-01',
                    'valid_to' => '2027-12-31',
                    'max_uses' => 500,
                    'used_count' => 0,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        // Seed OTA Channels & Mappings
        $ratePlanId = DB::table('rate_plans')->where('property_id', $propA)->value('id');
        $roomTypes = DB::table('room_types')->where('property_id', $propA)->get();

        $channels = [
            ['BOOKING_COM', 'Booking.com', 15.00, 'ota_booking_dev_secret'],
            ['AGODA', 'Agoda', 16.50, 'ota_agoda_dev_secret'],
        ];

        foreach ($channels as [$code, $name, $comm, $secret]) {
            $ch = DB::table('ota_channels')->where('property_id', $propA)->where('channel_code', $code)->first();
            $chId = $ch ? $ch->id : (string) Str::uuid();
            if (! $ch) {
                DB::table('ota_channels')->insert([
                    'id' => $chId,
                    'property_id' => $propA,
                    'channel_code' => $code,
                    'channel_name' => $name,
                    'status' => 'connected',
                    'commission_pct' => $comm,
                    'api_webhook_secret' => $secret,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            if ($ratePlanId) {
                foreach ($roomTypes as $rt) {
                    $extRoom = $code . '_' . $rt->code;
                    if (! DB::table('ota_room_mappings')->where('ota_channel_id', $chId)->where('external_room_id', $extRoom)->exists()) {
                        DB::table('ota_room_mappings')->insert([
                            'id' => (string) Str::uuid(),
                            'property_id' => $propA,
                            'ota_channel_id' => $chId,
                            'room_type_id' => $rt->id,
                            'rate_plan_id' => $ratePlanId,
                            'external_room_id' => $extRoom,
                            'external_rate_id' => $code . '_BAR',
                            'is_active' => true,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }
        }
    }
}
