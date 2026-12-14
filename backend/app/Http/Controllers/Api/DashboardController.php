<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DashboardController
{
    public function overview(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('tenant_id');
        $branchId = $request->attributes->get('branch_id');
        $scope = static function ($query, string $table) use ($tenantId, $branchId) {
            $query->where("{$table}.tenant_id", $tenantId);
            if ($branchId && Schema::hasColumn($table, 'branch_id')) $query->where("{$table}.branch_id", $branchId);
            return $query;
        };
        $canManage = static function (string $module) use ($request, $tenantId): bool {
            $userId = (string) $request->user()->getAuthIdentifier();
            $roles = DB::table('user_role_assignments')
                ->join('roles', 'roles.id', '=', 'user_role_assignments.role_id')
                ->where('user_role_assignments.user_id', $userId)
                ->where('user_role_assignments.tenant_id', $tenantId)
                ->where('user_role_assignments.status', 'active')
                ->where('roles.status', 'active');
            if ((clone $roles)->whereIn('roles.slug', ['super-administrator', 'super_admin', 'owner'])->exists()) return true;
            return DB::table('role_permissions')
                ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
                ->join('user_role_assignments', 'user_role_assignments.role_id', '=', 'role_permissions.role_id')
                ->join('roles', 'roles.id', '=', 'user_role_assignments.role_id')
                ->where('user_role_assignments.user_id', $userId)
                ->where('user_role_assignments.tenant_id', $tenantId)
                ->where('user_role_assignments.status', 'active')
                ->where('roles.status', 'active')
                ->where('permissions.implemented', true)
                ->where(function ($query) use ($module): void {
                    $query->where(function ($nested) use ($module): void {
                        $nested->where('permissions.resource', $module)->where('permissions.action', 'manage');
                    })->orWhere('permissions.name', $module . '.manage');
                })->exists();
        };
        $count = static function (string $table) use ($scope): ?int {
            if (!Schema::hasTable($table)) return null;
            return $scope(DB::table($table), $table)->count();
        };
        $countWhere = static function (string $table, string $column, array $values) use ($scope): ?int {
            if (!Schema::hasTable($table) || !Schema::hasColumn($table, $column)) return null;
            return $scope(DB::table($table), $table)->whereIn($column, $values)->count();
        };
        $sum = static function (string $table, string $column, ?string $status = null) use ($scope): ?float {
            if (!Schema::hasTable($table) || !Schema::hasColumn($table, $column)) return null;
            $query = $scope(DB::table($table), $table);
            if ($status !== null && Schema::hasColumn($table, 'status')) $query->where('status', $status);
            return (float) $query->sum($column);
        };
        $monthBuckets = static function (int $months = 6): array {
            $buckets = [];
            $start = now()->startOfMonth()->subMonths($months - 1);
            for ($index = 0; $index < $months; $index++) {
                $month = $start->copy()->addMonths($index);
                $buckets[] = ['label' => $month->format('M Y'), 'from' => $month->copy()->startOfMonth(), 'to' => $month->copy()->endOfMonth()];
            }
            return $buckets;
        };
        $enrollmentTrend = [];
        if (Schema::hasTable('students') && Schema::hasColumn('students', 'admission_date')) {
            foreach ($monthBuckets() as $bucket) {
                $enrollmentTrend[] = ['label' => $bucket['label'], 'value' => $scope(DB::table('students'), 'students')->whereBetween('admission_date', [$bucket['from']->toDateString(), $bucket['to']->toDateString()])->count()];
            }
        }
        $financeTrend = [];
        foreach ($monthBuckets() as $bucket) {
            $revenue = null;
            if (Schema::hasTable('payments') && Schema::hasColumn('payments', 'confirmed_at')) {
                $revenue = (float) $scope(DB::table('payments'), 'payments')->where('status', 'confirmed')->whereBetween('confirmed_at', [$bucket['from'], $bucket['to']])->sum('amount');
            }
            $expenses = null;
            if (Schema::hasTable('expenses') && Schema::hasColumn('expenses', 'paid_at')) {
                $expenses = (float) $scope(DB::table('expenses'), 'expenses')->where('status', 'paid')->whereBetween('paid_at', [$bucket['from'], $bucket['to']])->sum('amount');
            }
            $financeTrend[] = ['label' => $bucket['label'], 'revenue' => $revenue, 'expenses' => $expenses];
        }
        $attendanceRate = null;
        if (Schema::hasTable('student_attendance_records')) {
            $attendanceQuery = $scope(DB::table('student_attendance_records'), 'student_attendance_records');
            $attendanceTotal = (clone $attendanceQuery)->count();
            if ($attendanceTotal > 0) {
                $attended = (clone $attendanceQuery)->whereIn('status', ['present', 'late', 'excused'])->count();
                $attendanceRate = round(($attended / $attendanceTotal) * 100, 2);
            } else {
                $attendanceRate = 0.0;
            }
        }
        $academicPerformance = null;
        if (Schema::hasTable('student_subject_grade_versions') && Schema::hasColumn('student_subject_grade_versions', 'percentage')) {
            $grades = $scope(DB::table('student_subject_grade_versions'), 'student_subject_grade_versions')->whereNotNull('percentage');
            $gradedSubjects = (clone $grades)->count();
            $academicPerformance = ['average_percentage' => $gradedSubjects ? round((float) (clone $grades)->avg('percentage'), 2) : null, 'graded_subjects' => $gradedSubjects];
        }
        $notifications = [];
        $notificationCount = null;
        if (Schema::hasTable('notifications')) {
            $notificationQuery = $scope(DB::table('notifications'), 'notifications');
            $notificationCount = (clone $notificationQuery)->count();
            $notifications = (clone $notificationQuery)->orderByDesc('created_at')->limit(8)->get();
        }
        $calendar = [];
        if (Schema::hasTable('academic_calendar_events')) {
            $calendar = $scope(DB::table('academic_calendar_events'), 'academic_calendar_events')->whereDate('ends_on', '>=', today())->orderBy('starts_on')->limit(8)->get();
        }
        $upcomingExaminationSessions = [];
        if (Schema::hasTable('examination_sessions')) {
            $upcomingExaminationSessions = $scope(DB::table('examination_sessions'), 'examination_sessions')->whereDate('service_date', '>=', today())->orderBy('service_date')->orderBy('starts_at')->limit(8)->get();
        }

        return response()->json([
            'success' => true,
            'data' => [
                'students' => $count('students'),
                'branches' => $count('branches'),
                'employees' => $count('employees'),
                'teachers' => $countWhere('employees', 'employee_classification', ['teacher']),
                'guardians' => $count('guardians'),
                'active_classes' => $countWhere('academic_classes', 'status', ['active', 'published']),
                'attendance_today' => Schema::hasTable('student_attendance_records')
                    ? $scope(DB::table('student_attendance_records'), 'student_attendance_records')->whereDate('service_date', today())->count()
                    : null,
                'attendance_rate' => $attendanceRate,
                'pending_admissions' => Schema::hasTable('admission_applications')
                    ? $scope(DB::table('admission_applications'), 'admission_applications')->whereIn('status', ['draft', 'submitted', 'under_review'])->count()
                    : null,
                'upcoming_examinations' => $countWhere('examinations', 'status', ['scheduled', 'published']),
                'outstanding_fees' => $sum('invoices', 'balance'),
                'total_revenue' => $sum('payments', 'amount', 'confirmed'),
                'total_expenses' => $sum('expenses', 'amount', 'paid'),
                'recent_payments' => Schema::hasTable('payments')
                    ? $scope(DB::table('payments'), 'payments')->orderByDesc('confirmed_at')->limit(5)->get()
                    : [],
                'recent_activities' => Schema::hasTable('audit_logs')
                    ? $scope(DB::table('audit_logs'), 'audit_logs')->orderByDesc('created_at')->limit(8)->get()
                    : [],
                'academic_performance' => $academicPerformance,
                'notifications' => $notifications,
                'notification_count' => $notificationCount,
                'calendar' => $calendar,
                'upcoming_examination_sessions' => $upcomingExaminationSessions,
                'enrollment_trend' => $enrollmentTrend,
                'finance_trend' => $financeTrend,
                'quick_actions' => array_values(array_filter([
                    ['key' => 'students', 'label' => 'Add student', 'module' => 'students'],
                    ['key' => 'employees', 'label' => 'Add employee', 'module' => 'employees'],
                    ['key' => 'attendance', 'label' => 'Record attendance', 'module' => 'student-attendance'],
                    ['key' => 'invoice', 'label' => 'Create invoice', 'module' => 'invoices'],
                    ['key' => 'admission', 'label' => 'Review admissions', 'module' => 'applications'],
                ], static fn (array $action): bool => $canManage($action['module']))),
            ],
        ]);
    }
}
