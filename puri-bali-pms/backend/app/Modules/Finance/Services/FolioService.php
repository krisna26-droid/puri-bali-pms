<?php

namespace App\Modules\Finance\Services;

use App\Core\Audit\AuditLogger;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FolioService
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    public function ensurePrimaryFolio(string $propertyId, ?string $reservationId, ?string $guestId, ?string $actorUserId = null): object
    {
        if ($reservationId) {
            $existing = DB::table('folios')
                ->where('property_id', $propertyId)
                ->where('reservation_id', $reservationId)
                ->orderBy('created_at')
                ->first();
            if ($existing) {
                return $existing;
            }
        }

        $count = DB::table('folios')->where('property_id', $propertyId)->count() + 1;
        $folioNumber = 'FOL-' . date('Y') . '-' . str_pad((string) $count, 4, '0', STR_PAD_LEFT) . '-' . strtoupper(Str::random(3));
        $id = (string) Str::uuid();

        DB::table('folios')->insert([
            'id' => $id,
            'property_id' => $propertyId,
            'reservation_id' => $reservationId,
            'guest_id' => $guestId,
            'folio_number' => $folioNumber,
            'folio_type' => 'guest',
            'label' => 'Primary Guest Folio',
            'currency' => 'IDR',
            'status' => 'open',
            'total_charges' => 0,
            'total_payments' => 0,
            'balance' => 0,
            'created_by' => $actorUserId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('folios')->where('id', $id)->first();
    }

    public function postCharge(
        string $propertyId,
        string $folioId,
        string $itemType,
        string $description,
        float $quantity,
        float $unitAmount,
        bool $applyBaliTax = true,
        ?string $businessDate = null,
        ?string $actorUserId = null,
        ?string $actorRole = null,
        ?string $sourceReference = null
    ): array {
        return DB::transaction(function () use (
            $propertyId, $folioId, $itemType, $description, $quantity, $unitAmount,
            $applyBaliTax, $businessDate, $actorUserId, $actorRole, $sourceReference
        ): array {
            $folio = DB::table('folios')->where('property_id', $propertyId)->where('id', $folioId)->lockForUpdate()->first();
            if (! $folio) {
                throw new \RuntimeException('FOLIO_NOT_FOUND');
            }
            if ($folio->status === 'closed' || $folio->status === 'voided') {
                throw new \RuntimeException('FOLIO_CLOSED');
            }

            if ($sourceReference) {
                $dup = DB::table('folio_items')
                    ->where('property_id', $propertyId)
                    ->where('source_reference', $sourceReference)
                    ->first();
                if ($dup) {
                    return ['item' => $dup, 'duplicate' => true, 'folio' => $this->recalculateFolio($propertyId, $folioId)];
                }
            }

            $prop = DB::table('properties')->where('id', $propertyId)->first();
            $bDate = $businessDate ?: ($prop->current_business_date ?? now()->toDateString());

            $subtotal = bcmul(number_format($quantity, 2, '.', ''), number_format($unitAmount, 2, '.', ''), 2);
            $service = '0.00';
            $tax = '0.00';

            if ($applyBaliTax) {
                $rules = DB::table('tax_fee_rules')
                    ->where('property_id', $propertyId)
                    ->where('is_active', true)
                    ->where('effective_from', '<=', $bDate)
                    ->where(function ($q) use ($bDate): void {
                        $q->whereNull('effective_to')->orWhere('effective_to', '>=', $bDate);
                    })
                    ->orderBy('apply_order')
                    ->get();

                $running = $subtotal;
                foreach ($rules as $rule) {
                    $basis = $rule->is_compounded ? $running : $subtotal;
                    $amt = $rule->calc_type === 'percentage'
                        ? bcmul($basis, bcdiv((string) $rule->rate, '100', 6), 2)
                        : number_format((float) $rule->rate, 2, '.', '');
                    if (str_contains(strtoupper($rule->code), 'SRV') || str_contains(strtoupper($rule->code), 'SERVICE')) {
                        $service = bcadd($service, $amt, 2);
                    } else {
                        $tax = bcadd($tax, $amt, 2);
                    }
                    $running = bcadd($running, $amt, 2);
                }
            }

            $total = bcadd(bcadd($subtotal, $service, 2), $tax, 2);
            $itemId = (string) Str::uuid();

            DB::table('folio_items')->insert([
                'id' => $itemId,
                'property_id' => $propertyId,
                'folio_id' => $folioId,
                'reservation_id' => $folio->reservation_id,
                'business_date' => $bDate,
                'item_type' => $itemType,
                'description' => $description,
                'quantity' => $quantity,
                'unit_amount' => $unitAmount,
                'subtotal_amount' => $subtotal,
                'service_charge_amount' => $service,
                'tax_amount' => $tax,
                'total_amount' => $total,
                'is_voided' => false,
                'posted_by' => $actorUserId,
                'source_reference' => $sourceReference,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $updatedFolio = $this->recalculateFolio($propertyId, $folioId);

            $this->audit->record(
                $prop->organization_id,
                $propertyId,
                $actorUserId,
                $actorRole,
                'FINANCE_CHARGE_POSTED',
                'folio_item',
                $itemId,
                null,
                ['folio_id' => $folioId, 'item_type' => $itemType, 'total_amount' => $total]
            );

            return [
                'item' => DB::table('folio_items')->where('id', $itemId)->first(),
                'duplicate' => false,
                'folio' => $updatedFolio,
            ];
        });
    }

    public function recalculateFolio(string $propertyId, string $folioId): object
    {
        $charges = DB::table('folio_items')
            ->where('property_id', $propertyId)
            ->where('folio_id', $folioId)
            ->where('is_voided', false)
            ->sum('total_amount');

        $paymentsIn = DB::table('payments')
            ->where('property_id', $propertyId)
            ->where('folio_id', $folioId)
            ->whereIn('direction', ['payment', 'deposit'])
            ->where('status', 'captured')
            ->sum('amount');

        $refundsOut = DB::table('payments')
            ->where('property_id', $propertyId)
            ->where('folio_id', $folioId)
            ->where('direction', 'refund')
            ->where('status', 'captured')
            ->sum('amount');

        $netPayments = bcsub(number_format((float) $paymentsIn, 2, '.', ''), number_format((float) $refundsOut, 2, '.', ''), 2);
        $chargesStr = number_format((float) $charges, 2, '.', '');
        $balance = bcsub($chargesStr, $netPayments, 2);

        $folio = DB::table('folios')->where('id', $folioId)->first();
        $newStatus = $folio->status;
        if ($folio->status !== 'closed' && $folio->status !== 'voided') {
            $newStatus = ((float) $chargesStr > 0 && (float) $balance <= 0.0) ? 'settled' : 'open';
        }

        DB::table('folios')->where('id', $folioId)->update([
            'total_charges' => $chargesStr,
            'total_payments' => $netPayments,
            'balance' => $balance,
            'status' => $newStatus,
            'updated_at' => now(),
        ]);

        // Sync reservation financial_status (BR-036)
        if ($folio->reservation_id) {
            $finStatus = 'unpaid';
            if ((float) $refundsOut > 0 && (float) $netPayments <= 0) {
                $finStatus = 'refunded';
            } elseif ((float) $balance < 0) {
                $finStatus = 'overpaid';
            } elseif ((float) $chargesStr > 0 && (float) $balance <= 0.0) {
                $finStatus = 'paid';
            } elseif ((float) $netPayments > 0) {
                $finStatus = 'partially_paid';
            }

            DB::table('reservations')->where('id', $folio->reservation_id)->update([
                'financial_status' => $finStatus,
                'updated_at' => now(),
            ]);
        }

        return DB::table('folios')->where('id', $folioId)->first();
    }
}
