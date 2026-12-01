<?php

namespace App\Core\Audit;

use App\Core\Logging\SanitizeSensitiveDataTap;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Append-only SHA-256 hash-chained audit trail (Blueprint v1.1 A-011 / ADR-016 / BR-065).
 */
class AuditLogger
{
    public function record(
        string $organizationId,
        ?string $propertyId,
        ?string $actorUserId,
        ?string $actorRole,
        string $eventCode,
        string $entityType,
        ?string $entityId = null,
        ?array $beforeState = null,
        ?array $afterState = null,
        ?string $reason = null
    ): string {
        $id = (string) Str::uuid();
        $createdAt = now()->format('Y-m-d H:i:s');
        $cleanBefore = $beforeState ? SanitizeSensitiveDataTap::sanitizeArray($beforeState) : null;
        $cleanAfter = $afterState ? SanitizeSensitiveDataTap::sanitizeArray($afterState) : null;

        $last = DB::table('audit_logs')
            ->where('organization_id', $organizationId)
            ->when($propertyId, fn ($q) => $q->where('property_id', $propertyId))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->value('entry_hash');

        $prevHash = $last ?: str_repeat('0', 64);
        $canonical = implode('|', [
            $prevHash,
            $id,
            $eventCode,
            $entityType,
            $entityId ?? '',
            json_encode($cleanAfter ?? []),
            $createdAt,
        ]);
        $entryHash = hash('sha256', $canonical);

        $req = request();

        DB::table('audit_logs')->insert([
            'id' => $id,
            'organization_id' => $organizationId,
            'property_id' => $propertyId,
            'actor_user_id' => $actorUserId,
            'actor_role' => $actorRole,
            'event_code' => $eventCode,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'before_state' => $cleanBefore ? json_encode($cleanBefore) : null,
            'after_state' => $cleanAfter ? json_encode($cleanAfter) : null,
            'reason' => $reason,
            'ip_address' => $req?->ip(),
            'correlation_id' => $req?->attributes->get('correlation_id'),
            'prev_hash' => $prevHash,
            'entry_hash' => $entryHash,
            'created_at' => $createdAt,
        ]);

        return $id;
    }
}
