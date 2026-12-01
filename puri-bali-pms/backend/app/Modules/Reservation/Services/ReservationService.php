<?php

namespace App\Modules\Reservation\Services;

use App\Core\Audit\AuditLogger;
use App\Modules\Inventory\Services\InventoryLockService;
use App\Modules\Inventory\Services\TaxQuoteService;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ReservationService
{
    public function __construct(
        private readonly InventoryLockService $lockService,
        private readonly TaxQuoteService $quoteService,
        private readonly AuditLogger $audit,
    ) {}

    public function createReservation(
        object $property,
        string $actorUserId,
        string $actorRole,
        array $payload
    ): array {
        $quote = $this->quoteService->quoteStay(
            $property->id,
            $payload['room_type_id'],
            $payload['rate_plan_id'],
            $payload['check_in_date'],
            $payload['check_out_date'],
        );

        if (! $quote['valid']) {
            return ['error_code' => 'RATE_RESTRICTION_VIOLATION', 'status' => 422, 'message' => implode('; ', $quote['violations'])];
        }

        $guest = DB::table('guests')
            ->where('property_id', $property->id)
            ->where('id', $payload['primary_guest_id'])
            ->where('status', 'active')
            ->first();

        if (! $guest) {
            return ['error_code' => 'RESOURCE_NOT_FOUND', 'status' => 404, 'message' => 'Guest not found in active property.'];
        }

        $roomId = $payload['room_id'] ?? null;
        if ($roomId) {
            $room = DB::table('rooms')
                ->where('property_id', $property->id)
                ->where('id', $roomId)
                ->where('room_type_id', $payload['room_type_id'])
                ->where('is_active', true)
                ->first();
            if (! $room) {
                return ['error_code' => 'INVALID_ROOM', 'status' => 422, 'message' => 'Assigned room does not belong to selected room type or property.'];
            }
            if ($room->restriction_status === 'ooo') {
                return ['error_code' => 'ROOM_OUT_OF_ORDER', 'status' => 409, 'message' => 'Cannot assign an Out-of-Order (OOO) room.'];
            }
        }

        $resId = (string) Str::uuid();
        $resRoomId = (string) Str::uuid();
        $confCode = 'PB-'.strtoupper(Str::random(7));

        try {
            $result = $this->lockService->withSortedBucketLock(
                $property->id,
                [$payload['room_type_id']],
                $payload['check_in_date'],
                $payload['check_out_date'],
                function ($buckets) use ($property, $actorUserId, $payload, $quote, $resId, $resRoomId, $confCode, $roomId) {
                    if ($buckets->count() < $quote['nights']) {
                        return ['error_code' => 'INVENTORY_NOT_INITIALIZED', 'status' => 409, 'message' => 'Inventory date buckets missing for requested stay range.'];
                    }

                    foreach ($buckets as $b) {
                        $sellable = (int) $b->physical_count - (int) $b->ooo_count - (int) $b->reserved_count - (int) $b->blocked_unpicked_count - (int) $b->hold_count;
                        if ($sellable < 1) {
                            return ['error_code' => 'INVENTORY_UNAVAILABLE', 'status' => 409, 'message' => "Room type sold out on {$b->stay_date}."];
                        }
                    }

                    DB::table('reservations')->insert([
                        'id' => $resId,
                        'property_id' => $property->id,
                        'confirmation_code' => $confCode,
                        'primary_guest_id' => $payload['primary_guest_id'],
                        'check_in_date' => $payload['check_in_date'],
                        'check_out_date' => $payload['check_out_date'],
                        'adults' => $payload['adults'] ?? 2,
                        'children' => $payload['children'] ?? 0,
                        'operational_status' => 'confirmed',
                        'financial_status' => 'unpaid',
                        'source' => $payload['source'] ?? 'direct',
                        'guarantee_verified' => (bool) ($payload['guarantee_verified'] ?? true),
                        'total_estimated' => $quote['grand_total'],
                        'currency' => $quote['currency'],
                        'created_by' => $actorUserId,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    DB::table('reservation_rooms')->insert([
                        'id' => $resRoomId,
                        'property_id' => $property->id,
                        'reservation_id' => $resId,
                        'room_type_id' => $payload['room_type_id'],
                        'rate_plan_id' => $payload['rate_plan_id'],
                        'adults' => $payload['adults'] ?? 2,
                        'children' => $payload['children'] ?? 0,
                        'subtotal_amount' => $quote['subtotal'],
                        'service_charge_amount' => $quote['service_charge_total'],
                        'tax_amount' => $quote['tax_total'],
                        'total_amount' => $quote['grand_total'],
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    foreach ($quote['nightly_breakdown'] as $night) {
                        DB::table('reservation_daily_rates')->insert([
                            'id' => (string) Str::uuid(),
                            'property_id' => $property->id,
                            'reservation_room_id' => $resRoomId,
                            'stay_date' => $night['stay_date'],
                            'base_rate' => $night['base_rate'],
                            'service_charge' => $night['service_charge'],
                            'tax_amount' => $night['tax_amount'],
                            'total_night_amount' => $night['night_total'],
                            'tax_rule_snapshot' => json_encode($night['tax_rule_snapshot']),
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }

                    foreach ($buckets as $b) {
                        DB::table('inventory_date_buckets')->where('id', $b->id)->increment('reserved_count', 1);
                    }

                    if ($roomId) {
                        $this->assignPhysicalRoomNights($property->id, $resId, $resRoomId, $roomId, $payload['check_in_date'], $payload['check_out_date'], $actorUserId, 'assigned');
                    }

                    if (! empty($payload['notes'])) {
                        DB::table('reservation_notes')->insert([
                            'id' => (string) Str::uuid(),
                            'property_id' => $property->id,
                            'reservation_id' => $resId,
                            'note_type' => 'internal',
                            'content' => $payload['notes'],
                            'created_by' => $actorUserId,
                            'created_at' => now(),
                        ]);
                    }

                    return ['id' => $resId, 'confirmation_code' => $confCode, 'reservation_room_id' => $resRoomId, 'total_estimated' => $quote['grand_total']];
                }
            );
        } catch (UniqueConstraintViolationException) {
            return ['error_code' => 'ROOM_ASSIGNMENT_OVERLAP', 'status' => 409, 'message' => 'Physical room is already assigned for one or more dates in this stay range (A-004).'];
        }

        if (isset($result['error_code'])) {
            return $result;
        }

        $this->audit->record(
            organizationId: $property->organization_id,
            propertyId: $property->id,
            actorUserId: $actorUserId,
            actorRole: $actorRole,
            eventCode: 'reservation.created',
            entityType: 'reservation',
            entityId: $resId,
            afterState: $result,
        );

        return $result;
    }

    public function assignPhysicalRoomNights(
        string $propertyId,
        string $reservationId,
        string $reservationRoomId,
        string $roomId,
        string $startDate,
        string $endDate,
        string $actorUserId,
        string $status = 'assigned'
    ): string {
        $assignId = (string) Str::uuid();
        DB::table('room_assignments')->insert([
            'id' => $assignId,
            'property_id' => $propertyId,
            'reservation_id' => $reservationId,
            'reservation_room_id' => $reservationRoomId,
            'room_id' => $roomId,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'status' => $status,
            'assigned_by' => $actorUserId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $cur = Carbon::parse($startDate);
        $end = Carbon::parse($endDate);
        while ($cur->lt($end)) {
            DB::table('room_assignment_nights')->insert([
                'id' => (string) Str::uuid(),
                'property_id' => $propertyId,
                'room_id' => $roomId,
                'room_assignment_id' => $assignId,
                'reservation_id' => $reservationId,
                'stay_date' => $cur->toDateString(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $cur->addDay();
        }

        return $assignId;
    }

    public function releaseReservationInventory(object $property, object $reservation, string $newStatus, string $actorUserId, string $actorRole, string $reason): array
    {
        $resRoom = DB::table('reservation_rooms')->where('reservation_id', $reservation->id)->first();
        if (! $resRoom) {
            return ['error_code' => 'DATA_INCONSISTENT', 'status' => 500, 'message' => 'Reservation room record missing.'];
        }

        $this->lockService->withSortedBucketLock(
            $property->id,
            [$resRoom->room_type_id],
            $reservation->check_in_date,
            $reservation->check_out_date,
            function ($buckets) use ($reservation, $newStatus): void {
                foreach ($buckets as $b) {
                    if ((int) $b->reserved_count > 0) {
                        DB::table('inventory_date_buckets')->where('id', $b->id)->decrement('reserved_count', 1);
                    }
                }

                DB::table('room_assignment_nights')->where('reservation_id', $reservation->id)->delete();
                DB::table('room_assignments')
                    ->where('reservation_id', $reservation->id)
                    ->whereIn('status', ['assigned', 'active'])
                    ->update(['status' => 'released', 'updated_at' => now()]);

                DB::table('reservations')->where('id', $reservation->id)->update([
                    'operational_status' => $newStatus,
                    'cancelled_at' => $newStatus === 'cancelled' ? now() : $reservation->cancelled_at,
                    'updated_at' => now(),
                ]);
            }
        );

        $this->audit->record(
            organizationId: $property->organization_id,
            propertyId: $property->id,
            actorUserId: $actorUserId,
            actorRole: $actorRole,
            eventCode: "reservation.{$newStatus}",
            entityType: 'reservation',
            entityId: $reservation->id,
            beforeState: ['operational_status' => $reservation->operational_status],
            afterState: ['operational_status' => $newStatus],
            reason: $reason,
        );

        return ['id' => $reservation->id, 'operational_status' => $newStatus];
    }
}
