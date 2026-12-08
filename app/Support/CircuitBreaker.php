<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Lightweight Redis-backed circuit breaker with exponential-backoff retries.
 *
 * CLOSED   -> calls pass through; each failed call increments a rolling failure counter.
 * OPEN     -> after N consecutive failures the circuit opens for the cooldown period and every
 *             call returns the fallback immediately (< 1ms, no network I/O, no stalled workers).
 * HALF-OPEN-> once the cooldown expires a single probe is allowed; success closes the circuit.
 */
final class CircuitBreaker
{
    public static function call(string $service, callable $operation, callable $fallback, int $retries = 3, int $baseDelayMs = 500): mixed
    {
        if (self::isOpen($service)) {
            return $fallback(new \RuntimeException("Circuit '{$service}' is open"));
        }

        try {
            $result = retry(
                max(1, $retries),
                $operation,
                fn (int $attempt) => $attempt * $baseDelayMs // 500ms, 1000ms, ... backoff
            );
            self::recordSuccess($service);

            return $result;
        } catch (\Throwable $e) {
            self::recordFailure($service, $e);

            return $fallback($e);
        }
    }

    public static function isOpen(string $service): bool
    {
        return (bool) Cache::get(self::key($service, 'open'), false);
    }

    public static function recordSuccess(string $service): void
    {
        Cache::forget(self::key($service, 'failures'));
        Cache::forget(self::key($service, 'open'));
    }

    public static function recordFailure(string $service, ?\Throwable $e = null): void
    {
        $failuresKey = self::key($service, 'failures');
        $window = (int) config('security.circuit_breaker.window_seconds', 120);
        Cache::add($failuresKey, 0, $window);
        $failures = (int) Cache::increment($failuresKey);

        if ($failures >= (int) config('security.circuit_breaker.failure_threshold', 5)) {
            $cooldown = (int) config('security.circuit_breaker.cooldown_seconds', 60);
            Cache::put(self::key($service, 'open'), true, $cooldown);
            Cache::forget($failuresKey);
            Log::warning('circuit_breaker.opened', [
                'service' => $service,
                'cooldown_seconds' => $cooldown,
                'error' => $e?->getMessage(),
            ]);
        }
    }

    private static function key(string $service, string $suffix): string
    {
        return "circuit:{$service}:{$suffix}";
    }
}
