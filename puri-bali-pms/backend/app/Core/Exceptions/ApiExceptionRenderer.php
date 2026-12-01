<?php

namespace App\Core\Exceptions;

use App\Core\Responses\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

final class ApiExceptionRenderer
{
    public static function render(Throwable $e, Request $request): JsonResponse
    {
        if ($e instanceof ValidationException) {
            return ApiResponse::error(
                code: 'VALIDATION_ERROR',
                message: 'The submitted data failed validation.',
                status: 422,
                details: ['fields' => $e->errors()],
                request: $request,
            );
        }

        if ($e instanceof AuthenticationException) {
            return ApiResponse::error(
                code: 'UNAUTHENTICATED',
                message: 'Authentication is required to access this resource.',
                status: 401,
                request: $request,
            );
        }

        if ($e instanceof AuthorizationException) {
            return ApiResponse::error(
                code: 'FORBIDDEN',
                message: 'You do not have permission to perform this action.',
                status: 403,
                request: $request,
            );
        }

        if ($e instanceof NotFoundHttpException) {
            return ApiResponse::error(
                code: 'RESOURCE_NOT_FOUND',
                message: 'The requested endpoint or resource was not found.',
                status: 404,
                request: $request,
            );
        }

        if ($e instanceof HttpExceptionInterface) {
            return ApiResponse::error(
                code: 'HTTP_ERROR',
                message: $e->getMessage() ?: 'Request could not be processed.',
                status: $e->getStatusCode(),
                request: $request,
            );
        }

        if ($e instanceof QueryException) {
            Log::error('Database query exception encountered', [
                'correlation_id' => $request->attributes->get('correlation_id'),
                'sql_state' => $e->errorInfo[0] ?? null,
                'path' => $request->path(),
            ]);

            return ApiResponse::error(
                code: 'DATABASE_ERROR',
                message: 'A database error occurred while processing the request.',
                status: 500,
                request: $request,
            );
        }

        Log::error('Unhandled API exception', [
            'correlation_id' => $request->attributes->get('correlation_id'),
            'exception' => get_class($e),
            'message' => $e->getMessage(),
            'path' => $request->path(),
        ]);

        return ApiResponse::error(
            code: 'INTERNAL_SERVER_ERROR',
            message: config('app.debug') ? $e->getMessage() : 'An unexpected server error occurred.',
            status: 500,
            request: $request,
        );
    }
}
