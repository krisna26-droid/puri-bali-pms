<?php

namespace App\Modules\Property\Controllers;

use App\Core\Context\PropertyContext;
use App\Core\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends ApiController
{
    public function __construct(private readonly PropertyContext $context) {}

    public function summary(Request $request): JsonResponse
    {
        $property = $this->context->property();
        $bdate = $property->current_business_date;

        $arrivalsCount = DB::table('reservations')
            ->where('property_id', $property->id)
            ->where('operational_status', 'confirmed')
            ->where('check_in_date', '<=', $bdate)
            ->count();

        $inHouseCount = DB::table('reservations')
            ->where('property_id', $property->id)
            ->where('operational_status', 'checked_in')
            ->count();

        $departuresCount = DB::table('reservations')
            ->where('property_id', $property->id)
            ->where('operational_status', 'checked_in')
            ->where('check_out_date', '<=', $bdate)
            ->count();

        $totalRooms = DB::table('rooms')->where('property_id', $property->id)->where('is_active', true)->count();
        $readyRooms = DB::table('rooms')->where('property_id', $property->id)->where('is_active', true)->where('occupancy_status', 'vacant')->whereIn('hk_status', ['clean', 'inspected'])->count();
        $dirtyRooms = DB::table('rooms')->where('property_id', $property->id)->where('is_active', true)->where('hk_status', 'dirty')->count();

        $unreadAlerts = DB::table('notifications')
            ->where('property_id', $property->id)
            ->where('recipient_user_id', $request->user()->id)
            ->whereNull('read_at')
            ->count();

        return $this->ok([
            'property_name' => $property->name,
            'business_date' => $bdate,
            'kpis' => [
                'arrivals_today' => $arrivalsCount,
                'in_house' => $inHouseCount,
                'departures_today' => $departuresCount,
                'total_rooms' => $totalRooms,
                'ready_vacant_rooms' => $readyRooms,
                'dirty_rooms' => $dirtyRooms,
                'occupancy_pct' => $totalRooms > 0 ? round(($inHouseCount / $totalRooms) * 100, 1) : 0,
                'unread_alerts' => $unreadAlerts,
            ],
        ], 'Operational dashboard summary loaded.', 200, $request);
    }

    public function notifications(Request $request): JsonResponse
    {
        $items = DB::table('notifications')
            ->where('property_id', $this->context->propertyId())
            ->where('recipient_user_id', $request->user()->id)
            ->orderByDesc('created_at')
            ->limit(30)
            ->get();

        return $this->ok($items, 'Notifications loaded.', 200, $request);
    }
}
