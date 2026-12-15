<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** Allows only explicitly assigned platform-level administrators. */
class RequirePlatformAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Authentication is required.', 'code' => 'AUTHENTICATION_REQUIRED'], 401);
        }

        $authorized = DB::table('user_role_assignments')
            ->join('roles', 'roles.id', '=', 'user_role_assignments.role_id')
            ->where('user_role_assignments.user_id', $user->getAuthIdentifier())
            ->whereNull('user_role_assignments.tenant_id')
            ->where('user_role_assignments.status', 'active')
            ->where('roles.status', 'active')
            ->where(function ($query): void {
                $query->where('roles.platform', true)
                    ->orWhereIn('roles.slug', ['platform-super-admin', 'platform-super-administrator']);
            })
            ->exists();

        if (!$authorized) {
            return response()->json(['success' => false, 'message' => 'Platform administrator access is required.', 'code' => 'PLATFORM_ACCESS_DENIED'], 403);
        }

        $request->attributes->set('platform_admin', true);
        return $next($request);
    }
}
