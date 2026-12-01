<?php

namespace App\Modules\Identity\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class RbacService
{
    public function getUserPropertyAssignments(string $userId): array
    {
        return DB::table('user_property_roles as upr')
            ->join('roles as r', 'r.id', '=', 'upr.role_id')
            ->join('properties as p', 'p.id', '=', 'upr.property_id')
            ->where('upr.user_id', $userId)
            ->where('p.status', 'active')
            ->select('upr.property_id', 'p.code as property_code', 'p.name as property_name', 'upr.role_id', 'r.code as role_code', 'r.name as role_name')
            ->orderBy('p.code')
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();
    }

    public function getPermissionsForRole(string $roleId, string $roleCode): array
    {
        if ($roleCode === 'ROL-01') {
            return ['*'];
        }

        return Cache::remember("rbac:role_perms:{$roleId}", 300, function () use ($roleId): array {
            return DB::table('role_permissions as rp')
                ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
                ->where('rp.role_id', $roleId)
                ->pluck('p.code')
                ->all();
        });
    }

    public function flushRolePermissionCache(string $roleId): void
    {
        Cache::forget("rbac:role_perms:{$roleId}");
    }
}
