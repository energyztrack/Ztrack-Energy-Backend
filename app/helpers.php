<?php

use App\Models\FeatureFlag;

if (!function_exists('feature')) {
    /**
     * Runtime feature flag lookup: feature('wiring_video_upload').
     */
    function feature(string $key, ?bool $default = null): bool
    {
        return FeatureFlag::isEnabled($key, $default);
    }
}
