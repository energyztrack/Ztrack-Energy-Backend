<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\QueueHeartbeatJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;

/**
 * GET /api/health — deep readiness probe for UptimeRobot / BetterStack.
 * 200 when every configured dependency is healthy, 503 "degraded" otherwise.
 * Components not configured in this environment report "skipped" (never fail the probe).
 */
class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $checks = [
            'database' => $this->check(fn () => DB::select('select 1') !== null),
            'redis' => $this->usesRedis() ? $this->check(fn () => (bool) Redis::connection()->ping()) : 'skipped',
            'queue' => $this->queueStatus(),
            'r2' => $this->r2Status(),
        ];

        $healthy = !in_array('fail', $checks, true);

        return response()->json([
            'status' => $healthy,
            'success' => $healthy,
            'message' => $healthy ? 'Ztrack Solar API healthy' : 'Ztrack Solar API degraded',
            'data' => [
                'service' => 'ztrack-solar-api',
                'health' => $healthy ? 'ok' : 'degraded',
                'checks' => $checks,
                'timestamp' => now()->toIso8601String(),
            ],
        ], $healthy ? 200 : 503)->header('Cache-Control', 'no-store');
    }

    private function check(callable $probe): string
    {
        try {
            return $probe() ? 'ok' : 'fail';
        } catch (\Throwable) {
            return 'fail';
        }
    }

    private function usesRedis(): bool
    {
        return in_array('redis', [
            config('cache.default'),
            config('queue.default'),
            config('session.driver'),
        ], true);
    }

    /**
     * Workers refresh `ztrack:queue:heartbeat` every minute via the scheduler (QueueHeartbeatJob).
     */
    private function queueStatus(): string
    {
        if (in_array(config('queue.default'), ['sync', 'null'], true)) {
            return 'skipped';
        }

        return $this->check(function () {
            $beat = Cache::get(QueueHeartbeatJob::CACHE_KEY);

            return is_numeric($beat)
                && (now()->timestamp - (int) $beat) <= (int) config('security.health.queue_heartbeat_max_age_seconds', 300);
        });
    }

    private function r2Status(): string
    {
        $r2 = (array) config('filesystems.disks.r2', []);
        $configured = !empty($r2['key']) && !empty($r2['secret']) && !empty($r2['bucket'])
            && !empty($r2['endpoint']) && !str_contains((string) $r2['endpoint'], '<account_id>');

        if (!$configured) {
            return 'skipped';
        }

        // Cached for 60s so aggressive uptime polling never hammers the bucket
        return Cache::remember('ztrack:health:r2', (int) config('security.health.r2_cache_seconds', 60), function () {
            return $this->check(function () {
                Storage::disk('r2')->exists('healthcheck/.probe');

                return true;
            });
        });
    }
}
