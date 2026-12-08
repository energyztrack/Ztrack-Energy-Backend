<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\PasswordResetOtpNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Password reset step 1 & 2: POST /api/forgot-password (alias /password/otp-request) emails a
 * 6-digit OTP (10 min); POST /api/password/verify-otp exchanges it for a single-use reset token.
 */
class ForgotPasswordController extends Controller
{
    public function sendResetOtp(Request $request)
    {
        $throttleKey = 'password-reset:' . $request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return $this->apiError('Too many attempts. Please try again in ' . $seconds . ' seconds.', 429);
        }

        RateLimiter::hit($throttleKey, 300);

        $validator = Validator::make($request->all(), [
            'email' => 'required|email|max:255',
        ]);

        if ($validator->fails()) {
            return $this->apiError('Invalid email address', 422, ['errors' => $validator->errors()]);
        }

        $email = strtolower(trim((string) $request->email));
        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();
        $genericMessage = 'If this email exists in our system, an OTP has been sent.';

        if (!$user || !$user->is_active) {
            return $this->apiSuccess([], $genericMessage);
        }

        try {
            $otp = (string) random_int(100000, 999999);

            DB::table('password_reset_otps')->updateOrInsert(
                ['email' => $email],
                [
                    'email' => $email,
                    'otp' => Hash::make($otp),
                    'created_at' => now(),
                    'expires_at' => now()->addMinutes(10),
                ]
            );
            RateLimiter::clear($this->otpAttemptKey($email));

            $user->notify(new PasswordResetOtpNotification($otp));

            return $this->apiSuccess([], $genericMessage);
        } catch (\Throwable $e) {
            Log::error('Failed to send password reset OTP', [
                'email_hash' => sha1($email),
                'error' => $e->getMessage(),
            ]);

            return $this->apiError('Failed to send OTP. Please try again later.', 500);
        }
    }

    public function verifyOtp(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email|max:255',
            'otp' => 'required|string|size:6',
        ]);

        if ($validator->fails()) {
            return $this->apiError('Validation failed', 422, ['errors' => $validator->errors()]);
        }

        $email = strtolower(trim((string) $request->email));
        $otpRecord = DB::table('password_reset_otps')->where('email', $email)->first();

        if (!$otpRecord || now()->gt($otpRecord->expires_at)) {
            return $this->apiError('OTP has expired or does not exist', 400);
        }

        if (!Hash::check($request->otp, $otpRecord->otp)) {
            // Burn the OTP after N wrong guesses so a 6-digit code cannot be brute-forced
            RateLimiter::hit($this->otpAttemptKey($email), 600);
            if (RateLimiter::tooManyAttempts($this->otpAttemptKey($email), (int) config('security.password_reset.otp_max_attempts', 5))) {
                DB::table('password_reset_otps')->where('email', $email)->delete();

                return $this->apiError('Too many invalid OTP attempts. Please request a new OTP.', 429);
            }

            return $this->apiError('Invalid OTP', 400);
        }

        $resetToken = Str::random(64);

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $email],
            [
                'email' => $email,
                'token' => Hash::make($resetToken),
                'created_at' => now(),
            ]
        );

        DB::table('password_reset_otps')->where('email', $email)->delete();
        RateLimiter::clear($this->otpAttemptKey($email));

        return $this->apiSuccess([
            'reset_token' => $resetToken,
            'expires_in_minutes' => (int) config('security.password_reset.token_ttl_minutes', 60),
        ], 'OTP verified successfully');
    }

    private function otpAttemptKey(string $email): string
    {
        return 'password-otp-verify:' . sha1($email);
    }
}
