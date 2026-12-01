<?php

namespace App\Modules\Reservation\Controllers;

use App\Core\Context\PropertyContext;
use App\Core\Http\Controllers\ApiController;
use App\Modules\Reservation\Services\ReservationService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ReservationController extends ApiController
{
    public function __construct(
        private readonly PropertyContext $context,
        private readonly ReservationService $service,
    ) {}

    public function tapeChart(Request $request): JsonResponse
    {
        $property = $this->context->property();
        $start = Carbon::parse($request->query('start_date', $property->current_business_date));
        $days = min(30, max(7, (int) $request->query('days', 14)));
        $end = $start->copy()->addDays($days);

        $dates = [];
        for ($i = 0; $i < $days; $i++) {
            $dates[] = $start->copy()->addDays($i)->toDateString();
        }

        $rooms = DB::table('rooms as r')
            ->join('room_types as rt', 'rt.id', '=', 'r.room_type_id')
            ->where('r.property_id', $property->id)
            ->where('r.is_active', true)
            ->orderBy('rt.code')
            ->orderBy('r.room_number')
            ->select('r.id', 'r.room_number', 'r.floor', 'r.occupancy_status', 'r.hk_status', 'r.restriction_status', 'r.is_rush', 'rt.id as room_type_id', 'rt.code as room_type_code', 'rt.name as room_type_name')
            ->get();

        $stays = DB::table('room_assignments as ra')
            ->join('reservations as res', 'res.id', '=', 'ra.reservation_id')
            ->join('guests as g', 'g.id', '=', 'res.primary_guest_id')
            ->where('ra.property_id', $property->id)
            ->whereIn('ra.status', ['assigned', 'active'])
            ->where('ra.start_date', '<', $end->toDateString())
            ->where('ra.end_date', '>', $start->toDateString())
            ->select('ra.id as assignment_id', 'ra.room_id', 'ra.start_date', 'ra.end_date', 'res.id as reservation_id', 'res.confirmation_code', 'res.operational_status', 'res.financial_status', 'g.first_name', 'g.last_name')
            ->get();

        return $this->ok([
            'business_date' => $property->current_business_date,
            'dates' => $dates,
            'rooms' => $rooms,
            'stays' => $stays,
        ], 'Tape chart data retrieved.', 200, $request);
    }

    public function index(Request $request): JsonResponse
    {
        $status = $request->query('status');
        $items = DB::table('reservations as r')
            ->join('guests as g', 'g.id', '=', 'r.primary_guest_id')
            ->leftJoin('room_assignments as ra', function ($join): void {
                $join->on('ra.reservation_id', '=', 'r.id')->whereIn('ra.status', ['assigned', 'active']);
            })
            ->leftJoin('rooms as rm', 'rm.id', '=', 'ra.room_id')
            ->where('r.property_id', $this->context->propertyId())
            ->when($status, fn ($q) => $q->where('r.operational_status', $status))
            ->orderByDesc('r.created_at')
            ->limit(100)
            ->select('r.*', 'g.first_name', 'g.last_name', 'rm.room_number')
            ->get();

        return $this->ok($items, 'Reservations retrieved.', 200, $request);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'primary_guest_id' => ['required', 'string'],
            'room_type_id' => ['required', 'string'],
            'rate_plan_id' => ['required', 'string'],
            'room_id' => ['nullable', 'string'],
            'check_in_date' => ['required', 'date'],
            'check_out_date' => ['required', 'date', 'after:check_in_date'],
            'adults' => ['nullable', 'integer', 'min:1'],
            'children' => ['nullable', 'integer', 'min:0'],
            'source' => ['nullable', 'in:direct,walk_in,phone,booking_engine,ota'],
            'guarantee_verified' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $res = $this->service->createReservation(
            $this->context->property(),
            $request->user()->id,
            $this->context->roleCode(),
            $validated,
        );

        if (isset($res['error_code'])) {
            return $this->fail($res['error_code'], $res['message'], $res['status'], [], $request);
        }

        return $this->ok($res, 'Reservation confirmed with atomic inventory lock.', 201, $request);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $propertyId = $this->context->propertyId();
        $res = DB::table('reservations as r')
            ->join('guests as g', 'g.id', '=', 'r.primary_guest_id')
            ->where('r.property_id', $propertyId)
            ->where('r.id', $id)
            ->select('r.*', 'g.first_name', 'g.last_name', 'g.email as guest_email', 'g.id_number_last4')
            ->first();

        if (! $res) {
            return $this->fail('RESOURCE_NOT_FOUND', 'Reservation not found in active property.', 404, [], $request);
        }

        $rooms = DB::table('reservation_rooms')->where('reservation_id', $id)->get();
        $assignments = DB::table('room_assignments as ra')
            ->join('rooms as rm', 'rm.id', '=', 'ra.room_id')
            ->where('ra.reservation_id', $id)
            ->select('ra.*', 'rm.room_number', 'rm.hk_status', 'rm.occupancy_status')
            ->get();
        $notes = DB::table('reservation_notes')->where('reservation_id', $id)->orderByDesc('created_at')->get();

        return $this->ok([
            'reservation' => $res,
            'reservation_rooms' => $rooms,
            'room_assignments' => $assignments,
            'notes' => $notes,
        ], 'Reservation details retrieved.', 200, $request);
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        $property = $this->context->property();
        $res = DB::table('reservations')->where('property_id', $property->id)->where('id', $id)->first();
        if (! $res) {
            return $this->fail('RESOURCE_NOT_FOUND', 'Reservation not found.', 404, [], $request);
        }
        if (! in_array($res->operational_status, ['confirmed', 'pending_payment'], true)) {
            return $this->fail('INVALID_STATE', 'Only confirmed or pending reservations can be cancelled.', 422, [], $request);
        }

        $out = $this->service->releaseReservationInventory($property, $res, 'cancelled', $request->user()->id, $this->context->roleCode(), (string) $request->input('reason', 'Guest cancellation'));
        return $this->ok($out, 'Reservation cancelled and inventory released.', 200, $request);
    }

    public function noShow(Request $request, string $id): JsonResponse
    {
        $property = $this->context->property();
        $res = DB::table('reservations')->where('property_id', $property->id)->where('id', $id)->first();
        if (! $res) {
            return $this->fail('RESOURCE_NOT_FOUND', 'Reservation not found.', 404, [], $request);
        }
        if ($res->operational_status !== 'confirmed') {
            return $this->fail('INVALID_STATE', 'Only confirmed reservations can be marked No-Show.', 422, [], $request);
        }

        $out = $this->service->releaseReservationInventory($property, $res, 'no_show', $request->user()->id, $this->context->roleCode(), (string) $request->input('reason', 'Overdue arrival marked no-show'));
        return $this->ok($out, 'Reservation marked No-Show and remaining nights released.', 200, $request);
    }

    public function addNote(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'note_type' => ['nullable', 'in:internal,guest_request,housekeeping'],
            'content' => ['required', 'string', 'max:500'],
        ]);

        $propertyId = $this->context->propertyId();
        $exists = DB::table('reservations')->where('property_id', $propertyId)->where('id', $id)->exists();
        if (! $exists) {
            return $this->fail('RESOURCE_NOT_FOUND', 'Reservation not found.', 404, [], $request);
        }

        $noteId = (string) Str::uuid();
        DB::table('reservation_notes')->insert([
            'id' => $noteId,
            'property_id' => $propertyId,
            'reservation_id' => $id,
            'note_type' => $validated['note_type'] ?? 'internal',
            'content' => $validated['content'],
            'created_by' => $request->user()->id,
            'created_at' => now(),
        ]);

        return $this->ok(['id' => $noteId], 'Reservation note added.', 201, $request);
    }
}
