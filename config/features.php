<?php

/*
|--------------------------------------------------------------------------
| Feature Flags (defaults) — overridable at runtime by super_admin via
| PUT /api/super-admin/feature-flags/{key} (stored in `feature_flags`, cached in Redis).
|--------------------------------------------------------------------------
*/

return [
    'flags' => [
        'wiring_video_upload' => [
            'default' => (bool) env('FEATURE_WIRING_VIDEO_UPLOAD', true),
            'description' => 'Installer 60-second wiring video upload + documentation forward gate.',
        ],
        'two_factor_admin' => [
            'default' => (bool) env('FEATURE_TWO_FACTOR_ADMIN', true),
            'description' => 'Enforce TOTP 2FA at login for super_admin/admin accounts that enrolled.',
        ],
    ],
];
