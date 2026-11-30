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

class ForgotPasswordController extends Controller
{
    public function sendResetOtp(Request $request)
    {
        $throttleKey = 'password-reset:' . $request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            return response()->json([
                'message' => 'Too many attempts. Please try again in ' . $seconds . ' seconds.',
            ], 429);
        }

        RateLimiter::hit($throttleKey, 300);

        $validator = Validator::make($request->all(), [
            'email' => 'required|email|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Invalid email address',
                'errors' => $validator->errors(),
            ], 422);
        }

        $user = User::where('email', $request->email)->first();

        if (!$user || !$user->is_active) {
            return response()->json([
                'message' => 'If this email exists in our system, an OTP has been sent.',
            ], 200);
        }

        try {
            $otp = (string) random_int(100000, 999999);
            $otpExpiresAt = now()->addMinutes(10);

            DB::table('password_reset_otps')->updateOrInsert(
                ['email' => $request->email],
                [
                    'email' => $request->email,
                    'otp' => Hash::make($otp),
                    'created_at' => now(),
                    'expires_at' => $otpExpiresAt,
                ]
            );

            $user->notify(new PasswordResetOtpNotification($otp));

            return response()->json([
                'message' => 'If this email exists in our system, an OTP has been sent.',
            ], 200);
        } catch (\Throwable $e) {
            Log::error('Failed to send password reset OTP', [
                'email' => $request->email,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'Failed to send OTP. Please try again later.',
            ], 500);
        }
    }

    public function verifyOtp(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email|max:255',
            'otp' => 'required|string|size:6',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $otpRecord = DB::table('password_reset_otps')
            ->where('email', $request->email)
            ->first();

        if (!$otpRecord || now()->gt($otpRecord->expires_at)) {
            return response()->json([
                'message' => 'OTP has expired or does not exist',
            ], 400);
        }

        if (!Hash::check($request->otp, $otpRecord->otp)) {
            return response()->json([
                'message' => 'Invalid OTP',
            ], 400);
        }

        $resetToken = Str::random(60);

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $request->email],
            [
                'email' => $request->email,
                'token' => Hash::make($resetToken),
                'created_at' => now(),
            ]
        );

        DB::table('password_reset_otps')->where('email', $request->email)->delete();

        return response()->json([
            'message' => 'OTP verified successfully',
            'reset_token' => $resetToken,
        ], 200);
    }
}
