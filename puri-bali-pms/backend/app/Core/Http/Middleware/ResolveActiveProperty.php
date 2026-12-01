<?php

namespace App\Core\Http\Middleware;

use App\Core\Audit\AuditLogger;
use App\Core\Context\PropertyContext;
use App\Core\Responses\ApiResponse;
use App\Modules\Identity\Services\RbacService;
use App\Modules\Property\Models\Property;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces strict backend property isolation (BR-060 / A-012) and active staff status (BR-058).
 */
class ResolveActiveProperty
{
    public function __construct(
        private readonly PropertyContext $context,
        private readonly RbacService $rbac,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return ApiResponse::error('UNAUTHENTICATED', 'Authentication required.', 401, [], $request);
        }

        if ($user->status !== 'active') {
            $user->tokens()->delete();
            return ApiResponse::error('ACCOUNT_INACTIVE', 'Your staff account is inactive or suspended.', 401, [], $request);
        }

        $requestedPropertyId = $request->header('X-Property-ID');
        $assignments = $this->rbac->getUserPropertyAssignments($user->id);

        if (empty($assignments)) {
            return ApiResponse::error('NO_PROPERTY_ACCESS', 'User has no assigned properties.', 403, [], $request);
        }

        if ($requestedPropertyId) {
            $matched = collect($assignments)->firstWhere('property_id', $requestedPropertyId);
            if (! $matched) {
                $this->audit->record(
                    organizationId: $user->organization_id,
                    propertyId: null,
                    actorUserId: $user->id,
                    actorRole: null,
                    eventCode: 'security.cross_property_denied',
                    entityType: 'property',
                    entityId: $requestedPropertyId,
                    reason: 'Attempted access to unassigned property via X-Property-ID header',
                );

                return ApiResponse::error(
                    'PROPERTY_ACCESS_DENIED',
                    'You are not authorized to access the requested property.',
                    403,
                    [],
                    $request
                );
            }
        } else {
            $matched = $assignments[0];
        }

        $property = Property::find($matched['property_id']);
        if (! $property) {
            return ApiResponse::error('PROPERTY_NOT_FOUND', 'Active property not found.', 404, [], $request);
        }

        $permissions = $this->rbac->getPermissionsForRole($matched['role_id'], $matched['role_code']);
        $this->context->set($property, $matched['role_code'], $permissions);

        return $next($request);
    }
}
