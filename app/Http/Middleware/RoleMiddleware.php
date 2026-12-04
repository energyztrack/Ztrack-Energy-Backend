<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RoleMiddleware
{
    /**
     * Handle an incoming request for top-level roles (`super_admin`, `admin`, `employee`, etc.).
     * Supports comma-separated or pipe-separated roles.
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

        $allowedRoles = [];
        foreach ($roles as $roleParam) {
            foreach (explode('|', $roleParam) as $part) {
                $trimmed = trim($part);
                if ($trimmed !== '') {
                    $allowedRoles[] = $trimmed;
                }
            }
        }

        // super_admin has unrestricted top-level access
        if ($user->role === 'super_admin' || (method_exists($user, 'hasRole') && $user->hasRole('super_admin'))) {
            return $next($request);
        }

        if (in_array($user->role, $allowedRoles, true) || in_array($user->effectiveRole(), $allowedRoles, true)) {
            return $next($request);
        }

        // admin has full operational access unless the route is restricted exclusively to super_admin
        $isSuperAdminOnly = count($allowedRoles) > 0
            && in_array('super_admin', $allowedRoles, true)
            && !in_array('admin', $allowedRoles, true);

        if ($user->role === 'admin' && !$isSuperAdminOnly) {
            return $next($request);
        }

        if (method_exists($user, 'hasAnyRole') && $user->hasAnyRole($allowedRoles)) {
            return $next($request);
        }

        return response()->json([
            'status' => false,
            'success' => false,
            'message' => 'You do not have permission to perform this action.',
            'data' => null,
        ], 403);
    }
}
