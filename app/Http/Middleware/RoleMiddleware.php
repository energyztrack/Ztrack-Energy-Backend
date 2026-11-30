<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RoleMiddleware
{
    /**
     * Handle an incoming request using Spatie roles with Ztrack effectiveRole fallback.
     * Supports comma-separated or pipe-separated roles (e.g. role:admin,tele_sales or role:admin|tele_sales).
     */
    public function handle(Request $request, Closure $next, ...$roles)
    {
        if (!Auth::check()) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $user = Auth::user();

        if (isset($user->is_active) && !$user->is_active) {
            return response()->json(['message' => 'Account is deactivated. Please contact admin.'], 403);
        }

        // Support pipe-separated roles (Spatie syntax) as well as comma-separated params
        $allowedRoles = [];
        foreach ($roles as $roleParam) {
            foreach (explode('|', $roleParam) as $part) {
                $trimmed = trim($part);
                if ($trimmed !== '') {
                    $allowedRoles[] = $trimmed;
                }
            }
        }

        // Admin always has full oversight unless restricted otherwise, and also check explicit match
        if ($user->role === 'admin' || (method_exists($user, 'hasRole') && $user->hasRole('admin'))) {
            return $next($request);
        }

        if (method_exists($user, 'hasAnyRole') && $user->hasAnyRole($allowedRoles)) {
            return $next($request);
        }

        if (in_array($user->role, $allowedRoles, true) || in_array($user->effectiveRole(), $allowedRoles, true)) {
            return $next($request);
        }

        return response()->json([
            'message' => 'Unauthorized — Access denied for role: ' . $user->effectiveRole(),
        ], 403);
    }
}
