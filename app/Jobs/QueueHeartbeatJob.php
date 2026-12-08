<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;

/**
 * Dispatched every minute by the scheduler; a fresh timestamp proves queue workers are alive.
 */
class QueueHeartbeatJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const CACHE_KEY = 'ztrack:queue:heartbeat';

    public int $tries = 1;

    public int $timeout = 10;

    public function handle(): void
    {
        Cache::put(self::CACHE_KEY, now()->timestamp, now()->addMinutes(30));
    }
}
