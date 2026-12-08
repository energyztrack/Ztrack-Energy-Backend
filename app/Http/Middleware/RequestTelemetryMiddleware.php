<?php

namespace App\Http\Middleware;

use App\Services\Telemetry\RequestTelemetryContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class RequestTelemetryMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!config('telemetry.enabled', true)) {
            return $next($request);
        }

        $ctx = new RequestTelemetryContext($request->header('traceparent'));
        app()->instance(RequestTelemetryContext::class, $ctx);

        /** @var Response $response */
        $response = $next($request);

        $elapsedMs = $ctx->elapsedMs();
        $dbMs = round($ctx->totalDbMs, 2);

        $response->headers->set('X-Trace-Id', $ctx->traceId);
        $response->headers->set('Server-Timing', sprintf(
            'app;dur=%.2f, db;dur=%.2f;desc="%d queries"',
            $elapsedMs,
            $dbMs,
            $ctx->queryCount
        ));

        $slowThreshold = (int) config('telemetry.slow_request_threshold_ms', 300);
        $shouldLog = $elapsedMs >= $slowThreshold
            || count($ctx->slowQueries) > 0
            || (bool) config('telemetry.always_sample', false)
            || $request->headers->has('X-Telemetry-Trace');

        if ($shouldLog) {
            try {
                Log::channel('telemetry')->info('otel.http.span', [
                    'trace_id' => $ctx->traceId,
                    'span_id' => $ctx->spanId,
                    'parent_span_id' => $ctx->parentSpanId,
                    'service' => config('telemetry.service_name', 'ztrack-energy-api'),
                    'method' => $request->getMethod(),
                    'path' => '/' . ltrim($request->path(), '/'),
                    'route_name' => $request->route()?->getName(),
                    'status_code' => $response->getStatusCode(),
                    'duration_ms' => $elapsedMs,
                    'db_query_count' => $ctx->queryCount,
                    'db_duration_ms' => $dbMs,
                    'slow_queries' => $ctx->slowQueries,
                ]);
            } catch (\Throwable) {
                // Telemetry logging must never interrupt HTTP responses
            }
        }

        app()->forgetInstance(RequestTelemetryContext::class);

        return $response;
    }
}
