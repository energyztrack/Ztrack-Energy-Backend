<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\OpenApiGenerator;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/admin/docs/openapi.json — OpenAPI 3 spec (super_admin/admin only).
 * Import into Swagger Editor, Postman or Insomnia.
 */
class ApiDocsController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json(OpenApiGenerator::generate(), 200, [], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }
}
