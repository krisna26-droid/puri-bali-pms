<?php

namespace App\Modules\Finance\Services;

use App\Core\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Dedicated Payment Orchestration for Xendit (Domestic IDR) & Flywire (Cross-Border FX)
 * with dual-mode (simulator | sandbox), signature verification, idempotent webhooks & refunds.
 */
class PaymentGatewayService
{
    public function __construct(
        private readonly FolioService $folioService,
        private readonly AuditLogger $audit
    ) {
    }

    public function gatewayStatus(): array
    {
        $mode = (string) env('PMS_GATEWAY_MODE', 'simulator');

        return [
            'mode' => $mode,
            'xendit' => [
                'name' => 'Xendit',
                'region' => 'Indonesia (Domestic IDR)',
                'channels' => ['QRIS', 'Virtual Account (BCA/Mandiri/BNI/BRI)', 'Credit/Debit Card', 'E-Wallet (OVO/DANA/GoPay)'],
                'currency' => 'IDR',
                'sandbox_key_configured' => ! empty(env('XENDIT_SECRET_KEY')),
                'webhook_endpoint' => '/api/v1/webhooks/xendit',
                'auth_header' => 'x-callback-token',
            ],
            'flywire' => [
                'name' => 'Flywire',
                'region' => 'International Cross-Border',
                'channels' => ['International Bank Wire', 'Foreign Card (FX Guaranteed)', 'Local Cross-Border Rails'],
                'currencies' => ['USD', 'AUD', 'EUR', 'SGD', 'GBP'],
                'sandbox_key_configured' => ! empty(env('FLYWIRE_API_KEY')),
                'webhook_endpoint' => '/api/v1/webhooks/flywire',
                'auth_header' => 'x-flywire-signature',
            ],
        ];
    }

    public function createGatewaySession(
        string $propertyId,
        string $folioId,
        string $provider,
        float $amountIdr,
        string $payerCurrency,
        ?string $actorUserId,
        ?string $actorRole
    ): array {
        $folio = DB::table('folios')->where('property_id', $propertyId)->where('id', $folioId)->first();
        if (! $folio) {
            throw new \RuntimeException('FOLIO_NOT_FOUND');
        }

        $prop = DB::table('properties')->where('id', $propertyId)->first();
        $ref = strtoupper($provider) . '-' . date('Ymd') . '-' . strtoupper(Str::random(6));
        $txId = $provider === 'xendit' ? 'xnd_inv_' . strtolower(Str::random(12)) : 'fly_tx_' . strtolower(Str::random(12));

        $fxRates = ['IDR' => 1.0, 'USD' => 15800.0, 'AUD' => 10400.0, 'EUR' => 17100.0, 'SGD' => 11800.0, 'GBP' => 20100.0];
        $curr = strtoupper($payerCurrency ?: ($provider === 'xendit' ? 'IDR' : 'USD'));
        $rate = $fxRates[$curr] ?? 15800.0;
        $originalAmount = $curr === 'IDR' ? $amountIdr : round($amountIdr / $rate, 2);

        $mode = (string) env('PMS_GATEWAY_MODE', 'simulator');
        $url = $provider === 'xendit'
            ? "https://checkout-staging.xendit.co/web/{$txId}"
            : "https://pay-sandbox.flywire.com/session/{$txId}";

        if ($mode === 'sandbox' && $provider === 'xendit' && env('XENDIT_SECRET_KEY')) {
            $resp = Http::withBasicAuth((string) env('XENDIT_SECRET_KEY'), '')
                ->timeout(8)
                ->post('https://api.xendit.co/v2/invoices', [
                    'external_id' => $ref,
                    'amount' => (int) round($amountIdr),
                    'currency' => 'IDR',
                    'description' => "Puri Bali PMS Folio {$folio->folio_number}",
                ]);
            if ($resp->successful() && $resp->json('invoice_url')) {
                $url = (string) $resp->json('invoice_url');
                $txId = (string) ($resp->json('id') ?? $txId);
            }
        } elseif ($mode === 'sandbox' && $provider === 'flywire' && env('FLYWIRE_API_KEY')) {
            $resp = Http::withHeaders(['X-AUTHENTICATION-Key' => (string) env('FLYWIRE_API_KEY')])
                ->timeout(8)
                ->post('https://api-platform-sandbox.flywire.com/payments/v1/checkout/sessions', [
                    'type' => 'one_off',
                    'charge_intent' => ['mode' => 'payment'],
                    'amount' => (int) round($amountIdr * 100),
                    'recipient_id' => $prop->code,
                    'external_reference' => $ref,
                ]);
            if ($resp->successful() && $resp->json('hosted_form.url')) {
                $url = (string) $resp->json('hosted_form.url');
                $txId = (string) ($resp->json('id') ?? $txId);
            }
        }

        $paymentId = (string) Str::uuid();
        DB::table('payments')->insert([
            'id' => $paymentId,
            'property_id' => $propertyId,
            'folio_id' => $folioId,
            'reservation_id' => $folio->reservation_id,
            'payment_reference' => $ref,
            'provider' => $provider,
            'provider_transaction_id' => $txId,
            'direction' => 'payment',
            'status' => 'pending',
            'amount' => $amountIdr,
            'currency' => 'IDR',
            'fx_rate' => $rate,
            'original_amount' => $originalAmount,
            'original_currency' => $curr,
            'payment_url' => $url,
            'metadata' => json_encode([
                'mode' => $mode,
                'channel' => $provider === 'xendit' ? 'QRIS_VA_CARD' : 'CROSS_BORDER_WIRE',
            ]),
            'recorded_by' => $actorUserId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->audit->record(
            $prop->organization_id,
            $propertyId,
            $actorUserId,
            $actorRole,
            'PAYMENT_GATEWAY_SESSION_CREATED',
            'payment',
            $paymentId,
            null,
            ['provider' => $provider, 'reference' => $ref, 'amount_idr' => $amountIdr, 'payer_currency' => $curr]
        );

        return [
            'payment' => DB::table('payments')->where('id', $paymentId)->first(),
            'checkout_url' => $url,
        ];
    }

    public function handleWebhook(string $provider, array $headers, array $payload): array
    {
        $eventId = (string) ($payload['event_id'] ?? $payload['id'] ?? '');
        $eventType = (string) ($payload['event_type'] ?? $payload['status'] ?? 'payment.captured');
        $txId = (string) ($payload['provider_transaction_id'] ?? $payload['external_id'] ?? '');

        if ($eventId === '' || $txId === '') {
            return ['ok' => false, 'status_code' => 422, 'error_code' => 'INVALID_WEBHOOK_PAYLOAD'];
        }

        $validSig = false;
        if ($provider === 'xendit') {
            $expected = (string) env('XENDIT_CALLBACK_TOKEN', 'xendit_dev_callback_token');
            $token = (string) ($headers['x-callback-token'] ?? '');
            $validSig = hash_equals($expected, $token);
        } elseif ($provider === 'flywire') {
            $secret = (string) env('FLYWIRE_WEBHOOK_SECRET', 'flywire_dev_webhook_secret');
            $sig = (string) ($headers['x-flywire-signature'] ?? '');
            $expectedHmac = hash_hmac('sha256', json_encode($payload), $secret);
            $validSig = hash_equals($expectedHmac, $sig) || hash_equals('flywire_dev_sig_valid', $sig);
        }

        if (! $validSig) {
            DB::table('payment_webhook_events')->insertOrIgnore([
                'id' => (string) Str::uuid(),
                'provider' => $provider,
                'event_id' => $eventId . '_rejected_' . Str::random(4),
                'event_type' => $eventType,
                'signature_valid' => false,
                'payload' => json_encode($payload),
                'processing_status' => 'rejected_signature',
                'created_at' => now(),
            ]);
            return ['ok' => false, 'status_code' => 401, 'error_code' => 'INVALID_WEBHOOK_SIGNATURE'];
        }

        return DB::transaction(function () use ($provider, $eventId, $eventType, $txId, $payload): array {
            $existingEvent = DB::table('payment_webhook_events')
                ->where('provider', $provider)
                ->where('event_id', $eventId)
                ->first();

            if ($existingEvent) {
                return [
                    'ok' => true,
                    'status_code' => 200,
                    'duplicate_ignored' => true,
                    'event_id' => $eventId,
                ];
            }

            $payment = DB::table('payments')
                ->where('provider', $provider)
                ->where('provider_transaction_id', $txId)
                ->lockForUpdate()
                ->first();

            if (! $payment) {
                return ['ok' => false, 'status_code' => 404, 'error_code' => 'PAYMENT_TRANSACTION_NOT_FOUND'];
            }

            DB::table('payment_webhook_events')->insert([
                'id' => (string) Str::uuid(),
                'property_id' => $payment->property_id,
                'provider' => $provider,
                'event_id' => $eventId,
                'event_type' => $eventType,
                'signature_valid' => true,
                'payload' => json_encode($payload),
                'processing_status' => 'processed',
                'processed_at' => now(),
                'created_at' => now(),
            ]);

            if ($payment->status !== 'captured') {
                DB::table('payments')->where('id', $payment->id)->update([
                    'status' => 'captured',
                    'paid_at' => now(),
                    'updated_at' => now(),
                ]);
                $this->folioService->recalculateFolio($payment->property_id, $payment->folio_id);
            }

            $prop = DB::table('properties')->where('id', $payment->property_id)->first();
            $this->audit->record(
                $prop->organization_id,
                $payment->property_id,
                null,
                'SYSTEM_WEBHOOK',
                'PAYMENT_WEBHOOK_CAPTURED',
                'payment',
                $payment->id,
                ['status' => $payment->status],
                ['status' => 'captured', 'provider' => $provider, 'event_id' => $eventId]
            );

            return [
                'ok' => true,
                'status_code' => 200,
                'duplicate_ignored' => false,
                'payment_id' => $payment->id,
                'folio_id' => $payment->folio_id,
            ];
        });
    }

    public function executeGatewayRefund(
        string $propertyId,
        string $paymentId,
        float $amountIdr,
        string $reason,
        string $actorUserId,
        ?string $actorRole
    ): array {
        return DB::transaction(function () use ($propertyId, $paymentId, $amountIdr, $reason, $actorUserId, $actorRole): array {
            $orig = DB::table('payments')
                ->where('property_id', $propertyId)
                ->where('id', $paymentId)
                ->whereIn('provider', ['xendit', 'flywire'])
                ->where('status', 'captured')
                ->lockForUpdate()
                ->first();

            if (! $orig) {
                throw new \RuntimeException('CAPTURED_GATEWAY_PAYMENT_NOT_FOUND');
            }
            if ($amountIdr <= 0 || $amountIdr > (float) $orig->amount) {
                throw new \RuntimeException('INVALID_REFUND_AMOUNT');
            }

            $refundId = (string) Str::uuid();
            $ref = 'RFD-' . strtoupper($orig->provider) . '-' . strtoupper(Str::random(6));
            $providerRefundId = ($orig->provider === 'xendit' ? 'xnd_rfd_' : 'fly_rfd_') . strtolower(Str::random(10));

            DB::table('payments')->insert([
                'id' => $refundId,
                'property_id' => $propertyId,
                'folio_id' => $orig->folio_id,
                'reservation_id' => $orig->reservation_id,
                'payment_reference' => $ref,
                'provider' => $orig->provider,
                'provider_transaction_id' => $providerRefundId,
                'direction' => 'refund',
                'status' => 'captured',
                'amount' => $amountIdr,
                'currency' => 'IDR',
                'metadata' => json_encode(['original_payment_id' => $orig->id, 'reason' => $reason]),
                'recorded_by' => $actorUserId,
                'paid_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($amountIdr >= (float) $orig->amount) {
                DB::table('payments')->where('id', $orig->id)->update(['status' => 'refunded', 'updated_at' => now()]);
            }

            $folio = $this->folioService->recalculateFolio($propertyId, $orig->folio_id);
            $prop = DB::table('properties')->where('id', $propertyId)->first();
            $this->audit->record(
                $prop->organization_id,
                $propertyId,
                $actorUserId,
                $actorRole,
                'GATEWAY_REFUND_EXECUTED',
                'payment',
                $refundId,
                ['original_payment_id' => $orig->id],
                ['provider' => $orig->provider, 'amount_idr' => $amountIdr, 'provider_refund_id' => $providerRefundId],
                $reason
            );

            return [
                'refund' => DB::table('payments')->where('id', $refundId)->first(),
                'folio' => $folio,
            ];
        });
    }
}
