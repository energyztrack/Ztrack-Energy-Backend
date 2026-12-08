<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class FeatureFlag extends Model
{
    public const CACHE_KEY = 'ztrack:feature_flags:v1';

    protected $fillable = [
        'key',
        'enabled',
        'description',
        'updated_by_user_id',
    ];

    protected $casts = [
        'enabled' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::CACHE_KEY));
    }

    /**
     * DB override (cached in Redis) => config/features.php default => $default.
     */
    public static function isEnabled(string $key, ?bool $default = null): bool
    {
        try {
            $overrides = Cache::rememberForever(
                self::CACHE_KEY,
                fn () => static::query()->pluck('enabled', 'key')->map(fn ($v) => (bool) $v)->all()
            );
        } catch (\Throwable) {
            $overrides = []; // table not migrated yet / cache offline => fall back to config defaults
        }

        if (array_key_exists($key, $overrides)) {
            return (bool) $overrides[$key];
        }

        return (bool) config("features.flags.{$key}.default", $default ?? false);
    }
}
