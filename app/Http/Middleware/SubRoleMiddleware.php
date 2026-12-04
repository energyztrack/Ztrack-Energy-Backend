<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SubRoleMiddleware
{
    /**
     * Enforce operational team sub-role (`tele_sales`, `sales_executive`, `installer`,
     * `documentator`, `subsidy_team`, `collection_team`). Super Admin & Admin retain full access.
     */
    public function handle(Request $request, Closure $next, ...$subRoles)
    {
        if (!Auth::check()) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $user = Auth::user();

        if (isset($user->is_active) && !$user->is_active) {
            return response()->json(['message' => 'Account is deactivated. Please contact admin.'], 403);
        }

        if (in_array($user->role, ['super_admin', 'admin'], true)) {
            return $next($request);
        }

        $allowed = [];
        foreach ($subRoles as $param) {
            foreach (explode('|', $param) as $part) {
                $trimmed = trim($part);
                if ($trimmed !== '') {
                    $allowed[] = $trimmed;
                }
            }
        }

        if ($user->role === 'employee' && in_array($user->sub_role, $allowed, true)) {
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
