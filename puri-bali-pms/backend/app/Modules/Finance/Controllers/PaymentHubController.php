<?php

namespace App\Modules\Finance\Controllers;

use App\Core\Context\PropertyContext;
use App\Core\Http\Controllers\ApiController;
use App\Modules\Finance\Services\PaymentGatewayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PaymentHubController extends ApiController
{
    public function __construct(
        private readonly PropertyContext $context,
        private readonly PaymentGatewayService $gatewayService
    ) {
    }

    public function overview(): JsonResponse
    {
        $propertyId = $this->context->propertyId();

        $payments = DB::table('payments as p')
            ->join('folios as f', 'f.id', '=', 'p.folio_id')
            ->where('p.property_id', $propertyId)
            ->whereIn('p.provider', ['xendit', 'flywire'])
            ->orderByDesc('p.created_at')
            ->select('p.*', 'f.folio_number')
            ->limit(40)
            ->get();

        $webhooks = DB::table('payment_webhook_events')
            ->where(function ($q) use ($propertyId): void {
                $q->where('property_id', $propertyId)->orWhereNull('property_id');
            })
            ->orderByDesc('created_at')
            ->limit(30)
            ->get();

        $xenditCaptured = DB::table('payments')
            ->where('property_id', $propertyId)
            ->where('provider', 'xendit')
            ->where('direction', 'payment')
            ->where('status', 'captured')
            ->sum('amount');

        $flywireCaptured = DB::table('payments')
            ->where('property_id', $propertyId)
            ->where('provider', 'flywire')
            ->where('direction', 'payment')
            ->where('status', 'captured')
            ->sum('amount');

        $folios = DB::table('folios')
            ->where('property_id', $propertyId)
            ->whereIn('status', ['open', 'settled'])
            ->orderByDesc('created_at')
            ->select('id', 'folio_number', 'label', 'balance')
            ->limit(25)
            ->get();

        return $this->ok([
            'gateways' => $this->gatewayService->gatewayStatus(),
            'kpis' => [
                'xendit_captured_idr' => (float) $xenditCaptured,
                'flywire_captured_idr' => (float) $flywireCaptured,
                'pending_links' => $payments->where('status', 'pending')->count(),
                'webhooks_verified' => $webhooks->where('signature_valid', true)->count(),
                'webhooks_rejected' => $webhooks->where('signature_valid', false)->count(),
            ],
            'payments' => $payments,
            'webhooks' => $webhooks,
            'folios' => $folios,
        ]);
    }

    public function refund(Request $request, string $paymentId): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ]);

        try {
            $res = $this->gatewayService->executeGatewayRefund(
                $this->context->propertyId(),
                $paymentId,
                (float) $data['amount'],
                $data['reason'],
                $request->user()->id,
                $this->context->roleCode()
            );
            return $this->ok($res, 'Created', 201);
        } catch (\RuntimeException $e) {
            return $this->fail($e->getMessage(), 'Unable to execute gateway refund', 422);
        }
    }
}
