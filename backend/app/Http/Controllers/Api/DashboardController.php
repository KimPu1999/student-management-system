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
        $count = static function (string $table) use ($tenantId): ?int {
            if (!Schema::hasTable($table)) return null;
            return DB::table($table)->where('tenant_id', $tenantId)->count();
        };
        $countWhere = static function (string $table, string $column, array $values) use ($tenantId): ?int {
            if (!Schema::hasTable($table) || !Schema::hasColumn($table, $column)) return null;
            return DB::table($table)->where('tenant_id', $tenantId)->whereIn($column, $values)->count();
        };
        $sum = static function (string $table, string $column, ?string $status = null) use ($tenantId): ?float {
            if (!Schema::hasTable($table) || !Schema::hasColumn($table, $column)) return null;
            $query = DB::table($table)->where('tenant_id', $tenantId);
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
                $enrollmentTrend[] = ['label' => $bucket['label'], 'value' => DB::table('students')->where('tenant_id', $tenantId)->whereBetween('admission_date', [$bucket['from']->toDateString(), $bucket['to']->toDateString()])->count()];
            }
        }
        $financeTrend = [];
        foreach ($monthBuckets() as $bucket) {
            $revenue = null;
            if (Schema::hasTable('payments') && Schema::hasColumn('payments', 'confirmed_at')) {
                $revenue = (float) DB::table('payments')->where('tenant_id', $tenantId)->where('status', 'confirmed')->whereBetween('confirmed_at', [$bucket['from'], $bucket['to']])->sum('amount');
            }
            $expenses = null;
            if (Schema::hasTable('expenses') && Schema::hasColumn('expenses', 'paid_at')) {
                $expenses = (float) DB::table('expenses')->where('tenant_id', $tenantId)->where('status', 'paid')->whereBetween('paid_at', [$bucket['from'], $bucket['to']])->sum('amount');
            }
            $financeTrend[] = ['label' => $bucket['label'], 'revenue' => $revenue, 'expenses' => $expenses];
        }
        $attendanceRate = null;
        if (Schema::hasTable('student_attendance_records')) {
            $attendanceQuery = DB::table('student_attendance_records')->where('tenant_id', $tenantId);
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
            $grades = DB::table('student_subject_grade_versions')->where('tenant_id', $tenantId)->whereNotNull('percentage');
            $gradedSubjects = (clone $grades)->count();
            $academicPerformance = ['average_percentage' => $gradedSubjects ? round((float) (clone $grades)->avg('percentage'), 2) : null, 'graded_subjects' => $gradedSubjects];
        }
        $notifications = [];
        $notificationCount = null;
        if (Schema::hasTable('notifications')) {
            $notificationQuery = DB::table('notifications')->where('tenant_id', $tenantId);
            $notificationCount = (clone $notificationQuery)->count();
            $notifications = (clone $notificationQuery)->orderByDesc('created_at')->limit(8)->get();
        }
        $calendar = [];
        if (Schema::hasTable('academic_calendar_events')) {
            $calendar = DB::table('academic_calendar_events')->where('tenant_id', $tenantId)->whereDate('ends_on', '>=', today())->orderBy('starts_on')->limit(8)->get();
        }
        $upcomingExaminationSessions = [];
        if (Schema::hasTable('examination_sessions')) {
            $upcomingExaminationSessions = DB::table('examination_sessions')->where('tenant_id', $tenantId)->whereDate('service_date', '>=', today())->orderBy('service_date')->orderBy('starts_at')->limit(8)->get();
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
                    ? DB::table('student_attendance_records')->where('tenant_id', $tenantId)->whereDate('service_date', today())->count()
                    : null,
                'attendance_rate' => $attendanceRate,
                'pending_admissions' => Schema::hasTable('admission_applications')
                    ? DB::table('admission_applications')->where('tenant_id', $tenantId)->whereIn('status', ['draft', 'submitted', 'under_review'])->count()
                    : null,
                'upcoming_examinations' => $countWhere('examinations', 'status', ['scheduled', 'published']),
                'outstanding_fees' => $sum('invoices', 'balance'),
                'total_revenue' => $sum('payments', 'amount', 'confirmed'),
                'total_expenses' => $sum('expenses', 'amount', 'paid'),
                'recent_payments' => Schema::hasTable('payments')
                    ? DB::table('payments')->where('tenant_id', $tenantId)->orderByDesc('confirmed_at')->limit(5)->get()
                    : [],
                'recent_activities' => Schema::hasTable('audit_logs')
                    ? DB::table('audit_logs')->where('tenant_id', $tenantId)->orderByDesc('created_at')->limit(8)->get()
                    : [],
                'academic_performance' => $academicPerformance,
                'notifications' => $notifications,
                'notification_count' => $notificationCount,
                'calendar' => $calendar,
                'upcoming_examination_sessions' => $upcomingExaminationSessions,
                'enrollment_trend' => $enrollmentTrend,
                'finance_trend' => $financeTrend,
            ],
        ]);
    }
}
