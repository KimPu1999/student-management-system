<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** Enforces the tenant role boundary after ResolveTenant has selected a workspace. */
class AuthorizeTenantAction
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenantId = (string) $request->attributes->get('tenant_id');
        $userId = (string) $request->user()->getAuthIdentifier();
        $roleQuery = DB::table('user_role_assignments')
            ->join('roles', 'roles.id', '=', 'user_role_assignments.role_id')
            ->where('user_role_assignments.user_id', $userId)
            ->where('user_role_assignments.tenant_id', $tenantId)
            ->where('user_role_assignments.status', 'active')
            ->where('roles.status', 'active');
        $isSuperAdministrator = (clone $roleQuery)->whereIn('roles.slug', ['super-administrator', 'super_admin', 'owner'])->exists();
        if ($isSuperAdministrator) return $next($request);

        $module = (string) ($request->route('module') ?: 'dashboard');
        $action = match (strtoupper($request->method())) {
            'GET', 'HEAD' => 'view',
            'POST', 'PUT', 'PATCH', 'DELETE' => 'manage',
            default => 'view',
        };
        $permission = DB::table('role_permissions')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->join('user_role_assignments', 'user_role_assignments.role_id', '=', 'role_permissions.role_id')
            ->join('roles', 'roles.id', '=', 'user_role_assignments.role_id')
            ->where('user_role_assignments.user_id', $userId)
            ->where('user_role_assignments.tenant_id', $tenantId)
            ->where('user_role_assignments.status', 'active')
            ->where('roles.status', 'active')
            ->where('permissions.implemented', true)
            ->where(function ($query) use ($module, $action): void {
                $query->where(function ($nested) use ($module, $action): void {
                    $nested->where('permissions.resource', $module)->where('permissions.action', $action);
                })->orWhere('permissions.name', $module . '.' . $action);
            })
            ->exists();
        if (!$permission) {
            return response()->json(['success' => false, 'message' => 'You do not have permission to perform this action.', 'code' => 'PERMISSION_DENIED'], 403);
        }
        return $next($request);
    }
}
