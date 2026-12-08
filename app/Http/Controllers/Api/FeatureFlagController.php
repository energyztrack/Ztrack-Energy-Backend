<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FeatureFlag;
use App\Services\AuditLogService;
use Illuminate\Http\Request;

/**
 * Super Admin runtime feature toggles (DB-persisted, Redis-cached).
 */
class FeatureFlagController extends Controller
{
    public function index()
    {
        $stored = FeatureFlag::query()->get()->keyBy('key');
        $flags = collect((array) config('features.flags', []))->map(fn (array $meta, string $key) => [
            'key' => $key,
            'enabled' => feature($key),
            'default' => (bool) ($meta['default'] ?? false),
            'description' => $stored[$key]->description ?? $meta['description'] ?? null,
            'overridden' => $stored->has($key),
            'updated_at' => $stored[$key]->updated_at ?? null,
        ])->values();

        return $this->apiSuccess(['feature_flags' => $flags], 'Feature flags fetched.');
    }

    public function update(Request $request, string $key)
    {
        abort_unless(array_key_exists($key, (array) config('features.flags', [])), 404, 'Unknown feature flag.');

        $validated = $request->validate([
            'enabled' => 'required|boolean',
        ]);

        $flag = FeatureFlag::updateOrCreate(['key' => $key], [
            'enabled' => (bool) $validated['enabled'],
            'description' => config("features.flags.{$key}.description"),
            'updated_by_user_id' => $request->user()->id,
        ]);

        AuditLogService::record($request->user(), 'FEATURE_FLAG_UPDATED', 'feature_flags', $flag->id, [
            'key' => $key,
            'enabled' => $flag->enabled,
        ]);

        return $this->apiSuccess([
            'feature_flag' => ['key' => $key, 'enabled' => $flag->enabled],
        ], "Feature '{$key}' " . ($flag->enabled ? 'enabled' : 'disabled') . '.');
    }
}
