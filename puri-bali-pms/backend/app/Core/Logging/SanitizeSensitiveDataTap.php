<?php

namespace App\Core\Logging;

use Illuminate\Log\Logger;
use Monolog\LogRecord;

/**
 * Redacts sensitive credentials, tokens, secrets, and raw payment/PII keys
 * before log records are written (Blueprint v1.1 ADR-016 / BR-065).
 */
class SanitizeSensitiveDataTap
{
    private const REDACTED_KEYS = [
        'password',
        'password_hash',
        'password_confirmation',
        'secret',
        'token',
        'api_key',
        'authorization',
        'x-callback-token',
        'mfa_secret',
        'mfa_secret_encrypted',
        'credentials_encrypted',
        'webhook_secret_encrypted',
        'id_number',
        'id_number_encrypted',
        'card_number',
        'pan',
        'cvv',
        'cvc',
    ];

    public function __invoke(Logger $logger): void
    {
        foreach ($logger->getHandlers() as $handler) {
            $handler->pushProcessor(function (LogRecord $record): LogRecord {
                return $record->with(
                    context: self::sanitizeArray($record->context),
                    extra: self::sanitizeArray($record->extra),
                );
            });
        }
    }

    public static function sanitizeArray(array $data): array
    {
        $sanitized = [];

        foreach ($data as $key => $value) {
            $normalizedKey = strtolower((string) $key);

            if (self::isSensitiveKey($normalizedKey)) {
                $sanitized[$key] = '[REDACTED]';
                continue;
            }

            if (is_array($value)) {
                $sanitized[$key] = self::sanitizeArray($value);
                continue;
            }

            $sanitized[$key] = $value;
        }

        return $sanitized;
    }

    private static function isSensitiveKey(string $key): bool
    {
        foreach (self::REDACTED_KEYS as $needle) {
            if ($key === $needle || str_contains($key, $needle)) {
                return true;
            }
        }

        return false;
    }
}
