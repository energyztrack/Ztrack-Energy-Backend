<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\LoginSecurityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function __construct(private LoginSecurityService $security)
    {
    }

    /**
     * Staff & Super Admin/Admin login (Web Portal + Mobile App).
     * 5 failed attempts per account => 15-minute lockout; enrolled admins must pass TOTP 2FA.
     */
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required_without:phone|nullable|email',
            'phone' => 'required_without:email|nullable|string|max:15',
            'password' => 'required|string',
            'fcm_token' => 'nullable|string|max:512',
            'otp' => 'nullable|string|max:10',
        ]);

        $identifier = $request->filled('email')
            ? strtolower(trim((string) $request->email))
            : trim((string) $request->phone);

        if ($locked = $this->lockoutResponse($identifier)) {
            return $locked;
        }

        $query = User::query();
        if ($request->filled('email')) {
            $query->whereRaw('LOWER(email) = ?', [$identifier]);
        } else {
            $query->where('phone', $identifier);
        }

        $user = $query->with('employeeProfile')->first();

        if (!$user || empty($user->password) || !Hash::check($request->password, $user->password)) {
            $this->security->recordFailure($identifier);
            return $this->apiError('Invalid credentials', 401);
        }

        if (!$user->is_active) {
            return $this->apiError('Your account is deactivated. Contact Ztrack Admin.', 403);
        }

        if ($this->security->requiresTwoFactor($user)) {
            $otp = $request->input('otp');
            if (empty($otp)) {
                return $this->apiError('Enter the 6-digit code from your authenticator app.', 401, ['two_factor_required' => true]);
            }

            if (!$this->security->verifyTwoFactorCode($user, (string) $otp)) {
                $this->security->recordFailure($identifier);
                return $this->apiError('Invalid two-factor authentication code.', 401, ['two_factor_required' => true]);
            }
        }

        $this->security->clear($identifier);

        if ($request->filled('fcm_token')) {
            $user->update(['fcm_token' => $request->fcm_token]);
        }

        $token = $user->createToken('ztrack_auth_token');

        return $this->apiSuccess([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $this->tokenExpiry($token),
            'user' => $this->formatUserPayload($user),
            'redirect_to' => $this->getDashboardRoute($user),
        ], 'Authenticated successfully.');
    }

    /**
     * Phone + 4-digit PIN login for Field Installers.
     */
    public function installerPinLogin(Request $request)
    {
        $pin = $request->input('pin_code', $request->input('pin'));
        $request->merge(['pin_code' => $pin]);

        $request->validate([
            'phone' => 'required|string|regex:/^[0-9]{10,15}$/',
            'pin_code' => 'required|string|regex:/^[0-9]{4}$/',
            'fcm_token' => 'nullable|string|max:512',
        ]);

        $user = User::with('employeeProfile')->where('phone', trim((string) $request->phone))->first();
        $identifier = 'pin:' . trim((string) $request->phone);

        if ($locked = $this->lockoutResponse($identifier)) {
            return $locked;
        }

        if (!$user || !$user->verifyPin($request->pin_code)) {
            $this->security->recordFailure($identifier);
            return $this->apiError('Invalid phone number or 4-digit PIN', 401);
        }

        if (!$user->is_active) {
            return $this->apiError('Account is deactivated. Contact Ztrack Admin.', 403);
        }

        $this->security->clear($identifier);

        if ($request->filled('fcm_token')) {
            $user->update(['fcm_token' => $request->fcm_token]);
        }

        $token = $user->createToken('ztrack_pin_token');

        return $this->apiSuccess([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $this->tokenExpiry($token),
            'user' => $this->formatUserPayload($user),
            'redirect_to' => $this->getDashboardRoute($user),
        ], 'Installer PIN authenticated.');
    }

    /**
     * Rotate the current bearer token: issue a fresh 7-day token and revoke the presented one.
     */
    public function refresh(Request $request)
    {
        $user = $request->user();
        if (!$user->is_active) {
            return $this->apiError('Your account is deactivated. Contact Ztrack Admin.', 403);
        }

        $current = $user->currentAccessToken();
        $tokenName = $current instanceof PersonalAccessToken ? $current->name : 'ztrack_auth_token';
        $token = $user->createToken($tokenName);

        if ($current instanceof PersonalAccessToken) {
            $current->delete();
        }

        return $this->apiSuccess([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $this->tokenExpiry($token),
        ], 'Token refreshed.');
    }

    private function lockoutResponse(string $identifier): ?JsonResponse
    {
        $seconds = $this->security->lockedForSeconds($identifier);
        if ($seconds === null) {
            return null;
        }

        return $this->apiError($this->security->lockoutMessage($seconds), 429, ['retry_after' => $seconds])
            ->header('Retry-After', (string) $seconds);
    }

    private function tokenExpiry(NewAccessToken $token): ?string
    {
        $minutes = config('sanctum.expiration');

        return $minutes ? $token->accessToken->created_at?->copy()->addMinutes((int) $minutes)->toIso8601String() : null;
    }

    public function registerFcmToken(Request $request)
    {
        $validated = $request->validate([
            'fcm_token' => 'required|string|max:512',
        ]);

        $request->user()->update(['fcm_token' => $validated['fcm_token']]);

        return $this->apiSuccess([], 'FCM token registered successfully');
    }

    public function updateLanguage(Request $request)
    {
        $validated = $request->validate([
            'preferred_language' => 'required|in:en,hi',
        ]);

        $user = $request->user();
        $user->update(['preferred_language' => $validated['preferred_language']]);

        return $this->apiSuccess([
            'preferred_language' => $user->preferred_language,
        ], 'Language preference updated');
    }

    public function logout(Request $request)
    {
        $token = $request->user()?->currentAccessToken();
        if ($token && method_exists($token, 'delete')) {
            $token->delete();
        }

        return $this->apiSuccess([], 'Successfully logged out');
    }

    public function me(Request $request)
    {
        $user = $request->user();
        if (isset($user->is_active) && !$user->is_active) {
            return $this->apiError('Your account is deactivated. Contact Ztrack Admin.', 403);
        }

        $user->load('employeeProfile');

        return $this->apiSuccess([
            'user' => $this->formatUserPayload($user),
        ], 'Authenticated user profile');
    }

    public function notifications(Request $request)
    {
        $notifications = $request->user()->notifications()->latest()->limit(50)->get();

        return $this->apiSuccess([
            'notifications' => $notifications,
            'unread_count' => $request->user()->unreadNotifications()->count(),
        ], 'Notifications fetched');
    }

    public function unreadNotifications(Request $request)
    {
        $unread = $request->user()
            ->unreadNotifications()
            ->latest()
            ->limit(20)
            ->get()
            ->map(function ($notification) {
                $payload = is_array($notification->data) ? $notification->data : [];
                $innerData = isset($payload['data']) && is_array($payload['data']) ? $payload['data'] : [];

                return [
                    'id' => (string) $notification->id,
                    'title' => (string) ($payload['title'] ?? 'Ztrack Notification'),
                    'body' => (string) ($payload['body'] ?? ''),
                    'data' => $innerData,
                    'created_at' => optional($notification->created_at)->toIso8601String(),
                ];
            })
            ->values();

        return $this->apiSuccess([
            'notifications' => $unread,
            'unread_count' => $request->user()->unreadNotifications()->count(),
        ], 'Unread notifications fetched');
    }

    public function markNotificationsRead(Request $request)
    {
        $request->user()->unreadNotifications->markAsRead();

        return $this->apiSuccess([], 'Notifications marked as read');
    }

    public function markNotificationRead(Request $request, string $id)
    {
        $notification = $request->user()->notifications()->where('id', $id)->first();
        if ($notification) {
            $notification->markAsRead();
        }

        return $this->apiSuccess([], 'Notification marked as read');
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
            'is_supervisor' => $user->isSupervisor(),
            'effective_role' => $user->effectiveRole(),
            'assigned_pincodes' => $user->assigned_pincodes,
            'max_daily_visits' => $user->max_daily_visits,
            'preferred_language' => $user->preferred_language,
            'is_active' => $user->is_active,
            'has_pin' => !empty($user->pin_hash),
            'two_factor_enabled' => $user->hasTwoFactorEnabled(),
            'employee_profile' => $user->employeeProfile,
            'created_at' => $user->created_at,
        ];
    }

    private function getDashboardRoute(User $user): string
    {
        if (in_array($user->role, ['super_admin', 'admin'], true)) {
            return '/admin/dashboard';
        }

        return match ($user->sub_role) {
            'tele_sales' => '/telesales/dashboard',
            'sales_executive' => '/executive/dashboard',
            'manager' => '/manager/projects',
            'installer' => '/installer/dashboard',
            'documentator' => '/documentator/dashboard',
            'subsidy_team' => '/subsidy/dashboard',
            'collection_team' => '/collection/dashboard',
            default => '/portal',
        };
    }
}
