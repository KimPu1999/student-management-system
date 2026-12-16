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
        if ($request->isMethod('GET') && $request->route('module') === 'tenants' && DB::table('user_role_assignments')
            ->join('roles', 'roles.id', '=', 'user_role_assignments.role_id')
            ->where('user_role_assignments.user_id', $userId)
            ->whereNull('user_role_assignments.tenant_id')
            ->where('user_role_assignments.status', 'active')
            ->where('roles.status', 'active')
            ->where(function ($query): void {
                $query->where('roles.platform', true)->orWhereIn('roles.slug', ['platform-super-admin', 'platform-super-administrator']);
            })->exists()) return $next($request);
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
                    if ($module === 'dashboard' && $action === 'view') {
                        $query->orWhere('permissions.name', 'school.dashboard.view')
                            ->orWhere(function ($nested): void {
                                $nested->where('permissions.module', 'school_management')
                                    ->where('permissions.resource', 'dashboard')
                                    ->where('permissions.action', 'view');
                            });
                    }
                if (in_array($module, ['schools', 'school-profile'], true)) {
                    $canonicalAction = $action === 'manage' ? 'update' : $action;
                    $query->orWhere(function ($nested) use ($canonicalAction): void {
                        $nested->where('permissions.module', 'school_management')
                            ->where('permissions.resource', 'profile')
                            ->where('permissions.action', $canonicalAction);
                    });
                }
                if ($action === 'manage') {
                    $query->orWhere(function ($nested) use ($module): void {
                        $nested->where(function ($permission) use ($module): void {
                            $permission->where('permissions.resource', $module)
                                ->orWhere('permissions.module', $module);
                        })->whereIn('permissions.action', ['manage', 'create', 'update']);
                    })->orWhere(function ($nested) use ($module): void {
                        $nested->where('permissions.name', $module . '.create')
                            ->orWhere('permissions.name', $module . '.update')
                            ->orWhere('permissions.name', $module . '.manage');
                    });
                }
                foreach ($this->permissionAliases($module) as $alias) {
                    $query->orWhere('permissions.name', $alias . '.' . $action);
                    if (in_array($action, ['view', 'manage'], true)) {
                        $query->orWhere('permissions.name', $alias . '.manage');
                        $query->orWhere('permissions.name', $alias . '.create')
                            ->orWhere('permissions.name', $alias . '.update');
                    }
                }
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

    /** @return array<int, string> */
    private function permissionAliases(string $module): array
    {
        return match ($module) {
            'warehouses', 'products', 'product-categories', 'suppliers', 'stock-movements', 'purchase-orders', 'stock-reports' => ['inventory'],
            'asset-register', 'asset-categories', 'depreciation', 'asset-maintenance', 'asset-disposal' => ['assets'],
            'books', 'book-categories', 'authors', 'borrowing', 'returns', 'library-reports' => ['library'],
            'vehicles' => ['transport.fleet'],
            'drivers' => ['transport.drivers'],
            'routes' => ['transport.routes'],
            'transport-student-assignments' => ['transport.subscriptions'],
            'transport-fees' => ['transport.billing'],
            'hostel-buildings', 'rooms', 'beds', 'hostel-allocation', 'hostel-fees' => ['hostel'],
            'clinic-visits', 'student-health-profiles', 'medical-records', 'health-reports' => ['health'],
            'grades' => ['academics.grades'],
            'classes', 'sections' => ['academics.classes'],
            'subjects' => ['academics.subjects'],
            'curriculum' => ['academics.curricula'],
            'academic-years' => ['academics.years'],
            'academic-terms' => ['academics.periods'],
            'enrollment' => ['academics.enrollments'],
            'student-attendance' => ['attendance.student'],
            'teacher-attendance', 'staff-attendance' => ['attendance.employee'],
            'attendance-reports', 'attendance-reports-all' => ['attendance.reports'],
            'timetable', 'classroom-scheduling' => ['timetable'],
            'examinations', 'exam-schedule', 'marks-entry' => ['examinations'],
            'grading', 'gpa', 'cgpa', 'results', 'transcripts', 'certificates' => ['grading'],
            'courses' => ['lms.courses'],
            'modules' => ['lms.curriculum'],
            'lessons' => ['lms.lessons'],
            'learning-materials' => ['lms.media'],
            'learning-progress' => ['lms.progress'],
            'assignments', 'submissions', 'quizzes', 'question-banks' => ['assignments'],
            'applications', 'admission-review', 'admission-approval', 'admission-enrollment', 'student-transfers' => ['admissions'],
            'fee-structures', 'student-billing' => ['finance.fees'],
            'invoices' => ['finance.invoices'],
            'payments', 'receipts' => ['finance.cashier'],
            'discounts', 'refunds' => ['finance.adjustments'],
            'scholarships' => ['finance.scholarships'],
            'outstanding-balances' => ['finance.statements'],
            'chart-of-accounts' => ['accounting.chart'],
            'journal-entries' => ['accounting.journals'],
            'general-ledger', 'trial-balance', 'income-statement', 'balance-sheet', 'cash-flow' => ['accounting.reports'],
            'hr-employees', 'hr-departments' => ['hr.employees'],
            'payroll', 'salary-management' => ['hr.salary'],
            'leave-management' => ['leave'],
            'messages' => ['communication.conversations'],
            'notifications' => ['communication.notifications'],
            'announcements' => ['communication.announcements'],
            'support' => ['communication'],
            'website-pages', 'media-library', 'news', 'events', 'public-admissions', 'contact-messages' => ['website'],
            default => [],
        };
    }
}
