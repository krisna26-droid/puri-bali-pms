<?php

namespace App\Modules\Housekeeping\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Context\PropertyContext;
use App\Core\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class HousekeepingController extends ApiController
{
    public function __construct(
        private readonly PropertyContext $context,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Prioritized Daily Housekeeping Board with strict BR-024 / INV-19 data minimization:
     * ZERO room rates, folio balances, payments, or guest PII.
     */
    public function board(Request $request): JsonResponse
    {
        $property = $this->context->property();
        $settings = DB::table('property_settings')->where('property_id', $property->id)->first();

        $rooms = DB::table('rooms as r')
            ->join('room_types as rt', 'rt.id', '=', 'r.room_type_id')
            ->where('r.property_id', $property->id)
            ->where('r.is_active', true)
            ->orderByDesc('r.is_rush')
            ->orderByRaw("FIELD(r.hk_status, 'dirty', 'cleaning', 'clean', 'inspected')")
            ->orderBy('r.room_number')
            ->select(
                'r.id',
                'r.room_number',
                'r.floor',
                'r.wing',
                'r.occupancy_status',
                'r.hk_status',
                'r.restriction_status',
                'r.is_rush',
                'r.version',
                'rt.code as room_type_code',
                'rt.name as room_type_name'
            )
            ->get();

        $openTasks = DB::table('housekeeping_tasks')
            ->where('property_id', $property->id)
            ->whereIn('status', ['pending', 'in_progress'])
            ->orderBy('priority')
            ->get()
            ->groupBy('room_id');

        $board = $rooms->map(function ($rm) use ($openTasks) {
            $tasks = $openTasks->get($rm->id, collect())->values()->all();
            return [
                'id' => $rm->id,
                'room_number' => $rm->room_number,
                'floor' => $rm->floor,
                'room_type_code' => $rm->room_type_code,
                'room_type_name' => $rm->room_type_name,
                'occupancy_status' => $rm->occupancy_status,
                'hk_status' => $rm->hk_status,
                'restriction_status' => $rm->restriction_status,
                'is_rush' => (bool) $rm->is_rush,
                'version' => (int) $rm->version,
                'open_tasks' => $tasks,
            ];
        });

        return $this->ok([
            'business_date' => $property->current_business_date,
            'hk_inspection_required' => (bool) ($settings->hk_inspection_required ?? true),
            'rooms' => $board,
        ], 'Prioritized housekeeping board loaded.', 200, $request);
    }

    /**
     * Optimistic-versioned status update supporting the 6-state confirmation protocol (BR-021, BR-022 / TC-018, TC-020).
     */
    public function updateRoomStatus(Request $request, string $roomId): JsonResponse
    {
        $validated = $request->validate([
            'hk_status' => ['required', 'in:dirty,cleaning,clean,inspected'],
            'expected_version' => ['required', 'integer', 'min:1'],
        ]);

        $property = $this->context->property();
        $settings = DB::table('property_settings')->where('property_id', $property->id)->first();
        $room = DB::table('rooms')->where('property_id', $property->id)->where('id', $roomId)->first();

        if (! $room) {
            return $this->fail('RESOURCE_NOT_FOUND', 'Room not found in active property.', 404, [], $request);
        }

        if ($validated['hk_status'] === 'inspected' && ! $this->context->hasPermission('housekeeping.inspect')) {
            return $this->fail('FORBIDDEN', 'Marking a room as Inspected requires supervisor/manager permission (BR-021).', 403, [], $request);
        }

        // Optimistic concurrency guard (BR-022 / TC-020)
        $affected = DB::table('rooms')
            ->where('id', $roomId)
            ->where('property_id', $property->id)
            ->where('version', $validated['expected_version'])
            ->update([
                'hk_status' => $validated['hk_status'],
                'version' => DB::raw('version + 1'),
                'updated_at' => now(),
            ]);

        if ($affected === 0) {
            $latest = DB::table('rooms')->where('id', $roomId)->first();
            return $this->fail(
                'CONFLICT_DETECTED',
                'Room status was modified by another user. Refresh and retry.',
                409,
                ['current_version' => $latest?->version, 'current_hk_status' => $latest?->hk_status],
                $request
            );
        }

        // Update linked housekeeping tasks
        if ($validated['hk_status'] === 'cleaning') {
            DB::table('housekeeping_tasks')->where('room_id', $roomId)->where('status', 'pending')
                ->update(['status' => 'in_progress', 'assigned_to' => $request->user()->id, 'updated_at' => now()]);
        } elseif (in_array($validated['hk_status'], ['clean', 'inspected'], true)) {
            DB::table('housekeeping_tasks')->where('room_id', $roomId)->whereIn('status', ['pending', 'in_progress'])
                ->update([
                    'status' => $validated['hk_status'] === 'inspected' ? 'inspected' : 'completed',
                    'completed_at' => now(),
                    'inspected_by' => $validated['hk_status'] === 'inspected' ? $request->user()->id : null,
                    'updated_at' => now(),
                ]);
        }

        // Broadcast RoomReady notification to Front Desk & Managers when ready for check-in
        $inspectionReq = (bool) ($settings->hk_inspection_required ?? true);
        $becameReady = ($inspectionReq && $validated['hk_status'] === 'inspected') || (! $inspectionReq && $validated['hk_status'] === 'clean');
        if ($becameReady) {
            $recipients = DB::table('user_property_roles as upr')
                ->join('roles as r', 'r.id', '=', 'upr.role_id')
                ->where('upr.property_id', $property->id)
                ->whereIn('r.code', ['ROL-03', 'ROL-04'])
                ->pluck('upr.user_id')
                ->unique();

            foreach ($recipients as $uid) {
                DB::table('notifications')->insert([
                    'id' => (string) Str::uuid(),
                    'property_id' => $property->id,
                    'recipient_user_id' => $uid,
                    'event_type' => 'RoomReady',
                    'severity' => 'info',
                    'title' => "Room {$room->room_number} Ready",
                    'message' => "Room {$room->room_number} is now {$validated['hk_status']} and ready for check-in.",
                    'deep_link_url' => '/front-desk',
                    'created_at' => now(),
                ]);
            }
        }

        $updated = DB::table('rooms')->where('id', $roomId)->first();

        $this->audit->record(
            organizationId: $property->organization_id,
            propertyId: $property->id,
            actorUserId: $request->user()->id,
            actorRole: $this->context->roleCode(),
            eventCode: 'housekeeping.status_changed',
            entityType: 'room',
            entityId: $roomId,
            beforeState: ['hk_status' => $room->hk_status, 'version' => $room->version],
            afterState: ['hk_status' => $updated->hk_status, 'version' => $updated->version],
        );

        return $this->ok([
            'room_id' => $roomId,
            'hk_status' => $updated->hk_status,
            'version' => (int) $updated->version,
            'room_ready_broadcast' => $becameReady,
        ], 'Room housekeeping status confirmed by server.', 200, $request);
    }

    /**
     * Sleeper / Skipper / DND Escalation (BR-025 / TC-021).
     */
    public function reportDiscrepancy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'room_id' => ['required', 'string'],
            'discrepancy_type' => ['required', 'in:sleeper,skipper,dnd'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $property = $this->context->property();
        $room = DB::table('rooms')->where('property_id', $property->id)->where('id', $validated['room_id'])->first();
        if (! $room) {
            return $this->fail('RESOURCE_NOT_FOUND', 'Room not found in active property.', 404, [], $request);
        }

        $discId = (string) Str::uuid();
        DB::table('housekeeping_discrepancies')->insert([
            'id' => $discId,
            'property_id' => $property->id,
            'room_id' => $room->id,
            'discrepancy_type' => $validated['discrepancy_type'],
            'reported_by' => $request->user()->id,
            'notes' => $validated['notes'] ?? null,
            'status' => 'open',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if (in_array($validated['discrepancy_type'], ['sleeper', 'skipper'], true)) {
            $recipients = DB::table('user_property_roles as upr')
                ->join('roles as r', 'r.id', '=', 'upr.role_id')
                ->where('upr.property_id', $property->id)
                ->whereIn('r.code', ['ROL-03', 'ROL-04'])
                ->pluck('upr.user_id')
                ->unique();

            foreach ($recipients as $uid) {
                DB::table('notifications')->insert([
                    'id' => (string) Str::uuid(),
                    'property_id' => $property->id,
                    'recipient_user_id' => $uid,
                    'event_type' => 'OccupancyDiscrepancyReported',
                    'severity' => 'critical',
                    'title' => strtoupper($validated['discrepancy_type'])." Alert — Room {$room->room_number}",
                    'message' => $validated['notes'] ?: "Housekeeping flagged {$validated['discrepancy_type']} discrepancy on Room {$room->room_number}.",
                    'deep_link_url' => '/front-desk',
                    'created_at' => now(),
                ]);
            }
        }

        $this->audit->record(
            organizationId: $property->organization_id,
            propertyId: $property->id,
            actorUserId: $request->user()->id,
            actorRole: $this->context->roleCode(),
            eventCode: 'housekeeping.discrepancy_reported',
            entityType: 'housekeeping_discrepancies',
            entityId: $discId,
            afterState: ['room_number' => $room->room_number, 'type' => $validated['discrepancy_type']],
        );

        return $this->ok(['id' => $discId, 'discrepancy_type' => $validated['discrepancy_type']], 'Discrepancy reported and Front Desk alerted.', 201, $request);
    }
}
