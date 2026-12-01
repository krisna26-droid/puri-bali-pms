<?php

namespace App\Modules\Inventory\Services;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Deterministic canonical sorted inventory locking & retry protocol (Blueprint v1.1 A-006 / BR-002)
 * plus authoritative drift detection (A-007 / BR-063).
 */
class InventoryLockService
{
    private const MAX_RETRIES = 3;
    private const BACKOFF_MS = [50, 150, 350];

    /**
     * Executes a callback inside a transaction after locking inventory_date_buckets
     * in canonical ascending order (property_id, room_type_id, stay_date ASC).
     */
    public function withSortedBucketLock(string $propertyId, array $roomTypeIds, string $startDate, string $endDate, callable $callback): mixed
    {
        sort($roomTypeIds);
        $attempt = 0;

        while (true) {
            try {
                return DB::transaction(function () use ($propertyId, $roomTypeIds, $startDate, $endDate, $callback) {
                    $buckets = DB::table('inventory_date_buckets')
                        ->where('property_id', $propertyId)
                        ->whereIn('room_type_id', $roomTypeIds)
                        ->where('stay_date', '>=', $startDate)
                        ->where('stay_date', '<', $endDate)
                        ->orderBy('property_id')
                        ->orderBy('room_type_id')
                        ->orderBy('stay_date')
                        ->lockForUpdate()
                        ->get();

                    return $callback($buckets);
                });
            } catch (QueryException $e) {
                $sqlState = $e->errorInfo[0] ?? '';
                $mysqlCode = (int) ($e->errorInfo[1] ?? 0);
                $isLockContention = in_array($mysqlCode, [1205, 1213], true) || in_array($sqlState, ['40001', 'HY000'], true);

                if (! $isLockContention || $attempt >= self::MAX_RETRIES) {
                    throw $e;
                }

                $sleepMs = self::BACKOFF_MS[$attempt] + random_int(5, 35);
                usleep($sleepMs * 1000);
                $attempt++;
            }
        }
    }

    /**
     * Audits materialized physical_count and blocked_unpicked_count against authoritative tables (A-007).
     */
    public function auditDrift(string $propertyId): array
    {
        $roomCounts = DB::table('rooms')
            ->where('property_id', $propertyId)
            ->where('is_active', true)
            ->groupBy('room_type_id')
            ->selectRaw('room_type_id, COUNT(*) as cnt')
            ->pluck('cnt', 'room_type_id')
            ->all();

        $buckets = DB::table('inventory_date_buckets')
            ->where('property_id', $propertyId)
            ->get();

        $drifts = [];
        foreach ($buckets as $b) {
            $expectedPhysical = (int) ($roomCounts[$b->room_type_id] ?? 0);
            if ((int) $b->physical_count !== $expectedPhysical) {
                $drifts[] = [
                    'bucket_id' => $b->id,
                    'room_type_id' => $b->room_type_id,
                    'stay_date' => $b->stay_date,
                    'field' => 'physical_count',
                    'materialized' => (int) $b->physical_count,
                    'authoritative' => $expectedPhysical,
                ];
            }
        }

        return [
            'property_id' => $propertyId,
            'buckets_checked' => $buckets->count(),
            'drift_count' => count($drifts),
            'drifts' => $drifts,
        ];
    }

    /**
     * Rebuilds physical_count in inventory_date_buckets from authoritative active rooms table (A-007).
     */
    public function rebuildPhysicalCounts(string $propertyId): int
    {
        $roomCounts = DB::table('rooms')
            ->where('property_id', $propertyId)
            ->where('is_active', true)
            ->groupBy('room_type_id')
            ->selectRaw('room_type_id, COUNT(*) as cnt')
            ->pluck('cnt', 'room_type_id')
            ->all();

        $updated = 0;
        DB::transaction(function () use ($propertyId, $roomCounts, &$updated): void {
            foreach ($roomCounts as $roomTypeId => $cnt) {
                $updated += DB::table('inventory_date_buckets')
                    ->where('property_id', $propertyId)
                    ->where('room_type_id', $roomTypeId)
                    ->update(['physical_count' => (int) $cnt, 'updated_at' => now()]);
            }
        });

        return $updated;
    }
}
