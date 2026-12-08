<?php

namespace App\Support;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\Str;

/**
 * Zero-dependency OpenAPI 3.0 generator built from the live `/api/v1/*` route table:
 * paths, verbs, path params, bearer security, role/sub_role guards and idempotency headers.
 */
final class OpenApiGenerator
{
    public static function generate(): array
    {
        $paths = [];

        /** @var Route $route */
        foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
            $uri = $route->uri();
            if (!str_starts_with($uri, 'api/v1/')) {
                continue;
            }

            $path = '/' . preg_replace('/\{(\w+)\?\}/', '{$1}', $uri);
            $middleware = $route->gatherMiddleware();
            $isProtected = in_array('auth:sanctum', $middleware, true);
            $guards = array_values(array_filter($middleware, fn ($m) => is_string($m) && preg_match('/^(role|sub_role):/', $m)));
            $segments = explode('/', $uri);
            $tag = Str::headline($segments[2] ?? 'general');
            $action = $route->getActionName();
            $method = Str::afterLast($action, '@');

            foreach (array_diff($route->methods(), ['HEAD']) as $verb) {
                $operation = [
                    'tags' => [$tag],
                    'summary' => $action === 'Closure' ? $path : Str::headline($method),
                    'operationId' => strtolower($verb) . Str::studly(str_replace(['api/v1/', '/', '{', '}', '-'], ['', '_', '', '', '_'], $uri)),
                    'parameters' => self::parameters($route, in_array('idempotent', $middleware, true)),
                    'responses' => self::responses($isProtected),
                ];

                if ($guards !== []) {
                    $operation['description'] = 'Access: ' . implode(', ', $guards);
                }
                if ($isProtected) {
                    $operation['security'] = [['bearerAuth' => []]];
                }
                if (in_array($verb, ['POST', 'PUT', 'PATCH'], true)) {
                    $operation['requestBody'] = [
                        'required' => false,
                        'content' => [
                            'application/json' => ['schema' => ['type' => 'object']],
                            'multipart/form-data' => ['schema' => ['type' => 'object']],
                        ],
                    ];
                }

                $paths[$path][strtolower($verb)] = $operation;
            }
        }

        ksort($paths);

        return [
            'openapi' => '3.0.3',
            'info' => [
                'title' => 'Ztrack Energy Solar Operations API',
                'version' => 'v1',
                'description' => 'Versioned mobile/web API. `/api/*` remains a backward-compatible alias of `/api/v1/*`. '
                    . 'Send `X-Idempotency-Key` on financial/handover mutations; every response carries `X-Request-Id`.',
            ],
            'servers' => [['url' => rtrim((string) config('app.url'), '/')]],
            'components' => [
                'securitySchemes' => [
                    'bearerAuth' => ['type' => 'http', 'scheme' => 'bearer', 'description' => 'Sanctum token (7-day expiry, rotate via POST /api/v1/auth/refresh)'],
                ],
                'schemas' => [
                    'Envelope' => [
                        'type' => 'object',
                        'properties' => [
                            'status' => ['type' => 'boolean'],
                            'success' => ['type' => 'boolean'],
                            'message' => ['type' => 'string'],
                            'data' => ['nullable' => true],
                        ],
                    ],
                ],
            ],
            'paths' => $paths,
        ];
    }

    private static function parameters(Route $route, bool $idempotent): array
    {
        $params = array_map(fn (string $name) => [
            'name' => $name,
            'in' => 'path',
            'required' => true,
            'schema' => ['type' => preg_match('/id$/i', $name) || in_array($name, ['project', 'kycDocument', 'followUp', 'quotation'], true) ? 'integer' : 'string'],
        ], $route->parameterNames());

        if ($idempotent) {
            $params[] = [
                'name' => 'X-Idempotency-Key',
                'in' => 'header',
                'required' => false,
                'description' => 'Client-generated UUID; retries with the same key replay the original response (24h).',
                'schema' => ['type' => 'string', 'minLength' => 8, 'maxLength' => 128],
            ];
        }

        return $params;
    }

    private static function responses(bool $isProtected): array
    {
        $envelope = ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Envelope']]];
        $responses = [
            '200' => ['description' => 'Success', 'content' => $envelope],
            '422' => ['description' => 'Validation failed', 'content' => $envelope],
            '429' => ['description' => 'Rate limited / account locked', 'content' => $envelope],
        ];

        if ($isProtected) {
            $responses['401'] = ['description' => 'Unauthenticated or token expired', 'content' => $envelope];
            $responses['403'] = ['description' => 'Forbidden (role or row-level ownership)', 'content' => $envelope];
            $responses['404'] = ['description' => 'Not found', 'content' => $envelope];
        }

        return $responses;
    }
}
