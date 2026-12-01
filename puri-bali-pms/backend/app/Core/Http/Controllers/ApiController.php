<?php

namespace App\Core\Http\Controllers;

use App\Core\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

abstract class ApiController
{
    protected function ok(mixed $data = null, string $message = 'OK', int $status = 200, ?Request $request = null): JsonResponse
    {
        return ApiResponse::success($data, $message, $status, $request);
    }

    protected function fail(string $code, string $message, int $status = 400, array $details = [], ?Request $request = null): JsonResponse
    {
        return ApiResponse::error($code, $message, $status, $details, $request);
    }
}
