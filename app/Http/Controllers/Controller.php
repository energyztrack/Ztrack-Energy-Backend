<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Bus\DispatchesJobs;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller as BaseController;

class Controller extends BaseController
{
    use AuthorizesRequests, DispatchesJobs, ValidatesRequests;

    /**
     * Standardized JSON success envelope:
     * { "status": true, "message": "...", "data": { ... }, ...topLevelAliases }
     */
    protected function apiSuccess(array $data = [], string $message = 'OK', int $statusCode = 200): JsonResponse
    {
        return response()->json(array_merge([
            'status' => true,
            'success' => true,
            'message' => $message,
            'data' => $data,
        ], $data), $statusCode);
    }

    /**
     * Standardized JSON error envelope:
     * { "status": false, "message": "...", "data": null }
     */
    protected function apiError(string $message = 'Request failed', int $statusCode = 400, array $extra = []): JsonResponse
    {
        return response()->json(array_merge([
            'status' => false,
            'success' => false,
            'message' => $message,
            'data' => null,
        ], $extra), $statusCode);
    }
}
