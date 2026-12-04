<?php

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie', 'storage/*', 'downloads/*', 'media-fallback/*'],
    'allowed_methods' => ['*'],
    'allowed_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGINS', '*'))))),
    'allowed_origins_patterns' => [
        '#^https?://(localhost|127\.0\.0\.1|10\.0\.2\.2)(:\d+)?$#',
        '#^https://([a-z0-9-]+\.)?ztrackenergy\.com$#',
    ],
    'allowed_headers' => ['*'],
    'exposed_headers' => ['Content-Disposition', 'Content-Type', 'Content-Length'],
    'max_age' => 3600,
    'supports_credentials' => filter_var(env('CORS_ALLOW_CREDENTIALS', false), FILTER_VALIDATE_BOOLEAN),
];
