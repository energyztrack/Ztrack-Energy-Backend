<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;

/**
 * SSRF guard for user-supplied external links (e.g. `whatsapp_location_link`).
 * Rejects non-http(s) schemes, credentials in URLs, localhost/internal hostnames and any
 * literal or integer/hex-encoded IP inside private, loopback, link-local (169.254.0.0/16 cloud
 * metadata) or reserved ranges. Scheme-less links ("maps.google.com/?q=...") are accepted.
 */
class SafeExternalUrl implements Rule
{
    private const BLOCKED_HOST_SUFFIXES = ['.local', '.localhost', '.internal', '.intranet', '.lan', '.home', '.corp'];

    private string $reason = 'must be a public http(s) link.';

    public function passes($attribute, $value): bool
    {
        if ($value === null || $value === '') {
            return true;
        }

        if (!is_string($value)) {
            return false;
        }

        return self::isSafe($value, $this->reason);
    }

    public function message(): string
    {
        return 'The :attribute ' . $this->reason;
    }

    public static function isSafe(string $value, ?string &$reason = null): bool
    {
        $candidate = trim($value);
        if (preg_match('/[\s\x00-\x1F\x7F\\\\]/', $candidate)) {
            $reason = 'must not contain whitespace, control characters or backslashes.';

            return false;
        }

        if (!preg_match('#^[a-z][a-z0-9+.-]*://#i', $candidate)) {
            if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $candidate) && !preg_match('#^[^/:]+:\d+#', $candidate)) {
                $reason = 'must use http or https.';

                return false;
            }
            $candidate = 'https://' . ltrim($candidate, '/');
        }

        $parts = parse_url($candidate);
        if ($parts === false || empty($parts['host'])) {
            $reason = 'must be a valid http(s) URL.';

            return false;
        }

        if (!in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            $reason = 'must use http or https.';

            return false;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            $reason = 'must not embed credentials.';

            return false;
        }

        $host = strtolower(rtrim(trim($parts['host'], '[]'), '.'));
        if ($host === 'localhost' || $host === '' || !str_contains($host, '.') && !filter_var($host, FILTER_VALIDATE_IP)) {
            if (!self::decodeNumericHost($host)) {
                $reason = 'must point to a public internet host.';

                return false;
            }
        }

        foreach (self::BLOCKED_HOST_SUFFIXES as $suffix) {
            if (str_ends_with($host, $suffix)) {
                $reason = 'must point to a public internet host.';

                return false;
            }
        }

        $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : self::decodeNumericHost($host);
        if ($ip !== null && !self::isPublicIp($ip)) {
            $reason = 'must not point to a private, loopback, link-local or reserved IP address.';

            return false;
        }

        return true;
    }

    public static function isPublicIp(string $ip): bool
    {
        // IPv4-mapped IPv6 (::ffff:127.0.0.1) => validate the embedded IPv4 address
        if (preg_match('/^::ffff:(\d{1,3}(?:\.\d{1,3}){3})$/i', $ip, $m)) {
            $ip = $m[1];
        }

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false
            && !str_starts_with($ip, '0.')
            && !preg_match('/^100\.(6[4-9]|[7-9]\d|1[01]\d|12[0-7])\./', $ip); // CGNAT 100.64.0.0/10
    }

    /**
     * Decode obfuscated IPv4 hosts such as "2130706433", "0x7f000001" or "0177.0.0.1".
     */
    private static function decodeNumericHost(string $host): ?string
    {
        if (preg_match('/^(0x[0-9a-f]+|\d+)$/i', $host)) {
            $int = str_starts_with(strtolower($host), '0x') ? hexdec(substr($host, 2)) : (int) $host;

            return ($int >= 0 && $int <= 0xFFFFFFFF) ? long2ip((int) $int) : null;
        }

        $octets = explode('.', $host);
        if (count($octets) === 4 && preg_match('/^(0x[0-9a-f]+|0[0-7]*|\d+)(\.(0x[0-9a-f]+|0[0-7]*|\d+)){3}$/i', $host)) {
            $decoded = array_map(static function (string $octet): int {
                $lower = strtolower($octet);
                if (str_starts_with($lower, '0x')) {
                    return (int) hexdec(substr($lower, 2));
                }

                return (strlen($octet) > 1 && $octet[0] === '0') ? (int) octdec($octet) : (int) $octet;
            }, $octets);

            if (max($decoded) <= 255) {
                return implode('.', $decoded);
            }
        }

        return null;
    }
}
