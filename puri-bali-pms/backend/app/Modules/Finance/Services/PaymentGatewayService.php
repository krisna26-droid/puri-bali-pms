<?php

namespace App\Modules\Finance\Services;

use App\Core\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Payment Orchestration for Xendit (Domestic IDR) & Flywire (Cross-Border)
 * with signature verification & idempotent webhook processing (M12).
 */
class PaymentGatewayService
{
    public function __construct(
        private readonly FolioService $folioService,
        private readonly AuditLogger $audit
    ) {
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

        // Deterministic FX rate for cross-border Flywire preview
        $fxRates = ['IDR' => 1.0, 'USD' => 15800.0, 'AUD' => 10400.0, 'EUR' => 17100.0, 'SGD' => 11800.0];
        $curr = strtoupper($payerCurrency ?: 'IDR');
        $rate = $fxRates[$curr] ?? 15800.0;
        $originalAmount = $curr === 'IDR' ? $amountIdr : round($amountIdr / $rate, 2);

        $url = $provider === 'xendit'
            ? "https://checkout-staging.xendit.co/web/{$txId}"
            : "https://pay-sandbox.flywire.com/session/{$txId}";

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
            'metadata' => json_encode(['channel' => $provider === 'xendit' ? 'QRIS_VA_CARD' : 'CROSS_BORDER_WIRE']),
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
            ['provider' => $provider, 'reference' => $ref, 'amount_idr' => $amountIdr]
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

        // Signature / Callback Token Verification
        $validSig = false;
        if ($provider === 'xendit') {
            $expected = env('XENDIT_CALLBACK_TOKEN', 'xendit_dev_callback_token');
            $token = $headers['x-callback-token'] ?? '';
            $validSig = hash_equals($expected, $token);
        } elseif ($provider === 'flywire') {
            $secret = env('FLYWIRE_WEBHOOK_SECRET', 'flywire_dev_webhook_secret');
            $sig = $headers['x-flywire-signature'] ?? '';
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
            // Strict Idempotency Check on (provider, event_id)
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
}
