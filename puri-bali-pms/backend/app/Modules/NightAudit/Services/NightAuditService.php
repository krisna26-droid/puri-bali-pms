<?php

namespace App\Modules\NightAudit\Services;

use App\Core\Audit\AuditLogger;
use App\Modules\Finance\Services\FolioService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class NightAuditService
{
    public function __construct(
        private readonly FolioService $folioService,
        private readonly AuditLogger $audit
    ) {
    }

    public function preCheck(string $propertyId): array
    {
        $prop = DB::table('properties')->where('id', $propertyId)->first();
        $bDate = $prop->current_business_date;

        $pendingArrivals = DB::table('reservations')
            ->where('property_id', $propertyId)
            ->where('operational_status', 'confirmed')
            ->where('check_in_date', '<=', $bDate)
            ->count();

        $pendingDepartures = DB::table('reservations')
            ->where('property_id', $propertyId)
            ->where('operational_status', 'checked_in')
            ->where('check_out_date', '<=', $bDate)
            ->count();

        $openShifts = DB::table('cashier_shifts')
            ->where('property_id', $propertyId)
            ->where('status', 'open')
            ->count();

        $inHouseCount = DB::table('reservations')
            ->where('property_id', $propertyId)
            ->where('operational_status', 'checked_in')
            ->count();

        $alreadyRun = DB::table('night_audit_runs')
            ->where('property_id', $propertyId)
            ->where('business_date', $bDate)
            ->where('status', 'completed')
            ->first();

        return [
            'business_date' => $bDate,
            'next_business_date' => Carbon::parse($bDate)->addDay()->toDateString(),
            'can_run' => ($pendingArrivals === 0 && $pendingDepartures === 0 && ! $alreadyRun),
            'already_completed' => (bool) $alreadyRun,
            'hard_blockers' => [
                'pending_arrivals' => $pendingArrivals,
                'pending_departures' => $pendingDepartures,
            ],
            'warnings' => [
                'open_cashier_shifts' => $openShifts,
            ],
            'in_house_reservations' => $inHouseCount,
        ];
    }

    public function run(string $propertyId, string $actorUserId, string $actorRole): array
    {
        return DB::transaction(function () use ($propertyId, $actorUserId, $actorRole): array {
            $prop = DB::table('properties')->where('id', $propertyId)->lockForUpdate()->first();
            $bDate = $prop->current_business_date;

            $existing = DB::table('night_audit_runs')
                ->where('property_id', $propertyId)
                ->where('business_date', $bDate)
                ->where('status', 'completed')
                ->first();

            if ($existing) {
                return ['status' => 'idempotent_replay', 'run' => $existing];
            }

            $check = $this->preCheck($propertyId);
            if ($check['hard_blockers']['pending_arrivals'] > 0 || $check['hard_blockers']['pending_departures'] > 0) {
                return ['status' => 'blocked', 'pre_check' => $check];
            }

            $inHouse = DB::table('reservations')
                ->where('property_id', $propertyId)
                ->where('operational_status', 'checked_in')
                ->get();

            $roomsPosted = 0;
            $revenueTotal = '0.00';
            $taxTotal = '0.00';

            foreach ($inHouse as $res) {
                $folio = $this->folioService->ensurePrimaryFolio($propertyId, $res->id, $res->primary_guest_id, $actorUserId);
                $resRoom = DB::table('reservation_rooms')->where('reservation_id', $res->id)->first();
                if (! $resRoom) {
                    continue;
                }

                $daily = DB::table('reservation_daily_rates')
                    ->where('reservation_room_id', $resRoom->id)
                    ->where('stay_date', $bDate)
                    ->first();

                $unitRate = $daily ? (float) $daily->base_rate : (float) DB::table('room_types')->where('id', $resRoom->room_type_id)->value('base_rate');
                $srcRef = "night_audit:{$bDate}:{$res->id}";

                $posted = $this->folioService->postCharge(
                    $propertyId,
                    $folio->id,
                    'room_charge',
                    "Room & Bali Tax ({$bDate}) — {$res->confirmation_code}",
                    1,
                    $unitRate,
                    true,
                    $bDate,
                    $actorUserId,
                    $actorRole,
                    $srcRef
                );

                if (! $posted['duplicate']) {
                    $roomsPosted++;
                    $revenueTotal = bcadd($revenueTotal, (string) $posted['item']->subtotal_amount, 2);
                    $taxTotal = bcadd($taxTotal, bcadd((string) $posted['item']->service_charge_amount, (string) $posted['item']->tax_amount, 2), 2);
                }
            }

            $nextDate = Carbon::parse($bDate)->addDay()->toDateString();
            DB::table('properties')->where('id', $propertyId)->update([
                'current_business_date' => $nextDate,
                'updated_at' => now(),
            ]);

            $runId = (string) Str::uuid();
            DB::table('night_audit_runs')->insert([
                'id' => $runId,
                'property_id' => $propertyId,
                'business_date' => $bDate,
                'next_business_date' => $nextDate,
                'idempotency_key' => "NA-{$propertyId}-{$bDate}",
                'status' => 'completed',
                'rooms_posted_count' => $roomsPosted,
                'room_revenue_posted' => $revenueTotal,
                'tax_posted' => $taxTotal,
                'summary_snapshot' => json_encode([
                    'in_house' => $inHouse->count(),
                    'rooms_posted' => $roomsPosted,
                    'room_revenue_posted' => $revenueTotal,
                    'tax_posted' => $taxTotal,
                ]),
                'executed_by' => $actorUserId,
                'executed_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit->record(
                $prop->organization_id,
                $propertyId,
                $actorUserId,
                $actorRole,
                'NIGHT_AUDIT_COMPLETED',
                'night_audit_run',
                $runId,
                ['business_date' => $bDate],
                ['business_date' => $nextDate, 'rooms_posted' => $roomsPosted, 'revenue' => $revenueTotal]
            );

            return [
                'status' => 'completed',
                'run' => DB::table('night_audit_runs')->where('id', $runId)->first(),
            ];
        });
    }
}
