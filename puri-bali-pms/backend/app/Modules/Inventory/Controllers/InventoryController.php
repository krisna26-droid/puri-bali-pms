<?php

namespace App\Modules\Inventory\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Context\PropertyContext;
use App\Core\Http\Controllers\ApiController;
use App\Modules\Inventory\Services\InventoryLockService;
use App\Modules\Inventory\Services\TaxQuoteService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InventoryController extends ApiController
{
    public function __construct(
        private readonly PropertyContext $context,
        private readonly InventoryLockService $lockService,
        private readonly TaxQuoteService $quoteService,
        private readonly AuditLogger $audit,
    ) {}

    public function roomTypes(Request $request): JsonResponse
    {
        $items = DB::table('room_types')
            ->where('property_id', $this->context->propertyId())
            ->orderBy('code')
            ->get();

        return $this->ok($items, 'Room types retrieved.', 200, $request);
    }

    public function storeRoomType(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:120'],
            'base_occupancy' => ['required', 'integer', 'min:1'],
            'max_adults' => ['required', 'integer', 'min:1'],
            'max_children' => ['required', 'integer', 'min:0'],
            'bed_config' => ['nullable', 'string', 'max:80'],
            'base_rate' => ['required', 'numeric', 'min:0'],
        ]);

        $property = $this->context->property();
        $id = (string) Str::uuid();

        DB::table('room_types')->insert(array_merge($validated, [
            'id' => $id,
            'property_id' => $property->id,
            'code' => strtoupper($validated['code']),
            'currency' => $property->default_currency,
            'amenities' => json_encode([]),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]));

        return $this->ok(DB::table('room_types')->where('id', $id)->first(), 'Room type created.', 201, $request);
    }

    public function rooms(Request $request): JsonResponse
    {
        $role = $this->context->roleCode();
        $isFieldRole = in_array($role, ['ROL-07', 'ROL-08'], true);

        $query = DB::table('rooms as r')
            ->join('room_types as rt', 'rt.id', '=', 'r.room_type_id')
            ->where('r.property_id', $this->context->propertyId())
            ->orderBy('r.room_number');

        // Strict Data Minimization (BR-024): strip rate fields for HK & Maintenance
        if ($isFieldRole) {
            $rooms = $query->select('r.id', 'r.room_number', 'r.floor', 'r.wing', 'r.occupancy_status', 'r.hk_status', 'r.restriction_status', 'r.is_rush', 'rt.name as room_type_name')->get();
        } else {
            $rooms = $query->select('r.*', 'rt.code as room_type_code', 'rt.name as room_type_name', 'rt.base_rate')->get();
        }

        return $this->ok($rooms, 'Physical rooms retrieved.', 200, $request);
    }

    public function availability(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
        ]);

        $propertyId = $this->context->propertyId();
        $buckets = DB::table('inventory_date_buckets as b')
            ->join('room_types as rt', 'rt.id', '=', 'b.room_type_id')
            ->where('b.property_id', $propertyId)
            ->where('b.stay_date', '>=', $validated['start_date'])
            ->where('b.stay_date', '<', $validated['end_date'])
            ->orderBy('rt.code')
            ->orderBy('b.stay_date')
            ->select('b.*', 'rt.code as room_type_code', 'rt.name as room_type_name')
            ->get()
            ->map(function ($b) {
                $sellable = max(0, (int) $b->physical_count - (int) $b->ooo_count - (int) $b->reserved_count - (int) $b->blocked_unpicked_count - (int) $b->hold_count);
                return [
                    'room_type_id' => $b->room_type_id,
                    'room_type_code' => $b->room_type_code,
                    'room_type_name' => $b->room_type_name,
                    'stay_date' => $b->stay_date,
                    'physical_count' => (int) $b->physical_count,
                    'ooo_count' => (int) $b->ooo_count,
                    'reserved_count' => (int) $b->reserved_count,
                    'blocked_unpicked_count' => (int) $b->blocked_unpicked_count,
                    'hold_count' => (int) $b->hold_count,
                    'sellable_count' => $sellable,
                ];
            });

        $assignableReady = DB::table('rooms')
            ->where('property_id', $propertyId)
            ->where('is_active', true)
            ->where('occupancy_status', 'vacant')
            ->where('restriction_status', 'none')
            ->whereIn('hk_status', ['clean', 'inspected'])
            ->groupBy('room_type_id')
            ->selectRaw('room_type_id, COUNT(*) as ready_count')
            ->pluck('ready_count', 'room_type_id');

        return $this->ok([
            'buckets' => $buckets,
            'assignable_ready_now' => $assignableReady,
        ], 'Availability matrix computed.', 200, $request);
    }

    public function ratePlans(Request $request): JsonResponse
    {
        $plans = DB::table('rate_plans as rp')
            ->join('cancellation_policies as cp', 'cp.id', '=', 'rp.cancellation_policy_id')
            ->join('deposit_policies as dp', 'dp.id', '=', 'rp.deposit_policy_id')
            ->where('rp.property_id', $this->context->propertyId())
            ->select('rp.*', 'cp.name as cancellation_policy_name', 'dp.name as deposit_policy_name')
            ->orderBy('rp.code')
            ->get();

        return $this->ok($plans, 'Rate plans retrieved.', 200, $request);
    }

    public function quote(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'room_type_id' => ['required', 'string'],
            'rate_plan_id' => ['required', 'string'],
            'check_in_date' => ['required', 'date'],
            'check_out_date' => ['required', 'date', 'after:check_in_date'],
        ]);

        $quote = $this->quoteService->quoteStay(
            $this->context->propertyId(),
            $validated['room_type_id'],
            $validated['rate_plan_id'],
            $validated['check_in_date'],
            $validated['check_out_date'],
        );

        return $this->ok($quote, $quote['valid'] ? 'Quote calculated.' : 'Quote has restriction violations.', 200, $request);
    }

    public function createRoomBlock(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'group_name' => ['required', 'string', 'max:150'],
            'room_type_id' => ['required', 'string'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
            'cutoff_date' => ['required', 'date'],
            'rooms_count' => ['required', 'integer', 'min:1'],
            'negotiated_rate' => ['required', 'numeric', 'min:0'],
        ]);

        $property = $this->context->property();
        $rtExists = DB::table('room_types')
            ->where('property_id', $property->id)
            ->where('id', $validated['room_type_id'])
            ->exists();

        if (! $rtExists) {
            return $this->fail('RESOURCE_NOT_FOUND', 'Room type not found in active property.', 404, [], $request);
        }

        $blockId = (string) Str::uuid();
        $blockCode = 'BLK-'.strtoupper(Str::random(6));

        $result = $this->lockService->withSortedBucketLock(
            $property->id,
            [$validated['room_type_id']],
            $validated['start_date'],
            $validated['end_date'],
            function ($buckets) use ($validated, $property, $blockId, $blockCode, $request) {
                $nights = (int) Carbon::parse($validated['start_date'])->diffInDays(Carbon::parse($validated['end_date']));
                if ($buckets->count() < $nights) {
                    return ['error' => 'Inventory date buckets are not initialized for the full date range.'];
                }

                foreach ($buckets as $b) {
                    $sellable = (int) $b->physical_count - (int) $b->ooo_count - (int) $b->reserved_count - (int) $b->blocked_unpicked_count - (int) $b->hold_count;
                    if ($sellable < $validated['rooms_count']) {
                        return ['error' => "Insufficient sellable inventory on {$b->stay_date} (available: {$sellable})."];
                    }
                }

                DB::table('room_blocks')->insert([
                    'id' => $blockId,
                    'property_id' => $property->id,
                    'block_code' => $blockCode,
                    'group_name' => $validated['group_name'],
                    'start_date' => $validated['start_date'],
                    'end_date' => $validated['end_date'],
                    'cutoff_date' => $validated['cutoff_date'],
                    'status' => 'active',
                    'created_by' => $request->user()->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                foreach ($buckets as $b) {
                    DB::table('room_block_allocations')->insert([
                        'id' => (string) Str::uuid(),
                        'room_block_id' => $blockId,
                        'room_type_id' => $validated['room_type_id'],
                        'stay_date' => $b->stay_date,
                        'allocated_count' => $validated['rooms_count'],
                        'picked_up_count' => 0,
                        'negotiated_rate' => $validated['negotiated_rate'],
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    DB::table('inventory_date_buckets')
                        ->where('id', $b->id)
                        ->increment('blocked_unpicked_count', $validated['rooms_count']);
                }

                return ['block_id' => $blockId, 'block_code' => $blockCode];
            }
        );

        if (isset($result['error'])) {
            return $this->fail('INVENTORY_UNAVAILABLE', $result['error'], 409, [], $request);
        }

        $this->audit->record(
            organizationId: $property->organization_id,
            propertyId: $property->id,
            actorUserId: $request->user()->id,
            actorRole: $this->context->roleCode(),
            eventCode: 'inventory.block_created',
            entityType: 'room_blocks',
            entityId: $blockId,
            afterState: $result,
        );

        return $this->ok($result, 'Room block created with atomic bucket lock.', 201, $request);
    }

    public function auditDrift(Request $request): JsonResponse
    {
        $report = $this->lockService->auditDrift($this->context->propertyId());
        return $this->ok($report, 'Inventory drift audit completed.', 200, $request);
    }
}
