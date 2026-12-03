<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Bus\DispatchesJobs;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;

class Controller extends BaseController
{
    use AuthorizesRequests, DispatchesJobs, ValidatesRequests;

    /**
     * Clamp requested per_page between 1 and $max (default 25, max 100).
     */
    protected function resolvePerPage(Request $request, int $default = 25, int $max = 100): int
    {
        $requested = $request->integer('per_page', $default);

        if ($requested < 1) {
            return $default;
        }

        return min($requested, $max);
    }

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
