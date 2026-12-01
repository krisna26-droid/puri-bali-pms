<?php

namespace App\Modules\Integrations\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Http\Controllers\ApiController;
use App\Modules\Finance\Services\FolioService;
use App\Modules\Finance\Services\PaymentGatewayService;
use App\Modules\Inventory\Services\InventoryLockService;
use App\Modules\Inventory\Services\TaxQuoteService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BookingEngineController extends ApiController
{
    public function __construct(
        private readonly TaxQuoteService $taxQuote,
        private readonly InventoryLockService $inventoryLock,
        private readonly FolioService $folioService,
        private readonly PaymentGatewayService $gatewayService,
        private readonly AuditLogger $audit
    ) {
    }

    private function resolveProperty(string $propertyCode): ?object
    {
        return DB::table('properties')
            ->where('code', strtoupper($propertyCode))
            ->orWhere('id', $propertyCode)
            ->first();
    }

    public function availability(Request $request, string $propertyCode): JsonResponse
    {
        $property = $this->resolveProperty($propertyCode);
        if (! $property) {
            return $this->fail('PROPERTY_NOT_FOUND', 'Property not found for direct booking', 404);
        }

        $checkIn = $request->query('check_in', $property->current_business_date);
        $checkOut = $request->query('check_out', Carbon::parse($checkIn)->addDays(2)->toDateString());
        $promoCode = strtoupper(trim((string) $request->query('promo_code', '')));

        $promo = null;
        if ($promoCode !== '') {
            $promo = DB::table('promo_codes')
                ->where('property_id', $property->id)
                ->where('code', $promoCode)
                ->where('is_active', true)
                ->where('valid_from', '<=', $checkIn)
                ->where('valid_to', '>=', $checkIn)
                ->whereColumn('used_count', '<', 'max_uses')
                ->first();
        }

        $ratePlan = DB::table('rate_plans')
            ->where('property_id', $property->id)
            ->where('is_active', true)
            ->orderBy('created_at')
            ->first();

        $roomTypes = DB::table('room_types')
            ->where('property_id', $property->id)
            ->orderBy('base_rate')
            ->get();

        $offers = [];
        foreach ($roomTypes as $rt) {
            $buckets = DB::table('inventory_date_buckets')
                ->where('property_id', $property->id)
                ->where('room_type_id', $rt->id)
                ->where('stay_date', '>=', $checkIn)
                ->where('stay_date', '<', $checkOut)
                ->get();

            $roomCount = DB::table('rooms')->where('property_id', $property->id)->where('room_type_id', $rt->id)->count();
            $sellable = $buckets->isEmpty()
                ? $roomCount
                : (int) $buckets->map(fn ($b) => max(0, (int) $b->physical_count - (int) $b->ooo_count - (int) $b->reserved_count - (int) $b->blocked_unpicked_count))->min();
            if ($sellable <= 0 || ! $ratePlan) {
                continue;
            }

            $quote = $this->taxQuote->quoteStay($property->id, $rt->id, $ratePlan->id, $checkIn, $checkOut);
            if (! ($quote['valid'] ?? false)) {
                continue;
            }

            $grand = (float) $quote['grand_total'];
            $discount = 0.0;
            if ($promo) {
                $discount = $promo->discount_type === 'percentage'
                    ? round($grand * ((float) $promo->discount_value / 100), 2)
                    : min($grand, (float) $promo->discount_value);
            }

            $offers[] = [
                'room_type_id' => $rt->id,
                'room_type_code' => $rt->code,
                'room_type_name' => $rt->name,
                'rate_plan_id' => $ratePlan->id,
                'rate_plan_name' => $ratePlan->name,
                'sellable_rooms' => $sellable,
                'subtotal' => $quote['subtotal'],
                'service_charge' => $quote['service_charge_total'],
                'tax_amount' => $quote['tax_total'],
                'original_total' => number_format($grand, 2, '.', ''),
                'promo_applied' => $promo ? $promo->code : null,
                'discount_amount' => number_format($discount, 2, '.', ''),
                'final_total' => number_format(max(0, $grand - $discount), 2, '.', ''),
                'currency' => $property->default_currency ?? 'IDR',
            ];
        }

        return $this->ok([
            'property' => [
                'id' => $property->id,
                'code' => $property->code,
                'name' => $property->name,
                'currency' => $property->default_currency ?? 'IDR',
            ],
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'promo_valid' => $promoCode === '' ? null : (bool) $promo,
            'offers' => $offers,
        ]);
    }

    public function reserve(Request $request, string $propertyCode): JsonResponse
    {
        $property = $this->resolveProperty($propertyCode);
        if (! $property) {
            return $this->fail('PROPERTY_NOT_FOUND', 'Property not found', 404);
        }

        $data = $request->validate([
            'room_type_id' => ['required', 'uuid'],
            'rate_plan_id' => ['required', 'uuid'],
            'check_in_date' => ['required', 'date'],
            'check_out_date' => ['required', 'date', 'after:check_in_date'],
            'guest_full_name' => ['required', 'string', 'max:150'],
            'guest_email' => ['required', 'email', 'max:150'],
            'guest_phone' => ['required', 'string', 'max:40'],
            'adults' => ['sometimes', 'integer', 'min:1', 'max:6'],
            'promo_code' => ['nullable', 'string', 'max:32'],
            'payment_provider' => ['sometimes', 'in:none,xendit,flywire'],
            'payer_currency' => ['sometimes', 'string', 'size:3'],
        ]);

        $quote = $this->taxQuote->quoteStay(
            $property->id,
            $data['room_type_id'],
            $data['rate_plan_id'],
            $data['check_in_date'],
            $data['check_out_date']
        );

        if (! ($quote['valid'] ?? false)) {
            return $this->fail('INVALID_STAY_QUOTE', 'Selected dates or rate plan are not valid', 422, $quote);
        }

        $result = $this->inventoryLock->withSortedBucketLock(
            $property->id,
            [$data['room_type_id']],
            $data['check_in_date'],
            $data['check_out_date'],
            function ($buckets) use ($property, $data, $quote): array {
                foreach ($buckets as $b) {
                    $avail = (int) $b->physical_count - (int) $b->ooo_count - (int) $b->reserved_count - (int) $b->blocked_unpicked_count;
                    if ($avail < 1) {
                        return ['error' => 'NO_INVENTORY_AVAILABLE'];
                    }
                }
                foreach ($buckets as $b) {
                    DB::table('inventory_date_buckets')->where('id', $b->id)->increment('reserved_count');
                }

            $promo = null;
            $discount = 0.0;
            $grand = (float) $quote['grand_total'];

            if (! empty($data['promo_code'])) {
                $promo = DB::table('promo_codes')
                    ->where('property_id', $property->id)
                    ->where('code', strtoupper($data['promo_code']))
                    ->where('is_active', true)
                    ->whereColumn('used_count', '<', 'max_uses')
                    ->lockForUpdate()
                    ->first();

                if ($promo) {
                    $discount = $promo->discount_type === 'percentage'
                        ? round($grand * ((float) $promo->discount_value / 100), 2)
                        : min($grand, (float) $promo->discount_value);
                    DB::table('promo_codes')->where('id', $promo->id)->increment('used_count');
                }
            }

            $finalTotal = max(0, $grand - $discount);

            // Match or create guest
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
                    'first_name' => $parts[0] ?: 'Guest',
                    'last_name' => $parts[1] ?? 'Direct',
                    'email' => strtolower($data['guest_email']),
                    'phone' => $data['guest_phone'],
                    'nationality' => 'ID',
                    'status' => 'active',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $resId = (string) Str::uuid();
            $confCode = 'PB-WEB-' . strtoupper(Str::random(6));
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
                'source' => 'booking_engine',
                'guarantee_verified' => true,
                'total_estimated' => $finalTotal,
                'currency' => $property->default_currency ?? 'IDR',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $resRoomId = (string) Str::uuid();
            DB::table('reservation_rooms')->insert([
                'id' => $resRoomId,
                'property_id' => $property->id,
                'reservation_id' => $resId,
                'room_type_id' => $data['room_type_id'],
                'rate_plan_id' => $data['rate_plan_id'],
                'adults' => $data['adults'] ?? 2,
                'children' => 0,
                'subtotal_amount' => $quote['subtotal'],
                'service_charge_amount' => $quote['service_charge_total'],
                'tax_amount' => $quote['tax_total'],
                'total_amount' => $finalTotal,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $folio = $this->folioService->ensurePrimaryFolio($property->id, $resId, $guestId);
            $this->folioService->postCharge(
                $property->id,
                $folio->id,
                'room_charge',
                "Direct Booking Stay ({$data['check_in_date']} to {$data['check_out_date']})" . ($promo ? " [Promo {$promo->code}]" : ''),
                1,
                $finalTotal,
                false,
                $property->current_business_date,
                null,
                'GUEST_BOOKING_ENGINE',
                "direct_booking:{$resId}"
            );

            DB::table('direct_booking_sessions')->insert([
                'id' => (string) Str::uuid(),
                'property_id' => $property->id,
                'session_token' => 'DBS-' . strtoupper(Str::random(10)),
                'room_type_id' => $data['room_type_id'],
                'rate_plan_id' => $data['rate_plan_id'],
                'check_in_date' => $data['check_in_date'],
                'check_out_date' => $data['check_out_date'],
                'promo_code' => $promo?->code,
                'discount_amount' => $discount,
                'quoted_total' => $finalTotal,
                'reservation_id' => $resId,
                'status' => 'confirmed',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit->record(
                $property->organization_id,
                $property->id,
                null,
                'GUEST_BOOKING_ENGINE',
                'DIRECT_BOOKING_CREATED',
                'reservation',
                $resId,
                null,
                ['confirmation_code' => $confCode, 'promo_code' => $promo?->code, 'final_total' => $finalTotal]
            );

            return [
                'confirmation_code' => $confCode,
                'reservation_id' => $resId,
                'folio_id' => $folio->id,
                'promo_applied' => $promo?->code,
                'discount_amount' => number_format($discount, 2, '.', ''),
                'final_total' => number_format($finalTotal, 2, '.', ''),
            ];
            }
        );

        if (isset($result['error'])) {
            return $this->fail($result['error'], 'No sellable rooms available for selected dates', 409);
        }

        $provider = $data['payment_provider'] ?? 'none';
        if (in_array($provider, ['xendit', 'flywire'], true) && (float) $result['final_total'] > 0) {
            $payerCurr = $data['payer_currency'] ?? ($provider === 'xendit' ? 'IDR' : 'USD');
            $result['payment_session'] = $this->gatewayService->createGatewaySession(
                $property->id,
                $result['folio_id'],
                $provider,
                (float) $result['final_total'],
                $payerCurr,
                null,
                'GUEST_BOOKING_ENGINE'
            );
        }

        return $this->ok($result, 'Created', 201);
    }
}
