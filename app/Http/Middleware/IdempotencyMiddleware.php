<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Idempotent retries for flaky rooftop 4G: when a client sends `X-Idempotency-Key`, the first
 * completed response is cached (Redis, 24h) and replayed verbatim for any retry with the same key,
 * so a retried POST never creates duplicate records or double-deducts stock.
 * - Concurrent duplicate while the original is still running => 409.
 * - Same key re-used with a different payload => 422.
 * - Requests without the header behave exactly as before (backward compatible).
 */
class IdempotencyMiddleware
{
    public const HEADER = 'X-Idempotency-Key';

    public function handle(Request $request, Closure $next): Response
    {
        $key = trim((string) $request->header(self::HEADER, ''));
        if ($key === '' || $request->isMethodSafe()) {
            return $next($request);
        }

        if (!preg_match('/^[A-Za-z0-9_\-:.]{8,128}$/', $key)) {
            return $this->error('Invalid X-Idempotency-Key (8-128 chars: letters, digits, - _ : .).', 422);
        }

        $scope = $request->user()?->getAuthIdentifier() ?? 'ip:' . $request->ip();
        $cacheKey = 'idempotency:' . sha1($scope . '|' . $request->method() . '|' . $request->path() . '|' . $key);
        $fingerprint = $this->fingerprint($request);

        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $this->replay($cached, $fingerprint);
        }

        $lock = Cache::lock($cacheKey . ':lock', (int) config('security.idempotency.lock_seconds', 120));
        if (!$lock->get()) {
            return $this->error('A request with this idempotency key is already being processed. Retry shortly.', 409);
        }

        try {
            // Re-check after acquiring the lock (the original may have just finished)
            $cached = Cache::get($cacheKey);
            if (is_array($cached)) {
                return $this->replay($cached, $fingerprint);
            }

            /** @var Response $response */
            $response = $next($request);

            $status = $response->getStatusCode();
            $replayable = $status < 500 && !in_array($status, [401, 409, 419, 429], true)
                && !$response instanceof \Symfony\Component\HttpFoundation\StreamedResponse
                && !$response instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse;

            if ($replayable) {
                Cache::put($cacheKey, [
                    'fingerprint' => $fingerprint,
                    'status' => $status,
                    'headers' => Arr::only($response->headers->all(), ['content-type', 'location']),
                    'body' => $response->getContent(),
                ], (int) config('security.idempotency.ttl_seconds', 86400));
            }

            $response->headers->set('Idempotency-Key', $key);

            return $response;
        } finally {
            $lock->release();
        }
    }

    private function replay(array $cached, string $fingerprint): Response
    {
        if (!hash_equals((string) $cached['fingerprint'], $fingerprint)) {
            return $this->error('This X-Idempotency-Key was already used with a different request payload.', 422);
        }

        $response = response((string) $cached['body'], (int) $cached['status']);
        foreach ((array) $cached['headers'] as $name => $values) {
            $response->headers->set($name, $values);
        }
        $response->headers->set('Idempotent-Replayed', 'true');

        return $response;
    }

    private function fingerprint(Request $request): string
    {
        $files = array_map(
            fn ($file) => $file instanceof UploadedFile ? [$file->getClientOriginalName(), $file->getSize()] : null,
            Arr::dot($request->allFiles())
        );
        $payload = $request->except(array_keys(Arr::dot($request->allFiles())));
        ksort($payload);

        return sha1(json_encode([$payload, $files]));
    }

    private function error(string $message, int $status): Response
    {
        return response()->json([
            'status' => false,
            'success' => false,
            'message' => $message,
            'data' => null,
        ], $status);
    }
}
