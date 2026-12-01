<?php

namespace App\Core\Http\Middleware;

use App\Core\Context\PropertyContext;
use App\Core\Responses\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequirePermission
{
    public function __construct(private readonly PropertyContext $context) {}

    public function handle(Request $request, Closure $next, string $permission): Response
    {
        if (! $this->context->hasPermission($permission)) {
            return ApiResponse::error(
                code: 'FORBIDDEN',
                message: "Missing required permission: {$permission}",
                status: 403,
                request: $request,
            );
        }

        return $next($request);
    }
}
