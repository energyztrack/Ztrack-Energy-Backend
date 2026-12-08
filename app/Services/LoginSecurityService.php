<?php

namespace App\Services;

use App\Models\User;
use App\Support\Totp;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Account-level brute-force lockout (5 failures => 15 min) and optional TOTP 2FA
 * for super_admin/admin, shared by the API login, installer PIN login and web portal login.
 */
class LoginSecurityService
{
    public function lockoutKey(string $identifier): string
    {
        return 'login-lockout:' . sha1(strtolower(trim($identifier)));
    }

    /**
     * Seconds remaining on an active lockout, or null when the account may attempt a login.
     */
    public function lockedForSeconds(string $identifier): ?int
    {
        $key = $this->lockoutKey($identifier);

        return RateLimiter::tooManyAttempts($key, (int) config('security.login.max_attempts', 5))
            ? max(1, RateLimiter::availableIn($key))
            : null;
    }

    public function recordFailure(string $identifier): void
    {
        RateLimiter::hit($this->lockoutKey($identifier), (int) config('security.login.lockout_seconds', 900));
    }

    public function clear(string $identifier): void
    {
        RateLimiter::clear($this->lockoutKey($identifier));
    }

    public function lockoutMessage(int $seconds): string
    {
        $minutes = (int) ceil($seconds / 60);

        return "Too many failed login attempts. This account is locked for {$minutes} minute" . ($minutes === 1 ? '' : 's') . '.';
    }

    public function requiresTwoFactor(User $user): bool
    {
        return in_array($user->role, (array) config('security.two_factor.roles', []), true)
            && $user->hasTwoFactorEnabled()
            && feature('two_factor_admin');
    }

    /**
     * Verify a TOTP code with single-use replay protection per 30s time-step.
     */
    public function verifyTwoFactorCode(User $user, ?string $code): bool
    {
        if (empty($user->two_factor_secret) || $code === null || trim($code) === '') {
            return false;
        }

        $step = Totp::verify($user->two_factor_secret, $code, (int) config('security.two_factor.window', 1));
        if ($step === null) {
            return false;
        }

        // Cache::add is atomic: a second use of the same code/time-step is rejected
        return Cache::add("2fa:used:{$user->id}:{$step}", true, now()->addMinutes(3));
    }
}
