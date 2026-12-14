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

        $workflowModule = $this->workflowModule($request);
        $domainRouteModule = $this->domainRouteModule($request);
        $module = (string) ($request->route('module') ?: ($workflowModule ?: ($domainRouteModule ?: 'dashboard')));
        $action = match (strtoupper($request->method())) {
            'GET', 'HEAD' => 'view',
            'POST', 'PUT', 'PATCH', 'DELETE' => 'manage',
            default => 'view',
        };
        $permissionQuery = DB::table('role_permissions')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->join('user_role_assignments', 'user_role_assignments.role_id', '=', 'role_permissions.role_id')
            ->join('roles', 'roles.id', '=', 'user_role_assignments.role_id')
            ->where('user_role_assignments.user_id', $userId)
            ->where('user_role_assignments.tenant_id', $tenantId)
            ->where('user_role_assignments.status', 'active')
            ->where('roles.status', 'active')
            ->where('permissions.implemented', true);

        if ($workflowModule !== null) {
            // Workflow routes are transactional POST endpoints and do not
            // carry a generic {module} parameter. Requiring an explicit
            // domain write permission prevents dashboard-view roles from
            // reaching every business workflow by accident.
            $permission = $permissionQuery
                ->where('permissions.module', $workflowModule)
                ->whereNotIn('permissions.action', ['access', 'view', 'read', 'module'])
                ->exists();
        } elseif ($domainRouteModule !== null) {
            $permission = $permissionQuery
                ->where('permissions.module', $domainRouteModule)
                ->when($action === 'view', fn ($query) => $query->whereIn('permissions.action', ['access', 'view', 'read']))
                ->when($action !== 'view', fn ($query) => $query->whereNotIn('permissions.action', ['access', 'view', 'read', 'module']))
                ->exists();
        } else {
            $permission = $permissionQuery
                ->where(function ($query) use ($module, $action): void {
                    $query->where(function ($nested) use ($module, $action): void {
                        $nested->where('permissions.resource', $module)->where('permissions.action', $action);
                    })->orWhere('permissions.name', $module . '.' . $action);
                    if ($action === 'view') {
                        $query->orWhere(function ($nested) use ($module): void {
                            $nested->where('permissions.module', $module)
                                ->where('permissions.resource', 'module')
                                ->where('permissions.action', 'access');
                        });
                    }
                })
                ->exists();
        }
        if (!$permission) {
            return response()->json(['success' => false, 'message' => 'You do not have permission to perform this action.', 'code' => 'PERMISSION_DENIED'], 403);
        }
        return $next($request);
    }

    private function workflowModule(Request $request): ?string
    {
        $segments = explode('/', trim($request->path(), '/'));
        $workflowIndex = array_search('workflows', $segments, true);
        if ($workflowIndex === false) return null;

        $root = (string) ($segments[$workflowIndex + 1] ?? '');
        $subroot = (string) ($segments[$workflowIndex + 2] ?? '');

        return match ($root) {
            'invitations' => 'identity',
            'academic' => in_array($subroot, ['transcripts', 'certificates'], true) ? 'grading' : 'academics',
            'enrollments' => 'academics',
            'student-transfers', 'students' => 'students',
            'guardians' => 'guardians',
            'attendance' => 'attendance',
            'examinations' => 'examinations',
            'results' => 'grading',
            'timetable' => 'timetable',
            'lms' => 'lms',
            'assignments', 'quizzes' => 'assignments',
            'admissions' => 'admissions',
            'invoices', 'payments', 'finance', 'refunds' => 'finance',
            'accounting' => 'accounting',
            'hr' => $subroot === 'leave' ? 'leave' : ($subroot === 'attendance' ? 'attendance' : 'hr'),
            'payroll' => 'hr',
            'health', 'facilities', 'assets', 'inventory' => 'operations',
            'transport' => 'transport',
            'library' => 'library',
            'hostel' => 'hostel',
            'communication' => 'communication',
            'cms' => 'website',
            'portal' => 'portal',
            default => null,
        };
    }

    private function domainRouteModule(Request $request): ?string
    {
        if ($request->route('module')) return null;
        $segments = explode('/', trim($request->path(), '/'));
        $versionIndex = array_search('v1', $segments, true);
        if ($versionIndex === false) return null;

        return match ((string) ($segments[$versionIndex + 1] ?? '')) {
            'students' => 'students',
            'communication' => 'communication',
            'analytics' => 'analytics',
            default => null,
        };
    }
}
