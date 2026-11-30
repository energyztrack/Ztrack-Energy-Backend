<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    /**
     * Standard email + password login for Admin & Employees (Web Portal + Mobile App).
     */
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
            'fcm_token' => 'nullable|string|max:512',
        ]);

        $user = User::where('email', $request->email)->first();

        if (!$user || empty($user->password) || !Hash::check($request->password, $user->password)) {
            return response()->json(['message' => 'Invalid credentials'], 401);
        }

        if (!$user->is_active) {
            return response()->json(['message' => 'Your account is deactivated. Contact Ztrack Admin.'], 403);
        }

        if ($request->filled('fcm_token')) {
            $user->update(['fcm_token' => $request->fcm_token]);
        }

        $token = $user->createToken('ztrack_auth_token')->plainTextToken;

        return response()->json([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => $this->formatUserPayload($user),
            'redirect_to' => $this->getDashboardRoute($user),
        ]);
    }

    /**
     * 4-digit PIN + phone login specifically for Field Installers (and PIN-enabled employees).
     */
    public function loginWithPin(Request $request)
    {
        $request->validate([
            'phone' => 'required|string|regex:/^[0-9]{10,15}$/',
            'pin_code' => 'required|string|regex:/^[0-9]{4}$/',
            'fcm_token' => 'nullable|string|max:512',
        ]);

        $user = User::where('phone', $request->phone)->first();

        if (!$user || !$user->verifyPin($request->pin_code)) {
            return response()->json(['message' => 'Invalid phone number or 4-digit PIN'], 401);
        }

        if (!$user->is_active) {
            return response()->json(['message' => 'Account is deactivated. Contact Ztrack Admin.'], 403);
        }

        if ($request->filled('fcm_token')) {
            $user->update(['fcm_token' => $request->fcm_token]);
        }

        $token = $user->createToken('ztrack_pin_token')->plainTextToken;

        return response()->json([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => $this->formatUserPayload($user),
            'redirect_to' => $this->getDashboardRoute($user),
        ]);
    }

    /**
     * Register FCM push token for the authenticated user.
     */
    public function registerFcmToken(Request $request)
    {
        $validated = $request->validate([
            'fcm_token' => 'required|string|max:512',
        ]);

        $user = $request->user();
        $user->update(['fcm_token' => $validated['fcm_token']]);

        return response()->json([
            'status' => true,
            'message' => 'FCM token registered successfully',
        ]);
    }

    /**
     * Update preferred language (en / hi) for bilingual Flutter UI.
     */
    public function updateLanguage(Request $request)
    {
        $validated = $request->validate([
            'preferred_language' => 'required|in:en,hi',
        ]);

        $user = $request->user();
        $user->update(['preferred_language' => $validated['preferred_language']]);
        if ($user->employeeProfile) {
            $user->employeeProfile->update(['preferred_language' => $validated['preferred_language']]);
        }

        return response()->json([
            'status' => true,
            'preferred_language' => $user->preferred_language,
            'message' => 'Language preference updated',
        ]);
    }

    public function logout(Request $request)
    {
        $token = $request->user()?->currentAccessToken();
        if ($token && method_exists($token, 'delete')) {
            $token->delete();
        }

        return response()->json(['message' => 'Successfully logged out']);
    }

    public function user(Request $request)
    {
        $user = $request->user()->load('employeeProfile');

        return response()->json([
            'user' => $this->formatUserPayload($user),
        ]);
    }

    public function notifications(Request $request)
    {
        $notifications = $request->user()->notifications()->latest()->limit(50)->get();

        return response()->json([
            'notifications' => $notifications,
            'unread_count' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    public function markNotificationsRead(Request $request)
    {
        $request->user()->unreadNotifications->markAsRead();

        return response()->json(['status' => true, 'message' => 'Notifications marked as read']);
    }

    private function formatUserPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'custom_id' => $user->custom_id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $user->role,
            'sub_role' => $user->sub_role,
            'effective_role' => $user->effectiveRole(),
            'assigned_pincodes' => $user->assigned_pincodes ?? [],
            'max_daily_visits' => $user->max_daily_visits,
            'preferred_language' => $user->preferred_language,
            'is_active' => $user->is_active,
            'has_pin' => !empty($user->pin_code),
            'employee_profile' => $user->employeeProfile,
            'created_at' => $user->created_at,
        ];
    }

    private function getDashboardRoute(User $user): string
    {
        if ($user->role === 'admin') {
            return '/admin/dashboard';
        }

        return match ($user->sub_role) {
            'tele_sales' => '/tele-sales/dashboard',
            'sales_executive' => '/sales-executive/dashboard',
            'installer' => '/installer/dashboard',
            'documentator' => '/documentator/dashboard',
            'subsidy_team' => '/subsidy/dashboard',
            default => '/dashboard',
        };
    }
}
