<?php

/*
|--------------------------------------------------------------------------
| Ztrack Production Security & Resilience Settings
|--------------------------------------------------------------------------
| Single source of truth for login lockout, 2FA, idempotency, circuit breaker,
| CSP/HSTS headers, upload allow-lists and operational alerting.
*/

return [

    'login' => [
        // 5 failed attempts for the same account => 15-minute lockout
        'max_attempts' => (int) env('LOGIN_MAX_ATTEMPTS', 5),
        'lockout_seconds' => (int) env('LOGIN_LOCKOUT_SECONDS', 900),
    ],

    'two_factor' => [
        'issuer' => env('TWO_FACTOR_ISSUER', 'Ztrack Energy'),
        'roles' => ['super_admin', 'admin'],
        'window' => 1, // +/- 30s clock drift tolerance
    ],

    'password_reset' => [
        'token_ttl_minutes' => (int) env('PASSWORD_RESET_TOKEN_TTL', 60),
        'otp_max_attempts' => 5,
    ],

    'idempotency' => [
        'ttl_seconds' => (int) env('IDEMPOTENCY_TTL_SECONDS', 86400),
        'lock_seconds' => 120,
    ],

    'circuit_breaker' => [
        'failure_threshold' => (int) env('CIRCUIT_BREAKER_FAILURES', 5),
        'cooldown_seconds' => (int) env('CIRCUIT_BREAKER_COOLDOWN', 60),
        'window_seconds' => 120,
    ],

    'headers' => [
        'hsts' => env('SECURITY_HSTS', 'max-age=31536000; includeSubDomains'),
        'csp_report_only' => (bool) env('CSP_REPORT_ONLY', false),
        // Full override for the HTML CSP (leave empty to use the generated policy)
        'csp' => env('SECURITY_CSP', ''),
        'permissions_policy' => 'microphone=(), camera=(self), geolocation=(self), payment=(), usb=(), interest-cohort=()',
        // Third-party frame/img hosts used by the public website (Google Maps embed on /contact)
        'frame_src' => ['https://maps.google.com', 'https://www.google.com'],
    ],

    'uploads' => [
        // Real (byte-sniffed) MIME => canonical stored extension
        'allowed_mimes' => [
            'image/jpeg' => 'jpg',
            'image/jpg' => 'jpg',
            'image/pjpeg' => 'jpg',
            'image/png' => 'png',
            'image/x-png' => 'png',
            'image/webp' => 'webp',
            'application/pdf' => 'pdf',
            'application/x-pdf' => 'pdf',
            'video/mp4' => 'mp4',
            'application/mp4' => 'mp4',
            'video/x-m4v' => 'mp4',
            'video/quicktime' => 'mov',
        ],
        'blocked_extensions' => [
            'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'pht', 'phps',
            'cgi', 'pl', 'py', 'rb', 'sh', 'bash', 'bat', 'cmd', 'com', 'exe', 'dll', 'msi',
            'js', 'mjs', 'jsp', 'asp', 'aspx', 'html', 'htm', 'xhtml', 'svg', 'svgz', 'xml',
            'htaccess', 'ini', 'env', 'jar', 'war', 'vbs', 'ps1', 'scr',
        ],
    ],

    'alerts' => [
        'slack_webhook_url' => env('ALERT_SLACK_WEBHOOK_URL', env('LOG_SLACK_WEBHOOK_URL')),
        'telegram_bot_token' => env('ALERT_TELEGRAM_BOT_TOKEN'),
        'telegram_chat_id' => env('ALERT_TELEGRAM_CHAT_ID'),
        'email_to' => env('ALERT_EMAIL'),
        'dedupe_seconds' => (int) env('ALERT_DEDUPE_SECONDS', 300),
    ],

    'health' => [
        'queue_heartbeat_max_age_seconds' => (int) env('HEALTH_QUEUE_MAX_AGE', 300),
        'r2_cache_seconds' => 60,
    ],
];
