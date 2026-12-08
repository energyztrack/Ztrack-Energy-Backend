<?php

return [
    'enabled' => env('OTEL_TRACING_ENABLED', true),
    'service_name' => env('OTEL_SERVICE_NAME', 'ztrack-energy-api'),
    'always_sample' => filter_var(env('OTEL_ALWAYS_SAMPLE', false), FILTER_VALIDATE_BOOLEAN),
    'slow_request_threshold_ms' => (int) env('TELEMETRY_SLOW_REQUEST_MS', 300),
    'slow_query_threshold_ms' => (int) env('TELEMETRY_SLOW_QUERY_MS', 100),
    'otlp_endpoint' => env('OTEL_EXPORTER_OTLP_ENDPOINT', 'http://127.0.0.1:4318/v1/traces'),
];
