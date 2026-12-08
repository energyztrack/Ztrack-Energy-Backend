<?php

namespace App\Services\Telemetry;

class RequestTelemetryContext
{
    public readonly string $traceId;
    public readonly string $spanId;
    public readonly ?string $parentSpanId;
    public readonly int $startedAtNs;

    public int $queryCount = 0;
    public float $totalDbMs = 0.0;

    /** @var array<int, array{sql: string, time_ms: float}> */
    public array $slowQueries = [];

    public function __construct(?string $traceparentHeader = null)
    {
        $parsedTraceId = null;
        $parsedParentSpanId = null;

        if ($traceparentHeader && preg_match('/^00-([a-f0-9]{32})-([a-f0-9]{16})-[a-f0-9]{2}$/i', trim($traceparentHeader), $m)) {
            $parsedTraceId = strtolower($m[1]);
            $parsedParentSpanId = strtolower($m[2]);
        }

        $this->traceId = $parsedTraceId ?: bin2hex(random_bytes(16));
        $this->spanId = bin2hex(random_bytes(8));
        $this->parentSpanId = $parsedParentSpanId;
        $this->startedAtNs = hrtime(true);
    }

    public function recordQuery(string $sql, float $timeMs, int $slowThresholdMs): void
    {
        $this->queryCount++;
        $this->totalDbMs += $timeMs;

        if ($timeMs >= $slowThresholdMs && count($this->slowQueries) < 25) {
            $normalized = preg_replace('/\s+/', ' ', trim($sql));
            $this->slowQueries[] = [
                'sql' => mb_substr((string) $normalized, 0, 260),
                'time_ms' => round($timeMs, 2),
            ];
        }
    }

    public function elapsedMs(): float
    {
        return round((hrtime(true) - $this->startedAtNs) / 1_000_000, 2);
    }
}
