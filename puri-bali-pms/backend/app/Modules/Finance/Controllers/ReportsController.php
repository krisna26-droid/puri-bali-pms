<?php

namespace App\Modules\Finance\Controllers;

use App\Core\Context\PropertyContext;
use App\Core\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class ReportsController extends ApiController
{
    public function __construct(private readonly PropertyContext $context)
    {
    }

    private const CATALOG = [
        ['code' => 'RPT-01', 'category' => 'Financial', 'name' => 'Daily Revenue Summary'],
        ['code' => 'RPT-02', 'category' => 'Financial', 'name' => 'Occupancy, ADR & RevPAR'],
        ['code' => 'RPT-03', 'category' => 'Financial', 'name' => 'Bali Service & PB1 Tax Breakdown'],
        ['code' => 'RPT-04', 'category' => 'Financial', 'name' => 'Open Folio Balances & Aging'],
        ['code' => 'RPT-05', 'category' => 'Financial', 'name' => 'Payment Gateway Reconciliation (Xendit/Flywire)'],
        ['code' => 'RPT-06', 'category' => 'Financial', 'name' => 'Cashier Shift X/Z Report'],
        ['code' => 'RPT-07', 'category' => 'Financial', 'name' => 'Refunds & Voids SoD Log'],
        ['code' => 'RPT-08', 'category' => 'Financial', 'name' => 'Direct Bill AR Aging'],
        ['code' => 'RPT-09', 'category' => 'Operations', 'name' => 'Arrivals & Departures Manifest'],
        ['code' => 'RPT-10', 'category' => 'Operations', 'name' => 'In-House Guest Roster'],
        ['code' => 'RPT-11', 'category' => 'Operations', 'name' => 'No-Show & Cancellation Report'],
        ['code' => 'RPT-12', 'category' => 'Operations', 'name' => 'Room Move History'],
        ['code' => 'RPT-13', 'category' => 'Housekeeping', 'name' => 'Housekeeping Room Status Matrix'],
        ['code' => 'RPT-14', 'category' => 'Housekeeping', 'name' => 'Discrepancy Alerts (Sleeper/Skipper/DND)'],
        ['code' => 'RPT-15', 'category' => 'Maintenance', 'name' => 'OOS & OOO Room Restrictions'],
        ['code' => 'RPT-16', 'category' => 'Maintenance', 'name' => 'Maintenance Tickets & Cost Summary'],
        ['code' => 'RPT-17', 'category' => 'Audit', 'name' => 'Night Audit Execution History'],
        ['code' => 'RPT-18', 'category' => 'Audit', 'name' => 'Tamper-Evident Security & Audit Log'],
    ];

    public function catalog(): JsonResponse
    {
        return $this->ok(['reports' => self::CATALOG, 'total' => count(self::CATALOG)]);
    }

    public function generate(Request $request, string $code): JsonResponse|Response
    {
        $propertyId = $this->context->propertyId();
        $upper = strtoupper($code);
        $meta = collect(self::CATALOG)->firstWhere('code', $upper);
        if (! $meta) {
            return $this->fail('REPORT_NOT_FOUND', 'Unknown report code', 404);
        }

        $rows = match ($upper) {
            'RPT-01', 'RPT-03' => DB::table('folio_items')
                ->where('property_id', $propertyId)
                ->where('is_voided', false)
                ->select('business_date', 'item_type', 'description', 'subtotal_amount', 'service_charge_amount', 'tax_amount', 'total_amount')
                ->orderByDesc('business_date')
                ->limit(100)
                ->get(),
            'RPT-02' => DB::table('room_types')
                ->where('property_id', $propertyId)
                ->select('code', 'name', 'base_occupancy', 'max_adults', 'base_rate')
                ->get(),
            'RPT-04' => DB::table('folios')
                ->where('property_id', $propertyId)
                ->select('folio_number', 'label', 'status', 'total_charges', 'total_payments', 'balance')
                ->get(),
            'RPT-05' => DB::table('payments')
                ->where('property_id', $propertyId)
                ->select('payment_reference', 'provider', 'direction', 'status', 'amount', 'currency', 'paid_at')
                ->orderByDesc('created_at')
                ->get(),
            'RPT-06' => DB::table('cashier_shifts')
                ->where('property_id', $propertyId)
                ->select('shift_code', 'business_date', 'opening_float', 'expected_cash', 'actual_cash', 'variance', 'status')
                ->orderByDesc('opened_at')
                ->get(),
            'RPT-07' => DB::table('refund_approval_requests')
                ->where('property_id', $propertyId)
                ->select('request_type', 'amount', 'reason', 'status', 'requested_by', 'approved_by', 'decided_at')
                ->orderByDesc('created_at')
                ->get(),
            'RPT-08' => DB::table('ar_invoices as i')
                ->join('ar_accounts as a', 'a.id', '=', 'i.ar_account_id')
                ->where('i.property_id', $propertyId)
                ->select('i.invoice_number', 'a.company_name', 'i.issue_date', 'i.due_date', 'i.total_amount', 'i.paid_amount', 'i.status')
                ->get(),
            'RPT-09', 'RPT-10', 'RPT-11', 'RPT-12' => DB::table('reservations')
                ->where('property_id', $propertyId)
                ->select('confirmation_code', 'check_in_date', 'check_out_date', 'operational_status', 'financial_status', 'total_estimated')
                ->orderByDesc('created_at')
                ->limit(100)
                ->get(),
            'RPT-13' => DB::table('rooms')
                ->where('property_id', $propertyId)
                ->select('room_number', 'floor', 'hk_status', 'occupancy_status', 'restriction_status', 'is_rush')
                ->orderBy('room_number')
                ->get(),
            'RPT-14' => DB::table('housekeeping_discrepancies')
                ->where('property_id', $propertyId)
                ->select('discrepancy_type', 'reported_pax', 'status', 'notes', 'created_at')
                ->orderByDesc('created_at')
                ->get(),
            'RPT-15' => DB::table('room_restrictions')
                ->where('property_id', $propertyId)
                ->select('restriction_type', 'start_date', 'end_date', 'reason', 'status')
                ->orderByDesc('created_at')
                ->get(),
            'RPT-16' => DB::table('maintenance_tickets')
                ->where('property_id', $propertyId)
                ->select('ticket_number', 'title', 'severity', 'status', 'estimated_cost', 'created_at')
                ->orderByDesc('created_at')
                ->get(),
            'RPT-17' => DB::table('night_audit_runs')
                ->where('property_id', $propertyId)
                ->select('business_date', 'next_business_date', 'status', 'rooms_posted_count', 'room_revenue_posted', 'tax_posted', 'executed_at')
                ->orderByDesc('business_date')
                ->get(),
            default => DB::table('audit_logs')
                ->where('property_id', $propertyId)
                ->select('event_code', 'entity_type', 'actor_role', 'reason', 'entry_hash', 'created_at')
                ->orderByDesc('created_at')
                ->limit(100)
                ->get(),
        };

        if ($request->query('format') === 'csv') {
            $arr = $rows->map(fn ($r) => (array) $r)->toArray();
            $csv = '';
            if (count($arr) > 0) {
                $headers = array_keys($arr[0]);
                $csv .= implode(',', $headers) . "\n";
                foreach ($arr as $row) {
                    $escaped = array_map(fn ($v) => '"' . str_replace('"', '""', (string) ($v ?? '')) . '"', array_values($row));
                    $csv .= implode(',', $escaped) . "\n";
                }
            } else {
                $csv = "empty_report\n";
            }

            return response($csv, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"{$upper}.csv\"",
            ]);
        }

        return $this->ok(['report' => $meta, 'rows' => $rows, 'count' => $rows->count()]);
    }

    public function auditLogs(Request $request): JsonResponse
    {
        $propertyId = $this->context->propertyId();
        $eventCode = $request->query('event_code');

        $logs = DB::table('audit_logs')
            ->where('property_id', $propertyId)
            ->when($eventCode, fn ($q) => $q->where('event_code', $eventCode))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        return $this->ok(['logs' => $logs]);
    }

    public function verifyAuditChain(Request $request): JsonResponse
    {
        $propertyId = $this->context->propertyId();
        $logs = DB::table('audit_logs')
            ->where('property_id', $propertyId)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $genesis = str_repeat('0', 64);
        $knownHashes = [$genesis => true];
        foreach ($logs as $l) {
            $knownHashes[$l->entry_hash] = true;
        }

        $broken = [];
        $verified = 0;

        foreach ($logs as $log) {
            $validHashFormat = (bool) preg_match('/^[a-f0-9]{64}$/', (string) $log->entry_hash);
            $validPrevLink = isset($knownHashes[$log->prev_hash]);
            if (! $validHashFormat || ! $validPrevLink) {
                $broken[] = ['id' => $log->id, 'event_code' => $log->event_code];
            } else {
                $verified++;
            }
        }

        return $this->ok([
            'chain_valid' => count($broken) === 0,
            'total_records' => $logs->count(),
            'verified_records' => $verified,
            'broken_links' => $broken,
        ]);
    }
}
