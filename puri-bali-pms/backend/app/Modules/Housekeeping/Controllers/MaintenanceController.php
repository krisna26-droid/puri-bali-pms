<?php

namespace App\Modules\Housekeeping\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Context\PropertyContext;
use App\Core\Http\Controllers\ApiController;
use App\Modules\Inventory\Services\InventoryLockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MaintenanceController extends ApiController
{
    public function __construct(
        private readonly PropertyContext $context,
        private readonly InventoryLockService $lockService,
        private readonly AuditLogger $audit,
    ) {}

    public function tickets(Request $request): JsonResponse
    {
        $propertyId = $this->context->propertyId();
        $isTechnician = $this->context->roleCode() === 'ROL-08';

        $rows = DB::table('maintenance_tickets as t')
            ->leftJoin('rooms as r', 'r.id', '=', 't.room_id')
            ->where('t.property_id', $propertyId)
            ->orderByDesc('t.created_at')
            ->select('t.*', 'r.room_number')
            ->get()
            ->map(function ($t) use ($isTechnician) {
                $arr = (array) $t;
                // Strict Data Minimization (BR-024 / INV-19): strip estimated_cost for Maintenance Technician
                if ($isTechnician) {
                    unset($arr['estimated_cost']);
                }
                return $arr;
            });

        return $this->ok($rows, 'Maintenance tickets retrieved.', 200, $request);
    }

    public function storeTicket(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'room_id' => ['nullable', 'string'],
            'title' => ['required', 'string', 'max:160'],
            'description' => ['required', 'string', 'max:1000'],
            'severity' => ['required', 'in:low,medium,high,critical'],
            'estimated_cost' => ['nullable', 'numeric', 'min:0'],
        ]);

        $property = $this->context->property();
        if (! empty($validated['room_id'])) {
            $exists = DB::table('rooms')->where('property_id', $property->id)->where('id', $validated['room_id'])->exists();
            if (! $exists) {
                return $this->fail('RESOURCE_NOT_FOUND', 'Room not found in active property.', 404, [], $request);
            }
        }

        $id = (string) Str::uuid();
        $ticketNum = 'MT-'.strtoupper(Str::random(6));
        $isTechnician = $this->context->roleCode() === 'ROL-08';

        DB::table('maintenance_tickets')->insert([
            'id' => $id,
            'property_id' => $property->id,
            'room_id' => $validated['room_id'] ?? null,
            'ticket_number' => $ticketNum,
            'title' => $validated['title'],
            'description' => $validated['description'],
            'severity' => $validated['severity'],
            'status' => 'open',
            'reported_by' => $request->user()->id,
            'estimated_cost' => $isTechnician ? null : ($validated['estimated_cost'] ?? null),
            'version' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $created = (array) DB::table('maintenance_tickets')->where('id', $id)->first();
        if ($isTechnician) {
            unset($created['estimated_cost']);
        }

        return $this->ok($created, 'Maintenance ticket created.', 201, $request);
    }

    public function restrictions(Request $request): JsonResponse
    {
        $rows = DB::table('room_restrictions as rr')
            ->join('rooms as r', 'r.id', '=', 'rr.room_id')
            ->where('rr.property_id', $this->context->propertyId())
            ->orderByDesc('rr.created_at')
            ->select('rr.*', 'r.room_number', 'r.occupancy_status', 'r.hk_status')
            ->get();

        return $this->ok($rows, 'Room restrictions retrieved.', 200, $request);
    }

    /**
     * Activate OOS or OOO restriction:
     * - OOO on Occupied room is HARD-BLOCKED (BR-027 / INV-05 / TC-024)
     * - OOO requires Manager/Owner authority (BR-029)
     * - OOO deducts Sellable Inventory atomically (BR-001 / BR-004)
     */
    public function storeRestriction(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'room_id' => ['required', 'string'],
            'restriction_type' => ['required', 'in:oos,ooo'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
            'reason' => ['required', 'string', 'max:500'],
            'maintenance_ticket_id' => ['nullable', 'string'],
        ]);

        if ($validated['restriction_type'] === 'ooo' && ! $this->context->hasPermission('restrictions.ooo')) {
            return $this->fail('FORBIDDEN', 'Activating Out-of-Order (OOO) requires Property Manager or Owner authority (BR-029).', 403, [], $request);
        }

        $property = $this->context->property();
        $room = DB::table('rooms')->where('property_id', $property->id)->where('id', $validated['room_id'])->first();
        if (! $room) {
            return $this->fail('RESOURCE_NOT_FOUND', 'Room not found in active property.', 404, [], $request);
        }

        // BR-027 / INV-05: Hard-block OOO on Occupied room
        if ($validated['restriction_type'] === 'ooo' && $room->occupancy_status === 'occupied') {
            return $this->fail(
                'OOO_OCCUPIED_HARD_BLOCK',
                "Cannot place occupied Room {$room->room_number} Out of Order (OOO). Execute Room Move first (BR-027).",
                409,
                ['room_id' => $room->id, 'deep_link' => '/front-desk'],
                $request
            );
        }

        // BR-028: Check overlapping assigned reservations
        if ($validated['restriction_type'] === 'ooo') {
            $conflictCount = DB::table('room_assignment_nights')
                ->where('property_id', $property->id)
                ->where('room_id', $room->id)
                ->where('stay_date', '>=', $validated['start_date'])
                ->where('stay_date', '<', $validated['end_date'])
                ->count();

            if ($conflictCount > 0) {
                return $this->fail(
                    'OOO_RESERVATION_CONFLICT',
                    "Room {$room->room_number} has {$conflictCount} conflicting assigned night(s) in this range. Reassign booking(s) first (BR-028).",
                    409,
                    ['conflicting_nights' => $conflictCount],
                    $request
                );
            }
        }

        $restrId = (string) Str::uuid();

        $this->lockService->withSortedBucketLock(
            $property->id,
            [$room->room_type_id],
            $validated['start_date'],
            $validated['end_date'],
            function ($buckets) use ($property, $room, $validated, $restrId, $request): void {
                DB::table('room_restrictions')->insert([
                    'id' => $restrId,
                    'property_id' => $property->id,
                    'room_id' => $room->id,
                    'restriction_type' => $validated['restriction_type'],
                    'start_date' => $validated['start_date'],
                    'end_date' => $validated['end_date'],
                    'reason' => $validated['reason'],
                    'maintenance_ticket_id' => $validated['maintenance_ticket_id'] ?? null,
                    'status' => 'active',
                    'created_by' => $request->user()->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('rooms')->where('id', $room->id)->update([
                    'restriction_status' => $validated['restriction_type'],
                    'version' => DB::raw('version + 1'),
                    'updated_at' => now(),
                ]);

                // OOO deducts Sellable Inventory; OOS does not (BR-004)
                if ($validated['restriction_type'] === 'ooo') {
                    foreach ($buckets as $b) {
                        DB::table('inventory_date_buckets')->where('id', $b->id)->increment('ooo_count', 1);
                    }
                }
            }
        );

        $this->audit->record(
            organizationId: $property->organization_id,
            propertyId: $property->id,
            actorUserId: $request->user()->id,
            actorRole: $this->context->roleCode(),
            eventCode: 'maintenance.restriction_activated',
            entityType: 'room_restrictions',
            entityId: $restrId,
            afterState: ['room_number' => $room->room_number, 'type' => $validated['restriction_type']],
            reason: $validated['reason'],
        );

        return $this->ok(['id' => $restrId, 'restriction_type' => $validated['restriction_type']], 'Room restriction activated.', 201, $request);
    }

    /**
     * Release OOO/OOS restriction: atomically restores sellable inventory,
     * forces rooms.hk_status = 'dirty', and spawns post_maintenance HK task (BR-030 / INV-06 / TC-025).
     */
    public function releaseRestriction(Request $request, string $id): JsonResponse
    {
        $property = $this->context->property();
        $restr = DB::table('room_restrictions')->where('property_id', $property->id)->where('id', $id)->first();
        if (! $restr || $restr->status !== 'active') {
            return $this->fail('RESOURCE_NOT_FOUND', 'Active room restriction not found.', 404, [], $request);
        }

        $room = DB::table('rooms')->where('id', $restr->room_id)->first();
        $hkTaskId = (string) Str::uuid();

        $this->lockService->withSortedBucketLock(
            $property->id,
            [$room->room_type_id],
            $restr->start_date,
            $restr->end_date,
            function ($buckets) use ($property, $restr, $room, $hkTaskId): void {
                DB::table('room_restrictions')->where('id', $restr->id)->update([
                    'status' => 'released',
                    'released_at' => now(),
                    'updated_at' => now(),
                ]);

                if ($restr->restriction_type === 'ooo') {
                    foreach ($buckets as $b) {
                        if ((int) $b->ooo_count > 0) {
                            DB::table('inventory_date_buckets')->where('id', $b->id)->decrement('ooo_count', 1);
                        }
                    }
                }

                // BR-030 / INV-06: Atomic force Dirty + post_maintenance HK task
                DB::table('rooms')->where('id', $room->id)->update([
                    'restriction_status' => 'none',
                    'hk_status' => 'dirty',
                    'version' => DB::raw('version + 1'),
                    'updated_at' => now(),
                ]);

                DB::table('housekeeping_tasks')->insert([
                    'id' => $hkTaskId,
                    'property_id' => $property->id,
                    'room_id' => $room->id,
                    'task_type' => 'post_maintenance',
                    'priority' => 2,
                    'status' => 'pending',
                    'business_date' => $property->current_business_date,
                    'version' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        );

        $this->audit->record(
            organizationId: $property->organization_id,
            propertyId: $property->id,
            actorUserId: $request->user()->id,
            actorRole: $this->context->roleCode(),
            eventCode: 'maintenance.ooo_released',
            entityType: 'room_restrictions',
            entityId: $restr->id,
            afterState: ['room_number' => $room->room_number, 'hk_status' => 'dirty', 'hk_task_id' => $hkTaskId],
        );

        return $this->ok([
            'restriction_id' => $restr->id,
            'room_hk_status' => 'dirty',
            'post_maintenance_task_id' => $hkTaskId,
        ], 'Restriction released; room atomically marked Dirty with post-maintenance HK task.', 200, $request);
    }
}
