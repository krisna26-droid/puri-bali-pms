<?php

namespace App\Modules\Integrations\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Context\PropertyContext;
use App\Core\Http\Controllers\ApiController;
use App\Modules\Finance\Services\FolioService;
use App\Modules\Inventory\Services\InventoryLockService;
use App\Modules\Inventory\Services\TaxQuoteService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ChannelManagerController extends ApiController
{
    public function __construct(
        private readonly PropertyContext $context,
        private readonly InventoryLockService $inventoryLock,
        private readonly TaxQuoteService $taxQuote,
        private readonly FolioService $folioService,
        private readonly AuditLogger $audit
    ) {
    }

    public function index(): JsonResponse
    {
        $propertyId = $this->context->propertyId();
        $channels = DB::table('ota_channels')->where('property_id', $propertyId)->orderBy('channel_name')->get();
        $mappings = DB::table('ota_room_mappings as m')
            ->join('ota_channels as c', 'c.id', '=', 'm.ota_channel_id')
            ->join('room_types as rt', 'rt.id', '=', 'm.room_type_id')
            ->where('m.property_id', $propertyId)
            ->select('m.*', 'c.channel_code', 'c.channel_name', 'rt.code as room_type_code', 'rt.name as room_type_name')
            ->get();
        $logs = DB::table('ota_sync_logs as l')
            ->join('ota_channels as c', 'c.id', '=', 'l.ota_channel_id')
            ->where('l.property_id', $propertyId)
            ->orderByDesc('l.synced_at')
            ->select('l.*', 'c.channel_code', 'c.channel_name')
            ->limit(25)
            ->get();

        return $this->ok(['channels' => $channels, 'mappings' => $mappings, 'logs' => $logs]);
    }

    public function pushAri(Request $request, string $channelId): JsonResponse
    {
        $propertyId = $this->context->propertyId();
        $channel = DB::table('ota_channels')
            ->where('property_id', $propertyId)
            ->where('id', $channelId)
            ->first();

        if (! $channel) {
            return $this->fail('CHANNEL_NOT_FOUND', 'OTA channel not found in active property', 404);
        }

        $prop = DB::table('properties')->where('id', $propertyId)->first();
        $start = $prop->current_business_date;
        $end = Carbon::parse($start)->addDays(14)->toDateString();

        $mappings = DB::table('ota_room_mappings')
            ->where('property_id', $propertyId)
            ->where('ota_channel_id', $channel->id)
            ->where('is_active', true)
            ->get();

        $ariPayload = [];
        foreach ($mappings as $m) {
            $days = DB::table('inventory_date_buckets')
                ->where('property_id', $propertyId)
                ->where('room_type_id', $m->room_type_id)
                ->whereBetween('stay_date', [$start, $end])
                ->orderBy('stay_date')
                ->select('stay_date', 'physical_count', 'ooo_count', 'reserved_count', 'blocked_unpicked_count')
                ->get();
            $ariPayload[] = [
                'external_room_id' => $m->external_room_id,
                'external_rate_id' => $m->external_rate_id,
                'days_synced' => $days->count(),
            ];
        }

        $logId = (string) Str::uuid();
        DB::table('ota_sync_logs')->insert([
            'id' => $logId,
            'property_id' => $propertyId,
            'ota_channel_id' => $channel->id,
            'direction' => 'outbound_ari',
            'external_booking_id' => null,
            'status' => 'success',
            'payload' => json_encode(['window' => [$start, $end], 'mappings' => $ariPayload]),
            'response_summary' => 'Pushed 14-day ARI for ' . count($ariPayload) . ' mapped room types',
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('ota_channels')->where('id', $channel->id)->update([
            'last_synced_at' => now(),
            'updated_at' => now(),
        ]);

        $this->audit->record(
            $prop->organization_id,
            $propertyId,
            $request->user()->id,
            $this->context->roleCode(),
            'OTA_ARI_PUSHED',
            'ota_channel',
            $channel->id,
            null,
            ['channel_code' => $channel->channel_code, 'mapped_rooms' => count($ariPayload)]
        );

        return $this->ok([
            'channel_code' => $channel->channel_code,
            'mapped_room_types' => count($ariPayload),
            'sync_log_id' => $logId,
        ]);
    }

    /**
     * Public signed OTA inbound booking webhook (M18 Channel Manager Lite).
     * Verifies X-OTA-Secret and enforces strict idempotency on (ota_channel_id, external_booking_id).
     */
    public function inboundOtaBooking(Request $request, string $channelCode): JsonResponse
    {
        $data = $request->validate([
            'property_code' => ['required', 'string'],
            'external_booking_id' => ['required', 'string', 'max:100'],
            'external_room_id' => ['required', 'string', 'max:64'],
            'check_in_date' => ['required', 'date'],
            'check_out_date' => ['required', 'date', 'after:check_in_date'],
            'guest_full_name' => ['required', 'string', 'max:150'],
            'guest_email' => ['required', 'email'],
            'adults' => ['sometimes', 'integer', 'min:1'],
        ]);

        $property = DB::table('properties')->where('code', strtoupper($data['property_code']))->first();
        if (! $property) {
            return $this->fail('PROPERTY_NOT_FOUND', 'Unknown property_code', 404);
        }

        $channel = DB::table('ota_channels')
            ->where('property_id', $property->id)
            ->where('channel_code', strtoupper($channelCode))
            ->first();

        if (! $channel) {
            return $this->fail('CHANNEL_NOT_FOUND', 'OTA channel not configured for property', 404);
        }

        $providedSecret = (string) $request->header('X-OTA-Secret', '');
        if (! hash_equals($channel->api_webhook_secret, $providedSecret)) {
            return $this->fail('INVALID_OTA_SECRET', 'Invalid X-OTA-Secret header', 401);
        }

        // Strict Idempotency Check
        $existingLog = DB::table('ota_sync_logs')
            ->where('ota_channel_id', $channel->id)
            ->where('external_booking_id', $data['external_booking_id'])
            ->first();

        if ($existingLog) {
            return $this->ok([
                'duplicate_ignored' => true,
                'external_booking_id' => $data['external_booking_id'],
            ]);
        }

        $mapping = DB::table('ota_room_mappings')
            ->where('ota_channel_id', $channel->id)
            ->where('external_room_id', $data['external_room_id'])
            ->where('is_active', true)
            ->first();

        if (! $mapping) {
            return $this->fail('ROOM_MAPPING_NOT_FOUND', 'External OTA room ID is not mapped', 422);
        }

        $quote = $this->taxQuote->quoteStay(
            $property->id,
            $mapping->room_type_id,
            $mapping->rate_plan_id,
            $data['check_in_date'],
            $data['check_out_date']
        );

        $res = $this->inventoryLock->withSortedBucketLock(
            $property->id,
            [$mapping->room_type_id],
            $data['check_in_date'],
            $data['check_out_date'],
            function ($buckets) use ($property, $channel, $mapping, $data, $quote): array {
                foreach ($buckets as $b) {
                    $avail = (int) $b->physical_count - (int) $b->ooo_count - (int) $b->reserved_count - (int) $b->blocked_unpicked_count;
                    if ($avail < 1) {
                        return ['error' => 'OTA_OVERBOOKING_BLOCKED'];
                    }
                }
                foreach ($buckets as $b) {
                    DB::table('inventory_date_buckets')->where('id', $b->id)->increment('reserved_count');
                }

            $guest = DB::table('guests')
                ->where('property_id', $property->id)
                ->where('email', strtolower($data['guest_email']))
                ->first();

            $guestId = $guest ? $guest->id : (string) Str::uuid();
            if (! $guest) {
                $parts = preg_split('/\s+/', trim($data['guest_full_name']), 2);
                DB::table('guests')->insert([
                    'id' => $guestId,
                    'property_id' => $property->id,
                    'first_name' => $parts[0] ?: 'OTA',
                    'last_name' => $parts[1] ?? 'Guest',
                    'email' => strtolower($data['guest_email']),
                    'phone' => '+62000000000',
                    'nationality' => 'AU',
                    'status' => 'active',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $resId = (string) Str::uuid();
            $confCode = 'OTA-' . substr($channel->channel_code, 0, 3) . '-' . strtoupper(Str::random(5));
            $grand = (float) ($quote['grand_total'] ?? 0);

            DB::table('reservations')->insert([
                'id' => $resId,
                'property_id' => $property->id,
                'confirmation_code' => $confCode,
                'primary_guest_id' => $guestId,
                'check_in_date' => $data['check_in_date'],
                'check_out_date' => $data['check_out_date'],
                'adults' => $data['adults'] ?? 2,
                'children' => 0,
                'operational_status' => 'confirmed',
                'financial_status' => 'unpaid',
                'source' => 'ota',
                'guarantee_verified' => true,
                'total_estimated' => $grand,
                'currency' => $property->default_currency ?? 'IDR',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('reservation_rooms')->insert([
                'id' => (string) Str::uuid(),
                'property_id' => $property->id,
                'reservation_id' => $resId,
                'room_type_id' => $mapping->room_type_id,
                'rate_plan_id' => $mapping->rate_plan_id,
                'adults' => $data['adults'] ?? 2,
                'children' => 0,
                'subtotal_amount' => $quote['subtotal'] ?? $grand,
                'service_charge_amount' => $quote['service_charge_total'] ?? 0,
                'tax_amount' => $quote['tax_total'] ?? 0,
                'total_amount' => $grand,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $folio = $this->folioService->ensurePrimaryFolio($property->id, $resId, $guestId);
            $this->folioService->postCharge(
                $property->id,
                $folio->id,
                'room_charge',
                "OTA Booking ({$channel->channel_name} #{$data['external_booking_id']})",
                1,
                $grand,
                false,
                $property->current_business_date,
                null,
                'OTA_CHANNEL_SYNC',
                "ota_booking:{$channel->id}:{$data['external_booking_id']}"
            );

            DB::table('ota_sync_logs')->insert([
                'id' => (string) Str::uuid(),
                'property_id' => $property->id,
                'ota_channel_id' => $channel->id,
                'direction' => 'inbound_booking',
                'external_booking_id' => $data['external_booking_id'],
                'status' => 'success',
                'payload' => json_encode($data),
                'response_summary' => "Ingested as {$confCode}",
                'synced_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit->record(
                $property->organization_id,
                $property->id,
                null,
                'OTA_CHANNEL_SYNC',
                'OTA_BOOKING_INGESTED',
                'reservation',
                $resId,
                null,
                ['channel' => $channel->channel_code, 'external_booking_id' => $data['external_booking_id'], 'confirmation_code' => $confCode]
            );

            return [
                'duplicate_ignored' => false,
                'confirmation_code' => $confCode,
                'reservation_id' => $resId,
                'external_booking_id' => $data['external_booking_id'],
            ];
            }
        );

        if (isset($res['error'])) {
            return $this->fail($res['error'], 'Insufficient inventory for OTA booking', 409);
        }

        return $this->ok($res, 'Created', 201);
    }
}
