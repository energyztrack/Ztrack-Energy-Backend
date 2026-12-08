<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AuditLogService;
use App\Services\LoginSecurityService;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * Optional TOTP two-factor enrolment for super_admin / admin accounts.
 */
class TwoFactorController extends Controller
{
    public function __construct(private LoginSecurityService $security)
    {
    }

    public function status(Request $request)
    {
        return $this->apiSuccess([
            'two_factor_enabled' => $request->user()->hasTwoFactorEnabled(),
            'enforced' => feature('two_factor_admin'),
        ], '2FA status');
    }

    /**
     * Step 1: generate a fresh (unconfirmed) secret + otpauth:// URI for the authenticator app.
     */
    public function setup(Request $request)
    {
        $request->validate(['password' => 'required|string']);
        $user = $request->user();

        if (!Hash::check($request->password, (string) $user->password)) {
            return $this->apiError('Current password is incorrect.', 422);
        }

        if ($user->hasTwoFactorEnabled()) {
            return $this->apiError('Two-factor authentication is already enabled. Disable it first to re-enrol.', 409);
        }

        $secret = Totp::generateSecret();
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => null])->save();

        return $this->apiSuccess([
            'secret' => $secret,
            'otpauth_uri' => Totp::provisioningUri($secret, (string) ($user->email ?: $user->phone), (string) config('security.two_factor.issuer')),
        ], 'Scan the QR / enter the secret in your authenticator app, then confirm with a 6-digit code.');
    }

    /**
     * Step 2: confirm enrolment with the first valid code.
     */
    public function confirm(Request $request)
    {
        $request->validate(['code' => 'required|string|max:10']);
        $user = $request->user();

        if (empty($user->two_factor_secret)) {
            return $this->apiError('Start 2FA setup first.', 422);
        }

        if (!$this->security->verifyTwoFactorCode($user, (string) $request->code)) {
            return $this->apiError('Invalid two-factor authentication code.', 422);
        }

        $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        AuditLogService::record($user, 'TWO_FACTOR_ENABLED', 'users', $user->id, []);

        return $this->apiSuccess(['two_factor_enabled' => true], 'Two-factor authentication enabled.');
    }

    public function disable(Request $request)
    {
        $request->validate([
            'password' => 'required|string',
            'code' => 'required|string|max:10',
        ]);
        $user = $request->user();

        if (!Hash::check($request->password, (string) $user->password)
            || !$this->security->verifyTwoFactorCode($user, (string) $request->code)) {
            return $this->apiError('Password or two-factor code is incorrect.', 422);
        }

        $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null])->save();
        AuditLogService::record($user, 'TWO_FACTOR_DISABLED', 'users', $user->id, []);

        return $this->apiSuccess(['two_factor_enabled' => false], 'Two-factor authentication disabled.');
    }
}
