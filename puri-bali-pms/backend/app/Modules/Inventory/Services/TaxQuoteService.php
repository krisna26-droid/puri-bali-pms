<?php

namespace App\Modules\Inventory\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Deterministic versioned effective-dated tax & rate quote engine (BR-005, BR-008, A-005 / ADR-014).
 */
class TaxQuoteService
{
    public function quoteStay(string $propertyId, string $roomTypeId, string $ratePlanId, string $checkIn, string $checkOut): array
    {
        $start = Carbon::parse($checkIn);
        $end = Carbon::parse($checkOut);
        $nights = (int) $start->diffInDays($end);

        if ($nights <= 0) {
            return ['valid' => false, 'violations' => ['check_out_date must be strictly after check_in_date (BR-009)']];
        }

        $roomType = DB::table('room_types')
            ->where('property_id', $propertyId)
            ->where('id', $roomTypeId)
            ->first();

        if (! $roomType) {
            return ['valid' => false, 'violations' => ['Room type not found in active property']];
        }

        $violations = [];
        $nightlyBreakdown = [];
        $subtotalTotal = '0.00';
        $serviceTotal = '0.00';
        $taxTotal = '0.00';

        for ($i = 0; $i < $nights; $i++) {
            $stayDate = $start->copy()->addDays($i)->toDateString();

            $rateRow = DB::table('nightly_rates')
                ->where('property_id', $propertyId)
                ->where('rate_plan_id', $ratePlanId)
                ->where('room_type_id', $roomTypeId)
                ->where('stay_date', $stayDate)
                ->first();

            if ($rateRow) {
                if ($rateRow->stop_sell) {
                    $violations[] = "Stop-sell active on {$stayDate}";
                }
                if ($i === 0 && $rateRow->cta) {
                    $violations[] = "Closed to Arrival (CTA) on {$stayDate}";
                }
                if ($nights < (int) $rateRow->min_los) {
                    $violations[] = "Minimum length of stay ({$rateRow->min_los} nights) not met on {$stayDate}";
                }
                if ($rateRow->max_los && $nights > (int) $rateRow->max_los) {
                    $violations[] = "Maximum length of stay ({$rateRow->max_los} nights) exceeded on {$stayDate}";
                }
            }

            $baseRate = $rateRow ? number_format((float) $rateRow->rate_amount, 2, '.', '') : number_format((float) $roomType->base_rate, 2, '.', '');

            // Evaluate effective-dated tax rules active on stay_date (A-005 / ADR-014)
            $activeRules = DB::table('tax_fee_rules')
                ->where('property_id', $propertyId)
                ->where('is_active', true)
                ->where('effective_from', '<=', $stayDate)
                ->where(function ($q) use ($stayDate): void {
                    $q->whereNull('effective_to')->orWhere('effective_to', '>=', $stayDate);
                })
                ->orderBy('apply_order')
                ->get();

            $runningTaxable = $baseRate;
            $nightService = '0.00';
            $nightTax = '0.00';
            $ruleSnapshot = [];

            foreach ($activeRules as $rule) {
                $basis = $rule->is_compounded ? $runningTaxable : $baseRate;
                $amount = $rule->calc_type === 'percentage'
                    ? bcmul($basis, bcdiv((string) $rule->rate, '100', 6), 2)
                    : number_format((float) $rule->rate, 2, '.', '');

                if (str_contains(strtoupper($rule->code), 'SRV') || str_contains(strtoupper($rule->code), 'SERVICE')) {
                    $nightService = bcadd($nightService, $amount, 2);
                } else {
                    $nightTax = bcadd($nightTax, $amount, 2);
                }

                $runningTaxable = bcadd($runningTaxable, $amount, 2);
                $ruleSnapshot[] = [
                    'rule_id' => $rule->id,
                    'code' => $rule->code,
                    'version' => (int) $rule->version,
                    'rate' => (float) $rule->rate,
                    'is_compounded' => (bool) $rule->is_compounded,
                    'calculated_amount' => $amount,
                ];
            }

            $nightTotal = bcadd(bcadd($baseRate, $nightService, 2), $nightTax, 2);
            $subtotalTotal = bcadd($subtotalTotal, $baseRate, 2);
            $serviceTotal = bcadd($serviceTotal, $nightService, 2);
            $taxTotal = bcadd($taxTotal, $nightTax, 2);

            $nightlyBreakdown[] = [
                'stay_date' => $stayDate,
                'base_rate' => $baseRate,
                'service_charge' => $nightService,
                'tax_amount' => $nightTax,
                'night_total' => $nightTotal,
                'tax_rule_snapshot' => $ruleSnapshot,
            ];
        }

        $grandTotal = bcadd(bcadd($subtotalTotal, $serviceTotal, 2), $taxTotal, 2);

        return [
            'valid' => empty($violations),
            'violations' => $violations,
            'currency' => $roomType->currency,
            'nights' => $nights,
            'subtotal' => $subtotalTotal,
            'service_charge_total' => $serviceTotal,
            'tax_total' => $taxTotal,
            'grand_total' => $grandTotal,
            'nightly_breakdown' => $nightlyBreakdown,
        ];
    }
}
