<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeadersMiddleware
{
    /**
     * Attach OWASP-recommended HTTP security headers to every outgoing response:
     * CSP, clickjacking protection, HSTS (HTTPS only), MIME sniffing & Permissions-Policy.
     */
    public function handle(Request $request, Closure $next)
    {
        /** @var Response $response */
        $response = $next($request);

        $headers = $response->headers;
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', (string) config('security.headers.permissions_policy'));
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $headers->remove('X-Powered-By');

        if ($request->isSecure() && ($hsts = (string) config('security.headers.hsts')) !== '') {
            $headers->set('Strict-Transport-Security', $hsts);
        }

        if (!$headers->has('Content-Security-Policy')) {
            $headerName = config('security.headers.csp_report_only')
                ? 'Content-Security-Policy-Report-Only'
                : 'Content-Security-Policy';
            $headers->set($headerName, $this->isHtml($response) ? $this->htmlPolicy() : $this->apiPolicy());
        }

        return $response;
    }

    private function isHtml(Response $response): bool
    {
        return str_contains(strtolower((string) $response->headers->get('Content-Type', 'text/html')), 'text/html');
    }

    /**
     * JSON / file responses never render markup: lock everything down.
     */
    private function apiPolicy(): string
    {
        return "default-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'";
    }

    /**
     * Blade + Alpine.js portal & public website policy.
     * Alpine's standard build evaluates x-data expressions, which requires 'unsafe-eval'.
     */
    private function htmlPolicy(): string
    {
        $override = trim((string) config('security.headers.csp'));
        if ($override !== '') {
            return $override;
        }

        $mediaHosts = array_values(array_filter(array_unique(array_map(
            fn ($url) => $this->origin($url),
            [config('filesystems.disks.r2.url'), config('filesystems.disks.r2.endpoint')]
        ))));

        $devHosts = [];
        $hotFile = public_path('hot');
        if (is_file($hotFile)) {
            $viteOrigin = $this->origin(trim((string) @file_get_contents($hotFile)));
            if ($viteOrigin) {
                $devHosts = [$viteOrigin, preg_replace('#^http#', 'ws', $viteOrigin)];
            }
        }

        $frameHosts = (array) config('security.headers.frame_src', []);
        $join = fn (array $base, array ...$extra) => implode(' ', array_unique(array_merge($base, ...$extra)));

        return implode('; ', [
            "default-src 'self'",
            'script-src ' . $join(["'self'", "'unsafe-eval'"], $devHosts),
            'style-src ' . $join(["'self'", "'unsafe-inline'", 'https://fonts.googleapis.com'], $devHosts),
            'font-src ' . $join(["'self'", 'data:', 'https://fonts.gstatic.com'], $devHosts),
            'img-src ' . $join(["'self'", 'data:', 'blob:', 'https:']),
            'media-src ' . $join(["'self'", 'blob:', 'https:']),
            'connect-src ' . $join(["'self'"], $mediaHosts, $devHosts),
            'frame-src ' . $join(["'self'"], $frameHosts),
            "frame-ancestors 'none'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
        ]);
    }

    private function origin(?string $url): ?string
    {
        if (!is_string($url) || $url === '' || str_contains($url, '<')) {
            return null;
        }

        $parts = parse_url($url);
        if (empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }

        return $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }
}
