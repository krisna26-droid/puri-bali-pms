<?php

namespace App\Modules\Identity\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Context\PropertyContext;
use App\Core\Http\Controllers\ApiController;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\RbacService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends ApiController
{
    public function __construct(
        private readonly RbacService $rbac,
        private readonly AuditLogger $audit,
        private readonly PropertyContext $context,
    ) {}

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', strtolower($validated['email']))->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return $this->fail('INVALID_CREDENTIALS', 'Invalid email or password.', 401, [], $request);
        }

        if ($user->status !== 'active') {
            return $this->fail('ACCOUNT_INACTIVE', 'Account is inactive or suspended.', 403, [], $request);
        }

        $user->forceFill(['last_login_at' => now()])->save();
        $token = $user->createToken('pms-web')->plainTextToken;
        $assignments = $this->rbac->getUserPropertyAssignments($user->id);

        $this->audit->record(
            organizationId: $user->organization_id,
            propertyId: $assignments[0]['property_id'] ?? null,
            actorUserId: $user->id,
            actorRole: $assignments[0]['role_code'] ?? null,
            eventCode: 'auth.login_success',
            entityType: 'user',
            entityId: $user->id,
        );

        return $this->ok([
            'token' => $token,
            'user' => [
                'id' => $user->id,
                'full_name' => $user->full_name,
                'email' => $user->email,
                'status' => $user->status,
            ],
            'properties' => $assignments,
            'active_property_id' => $assignments[0]['property_id'] ?? null,
        ], 'Authenticated successfully.', 200, $request);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $user?->currentAccessToken()?->delete();

        return $this->ok(null, 'Logged out successfully.', 200, $request);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $assignments = $this->rbac->getUserPropertyAssignments($user->id);

        return $this->ok([
            'user' => [
                'id' => $user->id,
                'full_name' => $user->full_name,
                'email' => $user->email,
                'status' => $user->status,
            ],
            'active_property' => $this->context->property(),
            'active_role' => $this->context->roleCode(),
            'permissions' => $this->context->permissions(),
            'properties' => $assignments,
        ], 'Session context loaded.', 200, $request);
    }
}
