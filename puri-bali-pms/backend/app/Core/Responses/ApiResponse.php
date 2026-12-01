<?php

namespace App\Core\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ApiResponse
{
    public static function success(
        mixed $data = null,
        string $message = 'OK',
        int $status = 200,
        ?Request $request = null,
        array $extraMeta = []
    ): JsonResponse {
        $req = $request ?? request();

        return response()->json([
            'status' => 'ok',
            'message' => $message,
            'data' => $data,
            'meta' => array_merge([
                'correlation_id' => $req?->attributes->get('correlation_id'),
                'timestamp' => now()->toIso8601String(),
                'api_version' => 'v1',
            ], $extraMeta),
        ], $status);
    }

    public static function error(
        string $code,
        string $message,
        int $status = 400,
        array $details = [],
        ?Request $request = null
    ): JsonResponse {
        $req = $request ?? request();

        return response()->json([
            'status' => 'error',
            'error' => [
                'code' => $code,
                'message' => $message,
                'correlation_id' => $req?->attributes->get('correlation_id'),
                'details' => (object) $details,
            ],
            'meta' => [
                'timestamp' => now()->toIso8601String(),
                'api_version' => 'v1',
            ],
        ], $status);
    }
}
