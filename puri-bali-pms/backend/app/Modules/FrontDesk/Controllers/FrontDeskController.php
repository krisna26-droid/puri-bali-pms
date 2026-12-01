<?php

namespace App\Modules\FrontDesk\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Context\PropertyContext;
use App\Core\Http\Controllers\ApiController;
use App\Modules\Reservation\Services\ReservationService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FrontDeskController extends ApiController
{
    public function __construct(
        private readonly PropertyContext $context,
        private readonly ReservationService $reservationService,
        private readonly AuditLogger $audit,
    ) {}

    public function queue(Request $request): JsonResponse
    {
        $property = $this->context->property();
        $bdate = $property->current_business_date;

        $base = fn () => DB::table('reservations as r')
            ->join('guests as g', 'g.id', '=', 'r.primary_guest_id')
            ->leftJoin('room_assignments as ra', function ($j): void {
                $j->on('ra.reservation_id', '=', 'r.id')->whereIn('ra.status', ['assigned', 'active']);
            })
            ->leftJoin('rooms as rm', 'rm.id', '=', 'ra.room_id')
            ->where('r.property_id', $property->id)
            ->select('r.*', 'g.first_name', 'g.last_name', 'g.id_number_last4', 'rm.id as assigned_room_id', 'rm.room_number', 'rm.hk_status', 'rm.occupancy_status', 'rm.restriction_status', 'rm.is_rush');

        $arrivals = $base()->where('r.operational_status', 'confirmed')->where('r.check_in_date', '<=', $bdate)->orderBy('r.check_in_date')->get();
        $inHouse = $base()->where('r.operational_status', 'checked_in')->orderBy('rm.room_number')->get();
        $departures = $base()->where('r.operational_status', 'checked_in')->where('r.check_out_date', '<=', $bdate)->orderBy('rm.room_number')->get();

        return $this->ok([
            'business_date' => $bdate,
            'arrivals' => $arrivals,
            'in_house' => $inHouse,
            'departures' => $departures,
        ], 'Front desk queues loaded.', 200, $request);
    }

    /**
     * 4-Gate Check-In Enforcement (BR-014, BR-015 / TC-011, TC-012, TC-013).
     */
    public function checkIn(Request $request, string $id): JsonResponse
    {
        $property = $this->context->property();
        $settings = DB::table('property_settings')->where('property_id', $property->id)->first();
        $res = DB::table('reservations')->where('property_id', $property->id)->where('id', $id)->first();

        if (! $res) {
            return $this->fail('RESOURCE_NOT_FOUND', 'Reservation not found.', 404, [], $request);
        }
        if ($res->operational_status !== 'confirmed') {
            return $this->fail('INVALID_STATE', 'Only confirmed reservations can check in.', 422, [], $request);
        }

        // Gate 1: Physical Room Assigned
        $assignment = DB::table('room_assignments')
            ->where('reservation_id', $res->id)
            ->where('status', 'assigned')
            ->first();

        if (! $assignment) {
            return $this->fail('CHECKIN_GATE1_NO_ROOM', 'Gate 1 Failed: A physical room must be assigned before check-in.', 422, [], $request);
        }

        $room = DB::table('rooms')->where('id', $assignment->room_id)->first();
        if (! $room || $room->restriction_status === 'ooo') {
            return $this->fail('CHECKIN_ROOM_OOO', 'Assigned room is Out of Order (OOO). Reassign before check-in.', 409, [], $request);
        }

        // Gate 2: Room Housekeeping Readiness (BR-014, BR-015, BR-021)
        $readyStates = ($settings && $settings->hk_inspection_required) ? ['inspected'] : ['clean', 'inspected'];
        $dirtyOverride = (bool) $request->boolean('override_dirty_room', false);

        if (! in_array($room->hk_status, $readyStates, true)) {
            if (! $dirtyOverride) {
                return $this->fail(
                    'CHECKIN_GATE2_ROOM_NOT_READY',
                    "Gate 2 Failed: Room {$room->room_number} is '{$room->hk_status}' (required: ".implode('/', $readyStates).'). Pin Rush or request Manager override.',
                    409,
                    ['room_id' => $room->id, 'hk_status' => $room->hk_status],
                    $request
                );
            }

            if (! $this->context->hasPermission('frontdesk.override_dirty_checkin')) {
                return $this->fail('FORBIDDEN', 'Dirty-room check-in override requires Property Manager or Owner permission (BR-015).', 403, [], $request);
            }

            if (trim((string) $request->input('override_reason', '')) === '') {
                return $this->fail('VALIDATION_ERROR', 'override_reason is mandatory when overriding a dirty room.', 422, [], $request);
            }
        }

        // Gate 3: Guest ID Verified
        $guest = DB::table('guests')->where('id', $res->primary_guest_id)->first();
        if (! $guest || empty($guest->id_number_last4)) {
            return $this->fail('CHECKIN_GATE3_ID_MISSING', 'Gate 3 Failed: Guest identity document must be recorded before check-in.', 422, [], $request);
        }

        // Gate 4: Guarantee Verified
        if (! $res->guarantee_verified) {
            return $this->fail('CHECKIN_GATE4_GUARANTEE_REQUIRED', 'Gate 4 Failed: Deposit or payment guarantee must be verified before check-in.', 422, [], $request);
        }

        DB::transaction(function () use ($res, $assignment, $room): void {
            DB::table('reservations')->where('id', $res->id)->update([
                'operational_status' => 'checked_in',
                'checked_in_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('room_assignments')->where('id', $assignment->id)->update([
                'status' => 'active',
                'updated_at' => now(),
            ]);
            DB::table('rooms')->where('id', $room->id)->update([
                'occupancy_status' => 'occupied',
                'is_rush' => false,
                'version' => DB::raw('version + 1'),
                'updated_at' => now(),
            ]);
        });

        $this->audit->record(
            organizationId: $property->organization_id,
            propertyId: $property->id,
            actorUserId: $request->user()->id,
            actorRole: $this->context->roleCode(),
            eventCode: $dirtyOverride ? 'frontdesk.checked_in_dirty_override' : 'frontdesk.checked_in',
            entityType: 'reservation',
            entityId: $res->id,
            afterState: ['room_number' => $room->room_number, 'dirty_override' => $dirtyOverride],
            reason: $dirtyOverride ? (string) $request->input('override_reason') : 'All 4 readiness gates passed',
        );

        return $this->ok(['reservation_id' => $res->id, 'operational_status' => 'checked_in', 'room_number' => $room->room_number], 'Guest checked in successfully.', 200, $request);
    }

    /**
     * Atomic In-House Room Move / Transfer (BR-017 / TC-014).
     */
    public function roomMove(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'target_room_id' => ['required', 'string'],
            'reason' => ['required', 'string', 'max:250'],
        ]);

        $property = $this->context->property();
        $res = DB::table('reservations')->where('property_id', $property->id)->where('id', $id)->first();
        if (! $res || $res->operational_status !== 'checked_in') {
            return $this->fail('INVALID_STATE', 'Room move requires an active checked-in reservation.', 422, [], $request);
        }

        $oldAssign = DB::table('room_assignments')->where('reservation_id', $res->id)->where('status', 'active')->first();
        $targetRoom = DB::table('rooms')
            ->where('property_id', $property->id)
            ->where('id', $validated['target_room_id'])
            ->where('occupancy_status', 'vacant')
            ->where('restriction_status', 'none')
            ->whereIn('hk_status', ['clean', 'inspected'])
            ->first();

        if (! $oldAssign || ! $targetRoom) {
            return $this->fail('TARGET_ROOM_NOT_READY', 'Target room must be vacant, unrestricted, and clean/inspected.', 409, [], $request);
        }

        $moveFromDate = max($property->current_business_date, $oldAssign->start_date);

        try {
            DB::transaction(function () use ($property, $res, $oldAssign, $targetRoom, $moveFromDate, $request): void {
                // Release remaining nights on old room
                DB::table('room_assignment_nights')
                    ->where('room_assignment_id', $oldAssign->id)
                    ->where('stay_date', '>=', $moveFromDate)
                    ->delete();

                DB::table('room_assignments')->where('id', $oldAssign->id)->update([
                    'status' => 'moved_out',
                    'end_date' => $moveFromDate,
                    'updated_at' => now(),
                ]);

                // Occupy new room nights (protected by uk_room_night_no_overlap)
                $this->reservationService->assignPhysicalRoomNights(
                    $property->id,
                    $res->id,
                    $oldAssign->reservation_room_id,
                    $targetRoom->id,
                    $moveFromDate,
                    $res->check_out_date,
                    $request->user()->id,
                    'active',
                );

                // Atomic room status update: old room -> vacant + dirty (BR-017), new room -> occupied
                DB::table('rooms')->where('id', $oldAssign->room_id)->update([
                    'occupancy_status' => 'vacant',
                    'hk_status' => 'dirty',
                    'version' => DB::raw('version + 1'),
                    'updated_at' => now(),
                ]);
                DB::table('rooms')->where('id', $targetRoom->id)->update([
                    'occupancy_status' => 'occupied',
                    'version' => DB::raw('version + 1'),
                    'updated_at' => now(),
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            return $this->fail('ROOM_ASSIGNMENT_OVERLAP', 'Target room has a conflicting future assignment.', 409, [], $request);
        }

        $this->audit->record(
            organizationId: $property->organization_id,
            propertyId: $property->id,
            actorUserId: $request->user()->id,
            actorRole: $this->context->roleCode(),
            eventCode: 'frontdesk.room_moved',
            entityType: 'reservation',
            entityId: $res->id,
            beforeState: ['room_id' => $oldAssign->room_id],
            afterState: ['room_id' => $targetRoom->id, 'old_room_hk_status' => 'dirty'],
            reason: $validated['reason'],
        );

        return $this->ok(['reservation_id' => $res->id, 'new_room_number' => $targetRoom->room_number], 'Guest moved to new room; old room marked dirty.', 200, $request);
    }

    /**
     * Atomic Departure Check-Out (BR-020 / TC-016).
     */
    public function checkOut(Request $request, string $id): JsonResponse
    {
        $property = $this->context->property();
        $res = DB::table('reservations')->where('property_id', $property->id)->where('id', $id)->first();
        if (! $res || $res->operational_status !== 'checked_in') {
            return $this->fail('INVALID_STATE', 'Only checked-in reservations can check out.', 422, [], $request);
        }

        $activeAssign = DB::table('room_assignments')->where('reservation_id', $res->id)->where('status', 'active')->first();

        DB::transaction(function () use ($res, $activeAssign): void {
            DB::table('reservations')->where('id', $res->id)->update([
                'operational_status' => 'checked_out',
                'checked_out_at' => now(),
                'updated_at' => now(),
            ]);

            if ($activeAssign) {
                DB::table('room_assignments')->where('id', $activeAssign->id)->update([
                    'status' => 'released',
                    'updated_at' => now(),
                ]);
                DB::table('room_assignment_nights')->where('room_assignment_id', $activeAssign->id)->delete();
                DB::table('rooms')->where('id', $activeAssign->room_id)->update([
                    'occupancy_status' => 'vacant',
                    'hk_status' => 'dirty',
                    'version' => DB::raw('version + 1'),
                    'updated_at' => now(),
                ]);
            }
        });

        $this->audit->record(
            organizationId: $property->organization_id,
            propertyId: $property->id,
            actorUserId: $request->user()->id,
            actorRole: $this->context->roleCode(),
            eventCode: 'frontdesk.checked_out',
            entityType: 'reservation',
            entityId: $res->id,
            afterState: ['operational_status' => 'checked_out', 'room_hk_status' => 'dirty'],
        );

        return $this->ok(['reservation_id' => $res->id, 'operational_status' => 'checked_out'], 'Guest checked out; room atomically set to Vacant + Dirty.', 200, $request);
    }

    /**
     * Walk-In Atomic Booking + Check-In (WF-005 / TC-010).
     */
    public function walkIn(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'primary_guest_id' => ['required', 'string'],
            'room_type_id' => ['required', 'string'],
            'rate_plan_id' => ['required', 'string'],
            'room_id' => ['required', 'string'],
            'check_out_date' => ['required', 'date'],
        ]);

        $property = $this->context->property();
        $created = $this->reservationService->createReservation(
            $property,
            $request->user()->id,
            $this->context->roleCode(),
            array_merge($validated, [
                'check_in_date' => $property->current_business_date,
                'source' => 'walk_in',
                'guarantee_verified' => true,
            ]),
        );

        if (isset($created['error_code'])) {
            return $this->fail($created['error_code'], $created['message'], $created['status'], [], $request);
        }

        // Immediately execute 4-gate check-in
        $checkInRes = $this->checkIn($request, $created['id']);
        if ($checkInRes->getStatusCode() !== 200) {
            return $checkInRes;
        }

        return $this->ok([
            'reservation_id' => $created['id'],
            'confirmation_code' => $created['confirmation_code'],
            'operational_status' => 'checked_in',
        ], 'Walk-in guest booked and checked in atomically.', 201, $request);
    }

    /**
     * Pin an arrival dirty room as Rush (BR-026).
     */
    public function pinRush(Request $request, string $roomId): JsonResponse
    {
        $property = $this->context->property();
        $updated = DB::table('rooms')
            ->where('property_id', $property->id)
            ->where('id', $roomId)
            ->update(['is_rush' => true, 'updated_at' => now()]);

        if (! $updated) {
            return $this->fail('RESOURCE_NOT_FOUND', 'Room not found in active property.', 404, [], $request);
        }

        return $this->ok(['room_id' => $roomId, 'is_rush' => true], 'Room pinned as Rush priority.', 200, $request);
    }
}
