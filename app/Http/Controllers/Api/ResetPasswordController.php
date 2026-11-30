<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;

class ResetPasswordController extends Controller
{
    public function reset(Request $request)
    {
        $resetKey = 'password-reset-attempt:' . $request->ip();

        if (RateLimiter::tooManyAttempts($resetKey, 5)) {
            $seconds = RateLimiter::availableIn($resetKey);
            return response()->json([
                'message' => 'Too many reset attempts. Please try again in ' . $seconds . ' seconds.',
            ], 429);
        }

        RateLimiter::hit($resetKey, 300);

        $validator = Validator::make($request->all(), [
            'reset_token' => 'required',
            'email' => 'required|email|max:255',
            'password' => 'required|confirmed|min:8|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $user = User::where('email', $request->email)->where('is_active', true)->first();

        if (!$user) {
            return response()->json([
                'message' => 'No active user found with this email address.',
            ], 404);
        }

        $tokenRecord = DB::table('password_reset_tokens')
            ->where('email', $request->email)
            ->first();

        if (!$tokenRecord || !Hash::check($request->reset_token, $tokenRecord->token)) {
            return response()->json([
                'message' => 'Invalid or expired reset token.',
            ], 400);
        }

        $user->password = Hash::make($request->password);
        $user->save();

        DB::table('password_reset_tokens')->where('email', $request->email)->delete();

        event(new PasswordReset($user));

        return response()->json([
            'message' => 'Password has been reset successfully.',
        ], 200);
    }

    public function validateResetToken(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'reset_token' => 'required',
            'email' => 'required|email|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $tokenRecord = DB::table('password_reset_tokens')
            ->where('email', $request->email)
            ->first();

        $isValid = $tokenRecord && Hash::check($request->reset_token, $tokenRecord->token);

        return response()->json([
            'valid' => $isValid,
            'message' => $isValid ? 'Token is valid' : 'Token is invalid or expired',
        ], 200);
    }
}
