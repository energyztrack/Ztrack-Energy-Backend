<?php

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie', 'storage/*', 'downloads/*', 'media-fallback/*'],
    'allowed_methods' => ['*'],
    'allowed_origins' => array_filter(explode(',', env('CORS_ALLOWED_ORIGINS', '*'))),
    'allowed_origins_patterns' => ['#^https?://(localhost|127\.0\.0\.1)(:\d+)?$#'],
    'allowed_headers' => ['*'],
    'exposed_headers' => ['Content-Disposition', 'Content-Type', 'Content-Length'],
    'max_age' => 3600,
    'supports_credentials' => env('CORS_ALLOW_CREDENTIALS', false),
];
