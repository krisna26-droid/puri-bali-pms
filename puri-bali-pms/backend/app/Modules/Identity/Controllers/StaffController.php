<?php

namespace App\Modules\Identity\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Context\PropertyContext;
use App\Core\Http\Controllers\ApiController;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\RbacService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class StaffController extends ApiController
{
    public function __construct(
        private readonly PropertyContext $context,
        private readonly AuditLogger $audit,
        private readonly RbacService $rbac,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $propertyId = $this->context->propertyId();

        $staff = DB::table('user_property_roles as upr')
            ->join('users as u', 'u.id', '=', 'upr.user_id')
            ->join('roles as r', 'r.id', '=', 'upr.role_id')
            ->where('upr.property_id', $propertyId)
            ->select('u.id', 'u.full_name', 'u.email', 'u.status', 'u.last_login_at', 'r.code as role_code', 'r.name as role_name')
            ->orderBy('u.full_name')
            ->get();

        return $this->ok($staff, 'Property staff retrieved.', 200, $request);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'string', 'min:10'],
            'role_code' => ['required', 'string', 'exists:roles,code'],
        ]);

        $property = $this->context->property();
        $role = DB::table('roles')->where('code', $validated['role_code'])->first();
        $userId = (string) Str::uuid();

        DB::transaction(function () use ($userId, $validated, $property, $role, $request): void {
            User::create([
                'id' => $userId,
                'organization_id' => $property->organization_id,
                'full_name' => $validated['full_name'],
                'email' => strtolower($validated['email']),
                'password' => Hash::make($validated['password']),
                'status' => 'active',
            ]);

            DB::table('user_property_roles')->insert([
                'id' => (string) Str::uuid(),
                'user_id' => $userId,
                'property_id' => $property->id,
                'role_id' => $role->id,
                'assigned_by' => $request->user()->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->audit->record(
            organizationId: $property->organization_id,
            propertyId: $property->id,
            actorUserId: $request->user()->id,
            actorRole: $this->context->roleCode(),
            eventCode: 'staff.created',
            entityType: 'user',
            entityId: $userId,
            afterState: ['email' => strtolower($validated['email']), 'role_code' => $validated['role_code']],
        );

        return $this->ok(['id' => $userId, 'email' => strtolower($validated['email']), 'role_code' => $validated['role_code']], 'Staff account created.', 201, $request);
    }

    /**
     * Immediate session & token revocation on staff deactivation (BR-058 / TC-055).
     */
    public function deactivate(Request $request, string $id): JsonResponse
    {
        $property = $this->context->property();
        $belongs = DB::table('user_property_roles')
            ->where('user_id', $id)
            ->where('property_id', $property->id)
            ->exists();

        if (! $belongs) {
            return $this->fail('RESOURCE_NOT_FOUND', 'Staff member not found in active property.', 404, [], $request);
        }

        if ($id === $request->user()->id) {
            return $this->fail('SELF_DEACTIVATION_BLOCKED', 'You cannot deactivate your own active account.', 422, [], $request);
        }

        $target = User::findOrFail($id);
        DB::transaction(function () use ($target): void {
            $target->forceFill(['status' => 'inactive', 'deactivated_at' => now()])->save();
            $target->tokens()->delete();
        });

        $this->audit->record(
            organizationId: $property->organization_id,
            propertyId: $property->id,
            actorUserId: $request->user()->id,
            actorRole: $this->context->roleCode(),
            eventCode: 'security.staff_deactivated',
            entityType: 'user',
            entityId: $target->id,
            beforeState: ['status' => 'active'],
            afterState: ['status' => 'inactive', 'tokens_revoked' => true],
            reason: (string) $request->input('reason', 'Deactivated by administrator'),
        );

        return $this->ok(['id' => $target->id, 'status' => 'inactive'], 'Staff deactivated and all tokens revoked immediately.', 200, $request);
    }

    public function roles(Request $request): JsonResponse
    {
        $roles = DB::table('roles')->orderBy('code')->get()->map(function ($role) {
            $perms = DB::table('role_permissions as rp')
                ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
                ->where('rp.role_id', $role->id)
                ->pluck('p.code')
                ->all();
            return array_merge((array) $role, ['permissions' => $perms]);
        });

        return $this->ok($roles, 'Roles and permissions loaded.', 200, $request);
    }

    /**
     * Immediate RBAC re-evaluation on permission update (BR-059 / TC-057).
     */
    public function updateRolePermissions(Request $request, string $roleId): JsonResponse
    {
        $validated = $request->validate([
            'permissions' => ['required', 'array'],
            'permissions.*' => ['string', 'exists:permissions,code'],
        ]);

        $role = DB::table('roles')->where('id', $roleId)->first();
        if (! $role) {
            return $this->fail('RESOURCE_NOT_FOUND', 'Role not found.', 404, [], $request);
        }

        $before = DB::table('role_permissions as rp')
            ->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('rp.role_id', $roleId)
            ->pluck('p.code')
            ->all();

        $permIds = DB::table('permissions')->whereIn('code', $validated['permissions'])->pluck('id')->all();

        DB::transaction(function () use ($roleId, $permIds): void {
            DB::table('role_permissions')->where('role_id', $roleId)->delete();
            foreach ($permIds as $pid) {
                DB::table('role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $pid]);
            }
        });

        $this->rbac->flushRolePermissionCache($roleId);

        $property = $this->context->property();
        $this->audit->record(
            organizationId: $property->organization_id,
            propertyId: $property->id,
            actorUserId: $request->user()->id,
            actorRole: $this->context->roleCode(),
            eventCode: 'security.rbac_updated',
            entityType: 'role',
            entityId: $roleId,
            beforeState: ['permissions' => $before],
            afterState: ['permissions' => $validated['permissions']],
        );

        return $this->ok(['role_id' => $roleId, 'permissions' => $validated['permissions']], 'Role permissions updated and cache flushed.', 200, $request);
    }
}
