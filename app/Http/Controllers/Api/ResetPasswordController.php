<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\LoginSecurityService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;

/**
 * Password reset step 3: POST /api/reset-password (alias /password/reset).
 * Single-use, 60-minute reset token; all existing Sanctum tokens are revoked on success.
 */
class ResetPasswordController extends Controller
{
    public function reset(Request $request, LoginSecurityService $security)
    {
        $resetKey = 'password-reset-attempt:' . $request->ip();

        if (RateLimiter::tooManyAttempts($resetKey, 5)) {
            $seconds = RateLimiter::availableIn($resetKey);

            return $this->apiError('Too many reset attempts. Please try again in ' . $seconds . ' seconds.', 429);
        }

        RateLimiter::hit($resetKey, 300);

        $validator = Validator::make($request->all(), [
            'reset_token' => 'required|string',
            'email' => 'required|email|max:255',
            'password' => 'required|confirmed|min:8|max:255',
        ]);

        if ($validator->fails()) {
            return $this->apiError('Validation failed', 422, ['errors' => $validator->errors()]);
        }

        $email = strtolower(trim((string) $request->email));
        $tokenRecord = DB::table('password_reset_tokens')->where('email', $email)->first();
        $user = User::whereRaw('LOWER(email) = ?', [$email])->where('is_active', true)->first();

        // Identical response for unknown users and bad tokens (no account enumeration)
        if (!$user || !$this->tokenIsValid($tokenRecord, (string) $request->reset_token)) {
            return $this->apiError('Invalid or expired reset token.', 400);
        }

        DB::transaction(function () use ($user, $email, $request) {
            $user->forceFill(['password' => Hash::make($request->password)])->save();
            $user->tokens()->delete();
            DB::table('password_reset_tokens')->where('email', $email)->delete();
        });

        $security->clear($email);
        event(new PasswordReset($user));

        return $this->apiSuccess([], 'Password has been reset successfully. Please sign in again on all devices.');
    }

    public function validateResetToken(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'reset_token' => 'required|string',
            'email' => 'required|email|max:255',
        ]);

        if ($validator->fails()) {
            return $this->apiError('Validation failed', 422, ['errors' => $validator->errors()]);
        }

        $email = strtolower(trim((string) $request->email));
        $tokenRecord = DB::table('password_reset_tokens')->where('email', $email)->first();
        $isValid = $this->tokenIsValid($tokenRecord, (string) $request->reset_token);

        return $this->apiSuccess([
            'valid' => $isValid,
        ], $isValid ? 'Token is valid' : 'Token is invalid or expired');
    }

    private function tokenIsValid(?object $record, string $plainToken): bool
    {
        if (!$record || !Hash::check($plainToken, (string) $record->token)) {
            return false;
        }

        $ttl = (int) config('security.password_reset.token_ttl_minutes', 60);

        return $record->created_at !== null
            && Carbon::parse($record->created_at)->addMinutes($ttl)->isFuture();
    }
}
