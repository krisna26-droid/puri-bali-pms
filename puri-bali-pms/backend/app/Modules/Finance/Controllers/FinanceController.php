<?php

namespace App\Modules\Finance\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Context\PropertyContext;
use App\Core\Http\Controllers\ApiController;
use App\Modules\Finance\Services\FolioService;
use App\Modules\Finance\Services\PaymentGatewayService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FinanceController extends ApiController
{
    public function __construct(
        private readonly PropertyContext $context,
        private readonly FolioService $folioService,
        private readonly PaymentGatewayService $gatewayService,
        private readonly AuditLogger $audit
    ) {
    }

    public function folios(Request $request): JsonResponse
    {
        $propertyId = $this->context->propertyId();
        $folios = DB::table('folios as f')
            ->leftJoin('reservations as r', 'r.id', '=', 'f.reservation_id')
            ->leftJoin('guests as g', 'g.id', '=', 'f.guest_id')
            ->where('f.property_id', $propertyId)
            ->orderByDesc('f.created_at')
            ->select(
                'f.*',
                'r.confirmation_code',
                'r.operational_status as reservation_status',
                DB::raw("CONCAT(g.first_name, ' ', g.last_name) as guest_name")
            )
            ->get();

        return $this->ok(['folios' => $folios]);
    }

    public function showFolio(Request $request, string $id): JsonResponse
    {
        $propertyId = $this->context->propertyId();
        $folio = DB::table('folios')->where('property_id', $propertyId)->where('id', $id)->first();
        if (! $folio) {
            return $this->fail('FOLIO_NOT_FOUND', 'Folio not found in active property', 404);
        }

        $items = DB::table('folio_items')
            ->where('property_id', $propertyId)
            ->where('folio_id', $id)
            ->orderBy('created_at')
            ->get();

        $payments = DB::table('payments')
            ->where('property_id', $propertyId)
            ->where('folio_id', $id)
            ->orderByDesc('created_at')
            ->get();

        return $this->ok(['folio' => $folio, 'items' => $items, 'payments' => $payments]);
    }

    public function createFolio(Request $request): JsonResponse
    {
        $propertyId = $this->context->propertyId();
        $data = $request->validate([
            'reservation_id' => ['nullable', 'uuid'],
            'guest_id' => ['nullable', 'uuid'],
            'folio_type' => ['required', 'in:guest,master,company_ar'],
            'label' => ['required', 'string', 'max:120'],
        ]);

        $count = DB::table('folios')->where('property_id', $propertyId)->count() + 1;
        $folioNumber = 'FOL-' . date('Y') . '-' . str_pad((string) $count, 4, '0', STR_PAD_LEFT) . '-' . strtoupper(Str::random(3));
        $id = (string) Str::uuid();

        DB::table('folios')->insert([
            'id' => $id,
            'property_id' => $propertyId,
            'reservation_id' => $data['reservation_id'] ?? null,
            'guest_id' => $data['guest_id'] ?? null,
            'folio_number' => $folioNumber,
            'folio_type' => $data['folio_type'],
            'label' => $data['label'],
            'currency' => 'IDR',
            'status' => 'open',
            'created_by' => $request->user()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->ok(['folio' => DB::table('folios')->where('id', $id)->first()], 'Created', 201);
    }

    public function postCharge(Request $request, string $id): JsonResponse
    {
        $propertyId = $this->context->propertyId();
        $data = $request->validate([
            'item_type' => ['required', 'in:room_charge,fnb,spa,minibar,adjustment'],
            'description' => ['required', 'string', 'max:200'],
            'quantity' => ['required', 'numeric', 'min:0.01'],
            'unit_amount' => ['required', 'numeric', 'min:0'],
            'apply_bali_tax' => ['boolean'],
        ]);

        try {
            $res = $this->folioService->postCharge(
                $propertyId,
                $id,
                $data['item_type'],
                $data['description'],
                (float) $data['quantity'],
                (float) $data['unit_amount'],
                (bool) ($data['apply_bali_tax'] ?? true),
                null,
                $request->user()->id,
                $this->context->roleCode()
            );
            return $this->ok($res, 'Created', 201);
        } catch (\RuntimeException $e) {
            return $this->fail($e->getMessage(), 'Cannot post charge to folio', 422);
        }
    }

    public function transferItem(Request $request, string $id): JsonResponse
    {
        $propertyId = $this->context->propertyId();
        $data = $request->validate([
            'folio_item_id' => ['required', 'uuid'],
            'target_folio_id' => ['required', 'uuid'],
        ]);

        if ($id === $data['target_folio_id']) {
            return $this->fail('INVALID_TRANSFER', 'Source and target folio must differ', 422);
        }

        $result = DB::transaction(function () use ($propertyId, $id, $data, $request): array {
            $item = DB::table('folio_items')
                ->where('property_id', $propertyId)
                ->where('folio_id', $id)
                ->where('id', $data['folio_item_id'])
                ->where('is_voided', false)
                ->lockForUpdate()
                ->first();
            $target = DB::table('folios')
                ->where('property_id', $propertyId)
                ->where('id', $data['target_folio_id'])
                ->lockForUpdate()
                ->first();

            if (! $item || ! $target) {
                return ['error' => 'NOT_FOUND'];
            }

            DB::table('folio_items')->where('id', $item->id)->update([
                'folio_id' => $target->id,
                'updated_at' => now(),
            ]);

            $sourceFolio = $this->folioService->recalculateFolio($propertyId, $id);
            $targetFolio = $this->folioService->recalculateFolio($propertyId, $target->id);

            $prop = DB::table('properties')->where('id', $propertyId)->first();
            $this->audit->record(
                $prop->organization_id,
                $propertyId,
                $request->user()->id,
                $this->context->roleCode(),
                'FOLIO_ITEM_TRANSFERRED',
                'folio_item',
                $item->id,
                ['folio_id' => $id],
                ['folio_id' => $target->id]
            );

            return ['source_folio' => $sourceFolio, 'target_folio' => $targetFolio];
        });

        if (isset($result['error'])) {
            return $this->fail('TRANSFER_TARGET_NOT_FOUND', 'Item or target folio not found', 404);
        }

        return $this->ok($result);
    }

    public function voidItem(Request $request, string $id, string $itemId): JsonResponse
    {
        $propertyId = $this->context->propertyId();
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']]);

        $item = DB::table('folio_items')
            ->where('property_id', $propertyId)
            ->where('folio_id', $id)
            ->where('id', $itemId)
            ->where('is_voided', false)
            ->first();

        if (! $item) {
            return $this->fail('FOLIO_ITEM_NOT_FOUND', 'Active folio item not found', 404);
        }

        DB::table('folio_items')->where('id', $itemId)->update([
            'is_voided' => true,
            'void_reason' => $data['reason'],
            'voided_by' => $request->user()->id,
            'voided_at' => now(),
            'updated_at' => now(),
        ]);

        $folio = $this->folioService->recalculateFolio($propertyId, $id);
        $prop = DB::table('properties')->where('id', $propertyId)->first();
        $this->audit->record(
            $prop->organization_id,
            $propertyId,
            $request->user()->id,
            $this->context->roleCode(),
            'FOLIO_ITEM_VOIDED',
            'folio_item',
            $itemId,
            ['is_voided' => false, 'total_amount' => $item->total_amount],
            ['is_voided' => true],
            $data['reason']
        );

        return $this->ok(['folio' => $folio]);
    }

    public function recordPayment(Request $request, string $id): JsonResponse
    {
        $propertyId = $this->context->propertyId();
        $data = $request->validate([
            'provider' => ['required', 'in:cash,card_edc,bank_transfer'],
            'direction' => ['sometimes', 'in:payment,deposit'],
            'amount' => ['required', 'numeric', 'min:1'],
        ]);

        $folio = DB::table('folios')->where('property_id', $propertyId)->where('id', $id)->first();
        if (! $folio) {
            return $this->fail('FOLIO_NOT_FOUND', 'Folio not found', 404);
        }

        $openShift = DB::table('cashier_shifts')
            ->where('property_id', $propertyId)
            ->where('user_id', $request->user()->id)
            ->where('status', 'open')
            ->first();

        $paymentId = (string) Str::uuid();
        $ref = 'PAY-' . date('Ymd') . '-' . strtoupper(Str::random(6));
        DB::table('payments')->insert([
            'id' => $paymentId,
            'property_id' => $propertyId,
            'folio_id' => $id,
            'reservation_id' => $folio->reservation_id,
            'cashier_shift_id' => $openShift?->id,
            'payment_reference' => $ref,
            'provider' => $data['provider'],
            'direction' => $data['direction'] ?? 'payment',
            'status' => 'captured',
            'amount' => $data['amount'],
            'currency' => 'IDR',
            'recorded_by' => $request->user()->id,
            'paid_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($openShift && $data['provider'] === 'cash') {
            DB::table('cashier_shifts')->where('id', $openShift->id)->increment('expected_cash', (float) $data['amount']);
        }

        $updatedFolio = $this->folioService->recalculateFolio($propertyId, $id);
        $prop = DB::table('properties')->where('id', $propertyId)->first();
        $this->audit->record(
            $prop->organization_id,
            $propertyId,
            $request->user()->id,
            $this->context->roleCode(),
            'PAYMENT_RECORDED',
            'payment',
            $paymentId,
            null,
            ['provider' => $data['provider'], 'amount' => $data['amount'], 'reference' => $ref]
        );

        return $this->ok([
            'payment' => DB::table('payments')->where('id', $paymentId)->first(),
            'folio' => $updatedFolio,
        ], 'Created', 201);
    }

    public function createGatewayLink(Request $request, string $id): JsonResponse
    {
        $propertyId = $this->context->propertyId();
        $data = $request->validate([
            'provider' => ['required', 'in:xendit,flywire'],
            'amount' => ['required', 'numeric', 'min:1000'],
            'payer_currency' => ['sometimes', 'string', 'size:3'],
        ]);

        try {
            $res = $this->gatewayService->createGatewaySession(
                $propertyId,
                $id,
                $data['provider'],
                (float) $data['amount'],
                $data['payer_currency'] ?? 'IDR',
                $request->user()->id,
                $this->context->roleCode()
            );
            return $this->ok($res, 'Created', 201);
        } catch (\RuntimeException $e) {
            return $this->fail($e->getMessage(), 'Cannot create payment link', 404);
        }
    }

    public function webhookXendit(Request $request): JsonResponse
    {
        $headers = array_change_key_case($request->headers->all(), CASE_LOWER);
        $flatHeaders = array_map(fn ($v) => is_array($v) ? ($v[0] ?? '') : (string) $v, $headers);
        $res = $this->gatewayService->handleWebhook('xendit', $flatHeaders, $request->all());
        if (! $res['ok']) {
            return $this->fail($res['error_code'], 'Webhook rejected', $res['status_code']);
        }
        return $this->ok($res);
    }

    public function webhookFlywire(Request $request): JsonResponse
    {
        $headers = array_change_key_case($request->headers->all(), CASE_LOWER);
        $flatHeaders = array_map(fn ($v) => is_array($v) ? ($v[0] ?? '') : (string) $v, $headers);
        $res = $this->gatewayService->handleWebhook('flywire', $flatHeaders, $request->all());
        if (! $res['ok']) {
            return $this->fail($res['error_code'], 'Webhook rejected', $res['status_code']);
        }
        return $this->ok($res);
    }

    // M13 Segregation of Duties (SoD: creator != approver)
    public function listApprovals(Request $request): JsonResponse
    {
        $propertyId = $this->context->propertyId();
        $rows = DB::table('refund_approval_requests as r')
            ->join('folios as f', 'f.id', '=', 'r.folio_id')
            ->join('users as req_u', 'req_u.id', '=', 'r.requested_by')
            ->leftJoin('users as app_u', 'app_u.id', '=', 'r.approved_by')
            ->where('r.property_id', $propertyId)
            ->orderByDesc('r.created_at')
            ->select('r.*', 'f.folio_number', 'req_u.full_name as requested_by_name', 'app_u.full_name as approved_by_name')
            ->get();

        return $this->ok(['approvals' => $rows]);
    }

    public function requestRefundOrAdjustment(Request $request): JsonResponse
    {
        $propertyId = $this->context->propertyId();
        $data = $request->validate([
            'folio_id' => ['required', 'uuid'],
            'request_type' => ['required', 'in:refund,high_value_void,adjustment'],
            'amount' => ['required', 'numeric', 'min:1'],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ]);

        $id = (string) Str::uuid();
        DB::table('refund_approval_requests')->insert([
            'id' => $id,
            'property_id' => $propertyId,
            'folio_id' => $data['folio_id'],
            'request_type' => $data['request_type'],
            'amount' => $data['amount'],
            'reason' => $data['reason'],
            'status' => 'pending',
            'requested_by' => $request->user()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->ok(['approval' => DB::table('refund_approval_requests')->where('id', $id)->first()], 'Created', 201);
    }

    public function decideApproval(Request $request, string $approvalId): JsonResponse
    {
        $propertyId = $this->context->propertyId();
        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'decision_note' => ['nullable', 'string', 'max:255'],
        ]);

        $req = DB::table('refund_approval_requests')
            ->where('property_id', $propertyId)
            ->where('id', $approvalId)
            ->first();

        if (! $req) {
            return $this->fail('APPROVAL_NOT_FOUND', 'Approval request not found', 404);
        }
        if ($req->status !== 'pending') {
            return $this->fail('ALREADY_DECIDED', 'Approval request is already finalized', 409);
        }

        // Strict SoD Enforcement (BR-047 / INV-14): Creator cannot approve own request
        if ($req->requested_by === $request->user()->id) {
            return $this->fail('SOD_VIOLATION', 'Segregation of Duties violation: requester cannot approve or reject their own financial request (BR-047)', 403);
        }

        DB::transaction(function () use ($propertyId, $req, $data, $request): void {
            DB::table('refund_approval_requests')->where('id', $req->id)->update([
                'status' => $data['decision'],
                'approved_by' => $request->user()->id,
                'decision_note' => $data['decision_note'] ?? null,
                'decided_at' => now(),
                'updated_at' => now(),
            ]);

            if ($data['decision'] === 'approved' && $req->request_type === 'refund') {
                $folio = DB::table('folios')->where('id', $req->folio_id)->first();
                DB::table('payments')->insert([
                    'id' => (string) Str::uuid(),
                    'property_id' => $propertyId,
                    'folio_id' => $req->folio_id,
                    'reservation_id' => $folio?->reservation_id,
                    'payment_reference' => 'RFD-' . date('Ymd') . '-' . strtoupper(Str::random(5)),
                    'provider' => 'bank_transfer',
                    'direction' => 'refund',
                    'status' => 'captured',
                    'amount' => $req->amount,
                    'currency' => 'IDR',
                    'recorded_by' => $request->user()->id,
                    'paid_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $this->folioService->recalculateFolio($propertyId, $req->folio_id);
            }

            $prop = DB::table('properties')->where('id', $propertyId)->first();
            $this->audit->record(
                $prop->organization_id,
                $propertyId,
                $request->user()->id,
                $this->context->roleCode(),
                'SOD_APPROVAL_' . strtoupper($data['decision']),
                'refund_approval_request',
                $req->id,
                ['status' => 'pending'],
                ['status' => $data['decision'], 'amount' => $req->amount],
                $data['decision_note'] ?? $req->reason
            );
        });

        return $this->ok(['approval' => DB::table('refund_approval_requests')->where('id', $approvalId)->first()]);
    }

    // M14 Cashier Shifts & Direct Bill AR
    public function shifts(Request $request): JsonResponse
    {
        $propertyId = $this->context->propertyId();
        $shifts = DB::table('cashier_shifts as s')
            ->join('users as u', 'u.id', '=', 's.user_id')
            ->where('s.property_id', $propertyId)
            ->orderByDesc('s.opened_at')
            ->select('s.*', 'u.full_name as cashier_name')
            ->get();

        return $this->ok(['shifts' => $shifts]);
    }

    public function openShift(Request $request): JsonResponse
    {
        $propertyId = $this->context->propertyId();
        $data = $request->validate(['opening_float' => ['required', 'numeric', 'min:0']]);

        $existing = DB::table('cashier_shifts')
            ->where('property_id', $propertyId)
            ->where('user_id', $request->user()->id)
            ->where('status', 'open')
            ->first();
        if ($existing) {
            return $this->fail('SHIFT_ALREADY_OPEN', 'You already have an open cashier shift', 409);
        }

        $prop = DB::table('properties')->where('id', $propertyId)->first();
        $id = (string) Str::uuid();
        DB::table('cashier_shifts')->insert([
            'id' => $id,
            'property_id' => $propertyId,
            'user_id' => $request->user()->id,
            'shift_code' => 'SHF-' . date('md') . '-' . strtoupper(Str::random(4)),
            'business_date' => $prop->current_business_date,
            'opening_float' => $data['opening_float'],
            'expected_cash' => $data['opening_float'],
            'status' => 'open',
            'opened_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->ok(['shift' => DB::table('cashier_shifts')->where('id', $id)->first()], 'Created', 201);
    }

    public function closeShift(Request $request, string $shiftId): JsonResponse
    {
        $propertyId = $this->context->propertyId();
        $data = $request->validate([
            'actual_cash' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $shift = DB::table('cashier_shifts')
            ->where('property_id', $propertyId)
            ->where('id', $shiftId)
            ->where('status', 'open')
            ->first();

        if (! $shift) {
            return $this->fail('OPEN_SHIFT_NOT_FOUND', 'Open shift not found', 404);
        }

        $variance = bcsub(number_format((float) $data['actual_cash'], 2, '.', ''), number_format((float) $shift->expected_cash, 2, '.', ''), 2);

        DB::table('cashier_shifts')->where('id', $shiftId)->update([
            'actual_cash' => $data['actual_cash'],
            'variance' => $variance,
            'status' => 'closed',
            'closed_at' => now(),
            'notes' => $data['notes'] ?? null,
            'updated_at' => now(),
        ]);

        return $this->ok(['shift' => DB::table('cashier_shifts')->where('id', $shiftId)->first()]);
    }

    public function arAccounts(Request $request): JsonResponse
    {
        $propertyId = $this->context->propertyId();
        $accounts = DB::table('ar_accounts')->where('property_id', $propertyId)->orderBy('company_name')->get();
        $invoices = DB::table('ar_invoices as i')
            ->join('ar_accounts as a', 'a.id', '=', 'i.ar_account_id')
            ->where('i.property_id', $propertyId)
            ->orderByDesc('i.issue_date')
            ->select('i.*', 'a.company_name')
            ->get();

        return $this->ok(['accounts' => $accounts, 'invoices' => $invoices]);
    }

    public function createArAccount(Request $request): JsonResponse
    {
        $propertyId = $this->context->propertyId();
        $data = $request->validate([
            'account_code' => ['required', 'string', 'max:32'],
            'company_name' => ['required', 'string', 'max:150'],
            'contact_email' => ['nullable', 'email'],
            'credit_limit' => ['required', 'numeric', 'min:0'],
            'payment_terms_days' => ['sometimes', 'integer', 'min:1', 'max:120'],
        ]);

        $id = (string) Str::uuid();
        DB::table('ar_accounts')->insert([
            'id' => $id,
            'property_id' => $propertyId,
            'account_code' => strtoupper($data['account_code']),
            'company_name' => $data['company_name'],
            'contact_email' => $data['contact_email'] ?? null,
            'credit_limit' => $data['credit_limit'],
            'current_balance' => 0,
            'payment_terms_days' => $data['payment_terms_days'] ?? 30,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->ok(['account' => DB::table('ar_accounts')->where('id', $id)->first()], 'Created', 201);
    }

    public function transferFolioToAr(Request $request, string $id): JsonResponse
    {
        $propertyId = $this->context->propertyId();
        $data = $request->validate(['ar_account_id' => ['required', 'uuid']]);

        $folio = DB::table('folios')->where('property_id', $propertyId)->where('id', $id)->first();
        $account = DB::table('ar_accounts')->where('property_id', $propertyId)->where('id', $data['ar_account_id'])->first();

        if (! $folio || ! $account) {
            return $this->fail('NOT_FOUND', 'Folio or AR account not found', 404);
        }
        if ((float) $folio->balance <= 0) {
            return $this->fail('ZERO_BALANCE', 'Folio has no positive balance to transfer to AR', 422);
        }

        $prop = DB::table('properties')->where('id', $propertyId)->first();
        $invId = (string) Str::uuid();
        $bDate = $prop->current_business_date;

        DB::transaction(function () use ($propertyId, $folio, $account, $invId, $bDate, $request): void {
            DB::table('payments')->insert([
                'id' => (string) Str::uuid(),
                'property_id' => $propertyId,
                'folio_id' => $folio->id,
                'reservation_id' => $folio->reservation_id,
                'payment_reference' => 'DBAR-' . date('Ymd') . '-' . strtoupper(Str::random(5)),
                'provider' => 'direct_bill_ar',
                'direction' => 'payment',
                'status' => 'captured',
                'amount' => $folio->balance,
                'currency' => 'IDR',
                'recorded_by' => $request->user()->id,
                'paid_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('ar_invoices')->insert([
                'id' => $invId,
                'property_id' => $propertyId,
                'ar_account_id' => $account->id,
                'folio_id' => $folio->id,
                'invoice_number' => 'INV-' . date('Ymd') . '-' . strtoupper(Str::random(4)),
                'issue_date' => $bDate,
                'due_date' => Carbon::parse($bDate)->addDays($account->payment_terms_days)->toDateString(),
                'total_amount' => $folio->balance,
                'paid_amount' => 0,
                'status' => 'open',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('ar_accounts')->where('id', $account->id)->increment('current_balance', (float) $folio->balance);
            $this->folioService->recalculateFolio($propertyId, $folio->id);
        });

        return $this->ok(['invoice' => DB::table('ar_invoices')->where('id', $invId)->first()], 'Created', 201);
    }
}
